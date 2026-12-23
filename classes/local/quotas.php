<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace mod_academicsurvey\local;

use mod_academicsurvey\local\logic\answer_values;
use mod_academicsurvey\local\report\small_groups;
use mod_academicsurvey\local\schema\definition;
use mod_academicsurvey\local\schema\problem;

/**
 * Limits for the number of responses, and how many places are taken.
 *
 * The limits themselves belong to the questions, so they are edited and published together. The table has those of the
 * published version, with the counters.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class quotas {
    /** @var string Table. */
    private const TABLE = 'academicsurvey_quotas';

    /**
     * Constructor.
     *
     * @param \stdClass $survey Record of the survey.
     */
    public function __construct(
        /** @var \stdClass Record of the survey. */
        private readonly \stdClass $survey,
    ) {
    }

    /**
     * Limits that are reached.
     *
     * @return \stdClass[] Records by key.
     */
    public function full(): array {
        return array_filter($this->all(), self::is_full(...));
    }

    /**
     * Whether a limit has closed the survey.
     *
     * @return bool
     */
    public function has_closed(): bool {
        return in_array(quota_action::CLOSE->value, array_column($this->full(), 'action_on_full'), true);
    }

    /**
     * Take a place for a response in every limit it counts for. Has to run in the transaction that stores the response.
     *
     * Adding to the counter locks its row until the end of the transaction, so nobody else can take the same place.
     *
     * @param answer_values $values The response.
     * @param \stdClass[] $full Limits that are known to be reached, by key. The response does not count for them.
     * @param string[] $counted Limits in which the response has a place already.
     * @return array[] Keys of the limits it counts for, and records of limits that were reached in the meantime. If there are
     *     any, no place was taken.
     * @throws \moodle_exception If a limit closes the survey.
     */
    public function take(answer_values $values, array $full, array $counted): array {
        global $DB;
        $kept = [];
        $taken = [];
        $missed = [];
        foreach ($this->all() as $key => $quota) {
            if (!$values->fulfil(json_decode($quota->rule_json, true))) {
                continue;
            }
            if (in_array($key, $counted, true)) {
                $kept[] = $key;
                continue;
            }
            $hasplace = false;
            if (!isset($full[$key])) {
                $DB->execute('UPDATE {' . self::TABLE . '} SET current_count = current_count + 1 WHERE id = ?', [$quota->id]);
                $taken[] = $key;
                $quota->current_count = $DB->get_field(self::TABLE, 'current_count', ['id' => $quota->id]);
                $hasplace = $quota->current_count <= $quota->target_count;
            }
            if (!$hasplace && $quota->action_on_full === quota_action::CLOSE->value) {
                throw new \moodle_exception('state:full', 'mod_academicsurvey');
            }
            if (!$hasplace && !isset($full[$key])) {
                $missed[$key] = $quota;
            }
        }
        if ($missed) {
            $this->release($taken);
            return [[], $missed];
        }
        $this->release(array_diff($counted, $kept));
        return [[...$kept, ...$taken], []];
    }

    /**
     * Give places back.
     *
     * @param string[] $keys Keys of the limits.
     */
    public function release(array $keys): void {
        global $DB;
        $sql = 'UPDATE {' . self::TABLE . '}
                   SET current_count = current_count - 1
                 WHERE academicsurveyid = ? AND quota_key = ? AND current_count > 0';
        foreach ($keys as $key) {
            $DB->execute($sql, [$this->survey->id, $key]);
        }
    }

    /**
     * Use the limits of a version that is published now. Has to run in the transaction that publishes it.
     *
     * @param definition $definition Questions.
     */
    public function publish(definition $definition): void {
        global $DB;
        $old = $this->all();
        foreach ($definition->data['quotas'] ?? [] as $quota) {
            $known = $old[$quota['key']] ?? null;
            unset($old[$quota['key']]);
            $record = [
                'label' => $quota['label'],
                'rule_json' => self::encode($quota),
                'target_count' => $quota['target'],
                'action_on_full' => $quota['action'],
                'page_id' => $quota['page'] ?? null,
            ];
            if ($known) {
                $DB->update_record(self::TABLE, ['id' => $known->id] + $record);
            } else {
                $identity = ['academicsurveyid' => $this->survey->id, 'quota_key' => $quota['key']];
                $DB->insert_record(self::TABLE, $identity + $record + ['current_count' => 0]);
            }
            if ($known?->rule_json !== $record['rule_json']) {
                $this->count($quota['key']);
            }
        }
        foreach ($old as $quota) {
            $DB->delete_records(self::TABLE, ['id' => $quota->id]);
        }
    }

    /**
     * Find limits that would show how people have answered a survey without names.
     *
     * Everybody can see whether a limit is reached. If a limit with a condition counted responses that are there already, its
     * rule and its number could be changed until they fit a single person. So such limits have to be published first.
     *
     * @param survey $survey The survey.
     * @param definition $definition Questions that are to be published.
     * @return problem[]
     */
    public static function check(survey $survey, definition $definition): array {
        global $DB;
        if ($survey->anonymity() === anonymity::IDENTIFIED) {
            return [];
        }
        $old = (new self($survey->record))->all();
        $conditions = ['academicsurveyid' => $survey->id(), 'status' => responses::COMPLETED];
        $hasresponses = $DB->record_exists('academicsurvey_responses', $conditions);
        $smallest = $survey->anonymity()->smallest_group();
        $problems = [];
        foreach ($definition->data['quotas'] ?? [] as $i => $quota) {
            $known = $old[$quota['key']] ?? null;
            $isunchanged = $known && $known->rule_json === self::encode($quota) && (int) $known->target_count === $quota['target'];
            if (!isset($quota['rule']) || $isunchanged) {
                continue;
            }
            if ($hasresponses) {
                $problems[] = new problem("quotas.$i.rule", 'locked');
            } else if ($quota['target'] >= $smallest && $quota['target'] < small_groups::limit($survey)) {
                // The validator has reported even smaller ones.
                $problems[] = new problem("quotas.$i.target", 'range');
            }
        }
        return $problems;
    }

    /**
     * Count the responses of all limits again.
     */
    public function count_all(): void {
        foreach (array_keys($this->all()) as $key) {
            $this->count($key);
        }
    }

    /**
     * What people who edit the questions may know about the limits. How many places are taken says how people have answered,
     * so it needs the right to see reports, and enough responses in a survey that stores names.
     *
     * @param survey $survey The survey.
     * @return array[] Each with key, isfull and taken, which is null if it cannot be shown.
     */
    public static function progress(survey $survey): array {
        global $DB;
        $conditions = ['academicsurveyid' => $survey->id(), 'status' => responses::COMPLETED];
        $canread = $survey->anonymity() === anonymity::IDENTIFIED
            && has_capability('mod/academicsurvey:viewreports', $survey->context)
            && $DB->count_records('academicsurvey_responses', $conditions) >= small_groups::limit($survey);
        $progress = [];
        foreach ((new self($survey->record))->all() as $key => $quota) {
            $progress[] = [
                'key' => $key,
                'isfull' => self::is_full($quota),
                'taken' => $canread || $quota->rule_json === 'null' ? (int) $quota->current_count : null,
            ];
        }
        return $progress;
    }

    /**
     * Read the keys stored with a response.
     *
     * @param string|null $keys Keys, separated by commas.
     * @return string[]
     */
    public static function split(?string $keys): array {
        return $keys === null || $keys === '' ? [] : explode(',', $keys);
    }

    /**
     * All limits, always in the same order, so two submissions never wait for each other.
     *
     * @return \stdClass[] Records by key.
     */
    private function all(): array {
        global $DB;
        return array_column($DB->get_records(self::TABLE, ['academicsurveyid' => $this->survey->id], 'id'), null, 'quota_key');
    }

    /**
     * Rule of a limit, as it is stored.
     *
     * @param array $quota Limit from the questions.
     * @return string JSON.
     */
    private static function encode(array $quota): string {
        return json_encode($quota['rule'] ?? null, JSON_THROW_ON_ERROR);
    }

    /**
     * Whether a limit is reached.
     *
     * @param \stdClass $quota Record.
     * @return bool
     */
    private static function is_full(\stdClass $quota): bool {
        return $quota->current_count >= $quota->target_count;
    }

    /**
     * Count the responses of a limit again.
     *
     * @param string $key Key of the limit.
     */
    private function count(string $key): void {
        global $DB;
        $identity = ['academicsurveyid' => $this->survey->id, 'quota_key' => $key];
        // This also locks the row, so submissions that are on their way are counted once.
        $DB->set_field(self::TABLE, 'current_count', 0, $identity);
        $rule = json_decode($DB->get_field(self::TABLE, 'rule_json', $identity, MUST_EXIST), true);
        $isstrict = $this->survey->anonymity_mode === anonymity::STRICT->value;
        $conditions = ['academicsurveyid' => $this->survey->id, 'status' => responses::COMPLETED];
        $responses = $DB->get_recordset('academicsurvey_responses', $conditions, 'id', 'id, answers_json, counted_quotas');
        $count = 0;
        foreach ($responses as $response) {
            $counts = answer_values::from_json($response->answers_json)->fulfil($rule);
            $count += (int) $counts;
            $before = self::split($response->counted_quotas);
            if (!$isstrict && $counts !== in_array($key, $before, true)) {
                $keys = $counts ? [...$before, $key] : array_diff($before, [$key]);
                $DB->set_field('academicsurvey_responses', 'counted_quotas', implode(',', $keys), ['id' => $response->id]);
            }
        }
        $responses->close();
        $DB->set_field(self::TABLE, 'current_count', $count, $identity);
    }
}
