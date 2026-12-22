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

namespace mod_academicsurvey\local\report;

use mod_academicsurvey\local\anonymity;
use mod_academicsurvey\local\responses;
use mod_academicsurvey\local\survey;

/**
 * Compares what the same people have answered in two surveys of a panel.
 *
 * People are matched by user in surveys with names, and by pseudonym in all others. Nobody sees who they are. The reports of the
 * surveys show the results of everybody, so those who cannot be matched have to be nobody or enough people as well.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class panel {
    /**
     * Constructor.
     *
     * @param survey $survey A survey of the panel.
     */
    public function __construct(
        /** @var survey A survey of the panel. */
        private readonly survey $survey,
    ) {
    }

    /**
     * Surveys of the panel whose reports the current user may see, in the order in which people answer them.
     *
     * @return survey[] By ID of the course module. Empty if the survey is not in a panel.
     */
    public function surveys(): array {
        global $DB;
        if (!$this->survey->record->panel_uuid || $this->survey->anonymity() === anonymity::STRICT) {
            return [];
        }
        $sql = "SELECT cm.id
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = 'academicsurvey'
                  JOIN {academicsurvey} s ON s.id = cm.instance
                 WHERE s.panel_uuid = ? AND s.anonymity_mode = ? AND cm.deletioninprogress = 0
              ORDER BY s.timeopen, s.id";
        $surveys = [];
        foreach ($DB->get_fieldset_sql($sql, [$this->survey->record->panel_uuid, $this->survey->record->anonymity_mode]) as $id) {
            if (has_capability('mod/academicsurvey:viewreports', \context_module::instance((int) $id))) {
                $surveys[(int) $id] = survey::from_cmid((int) $id);
            }
        }
        return $surveys;
    }

    /**
     * Compare two surveys.
     *
     * @param survey $from The earlier survey.
     * @param survey $to The later survey.
     * @return array The smallest group as "limit", the number of people in both as "people", null if they are too few, and the
     *     results of the questions that both ask as "items".
     */
    public static function compare(survey $from, survey $to): array {
        $limit = max(small_groups::limit($from), small_groups::limit($to));
        [$early, $earlyall] = self::load_people($from);
        [$late, $lateall] = self::load_people($to);
        $pairs = [];
        foreach (array_intersect_key($early, $late) as $person => $id) {
            $pairs[$id] = $late[$person];
        }
        if (!self::is_visible($pairs, $earlyall, $lateall, $limit) || !$pairs) {
            return ['limit' => $limit, 'people' => null, 'items' => []];
        }
        $items = [];
        $others = self::items_of($to);
        $before = new answers($from);
        $after = new answers($to);
        foreach (self::items_of($from) as $id => $item) {
            if (isset($others[$id]) && $others[$id]->kind === $item->kind) {
                $values = [$before->of($item), $after->of($others[$id])];
                $items[] = ['item' => $others[$id]] + self::result($item, $others[$id], $values, $pairs, $limit);
            }
        }
        return ['limit' => $limit, 'people' => count($pairs), 'items' => $items];
    }

    /**
     * Compare an item.
     *
     * @param item $old The item in the earlier survey.
     * @param item $new The item in the later survey.
     * @param array[][] $values Answers to the earlier and the later survey by ID of the response.
     * @param int[] $pairs Later responses by earlier response of the same person.
     * @param int $limit Smallest group to show.
     * @return array Number of people as "people", null if the result is hidden, and the results.
     */
    private static function result(item $old, item $new, array $values, array $pairs, int $limit): array {
        [$before, $after] = $values;
        $pairs = array_filter(
            $pairs,
            static fn(int $late, int $early): bool => isset($before[$early]) && isset($after[$late]),
            ARRAY_FILTER_USE_BOTH
        );
        if (!$pairs || !self::is_visible($pairs, $before, $after, $limit)) {
            return ['people' => null];
        }
        $before = array_intersect_key($before, $pairs);
        $after = array_intersect_key($after, array_flip($pairs));
        if ($new->kind === item_kind::CHOICE) {
            return ['people' => count($pairs), 'options' => self::options($old, $new, $before, $after)];
        }
        $directions = ['up' => 0, 'same' => 0, 'down' => 0];
        foreach ($pairs as $early => $late) {
            $change = round(summary::mean($after[$late]) - summary::mean($before[$early]), 4);
            $directions[$change > 0 ? 'up' : ($change < 0 ? 'down' : 'same')]++;
        }
        foreach (array_keys(small_groups::visible($directions, $limit), false, true) as $hidden) {
            $directions[$hidden] = null;
        }
        $mean = static fn(array $answers): float => summary::mean(array_map(summary::mean(...), $answers));
        return [
            'people' => count($pairs),
            'before' => $mean($before),
            'after' => $mean($after),
            'directions' => $directions,
        ];
    }

    /**
     * How often each option was chosen. Options can be in one of the surveys only.
     *
     * @param item $old The item in the earlier survey.
     * @param item $new The item in the later survey.
     * @param array[] $before Earlier answers.
     * @param array[] $after Later answers.
     * @return array[] Each with label, before and after.
     */
    private static function options(item $old, item $new, array $before, array $after): array {
        $count = static fn(array $answers, string $key): int => count(array_filter(
            $answers,
            static fn(array $options): bool => isset($options[$key])
        ));
        $result = [];
        foreach ($new->options + $old->options as $key => $label) {
            $key = (string) $key;
            $result[] = ['label' => $label, 'before' => $count($before, $key), 'after' => $count($after, $key)];
        }
        return $result;
    }

    /**
     * Whether results of the matched people can be shown next to those of everybody, in both surveys.
     *
     * @param int[] $pairs Later responses by earlier response.
     * @param array $before All earlier responses as keys.
     * @param array $after All later responses as keys.
     * @param int $limit Smallest group to show.
     * @return bool
     */
    private static function is_visible(array $pairs, array $before, array $after, int $limit): bool {
        foreach ([$before, $after] as $all) {
            $sizes = ['in' => count($pairs), 'out' => count($all) - count($pairs)];
            if (!small_groups::visible($sizes, $limit)['in']) {
                return false;
            }
        }
        return true;
    }

    /**
     * What can be compared in a survey. Values from links and the like say nothing about a change.
     *
     * @param survey $survey The survey.
     * @return item[] By ID.
     */
    private static function items_of(survey $survey): array {
        $items = [];
        foreach (array_merge(...array_values((new catalog($survey))->by_question())) as $item) {
            if ($item->kind->can_compare() && $item->scope !== item::VALUE) {
                $items[$item->id()] = $item;
            }
        }
        return $items;
    }

    /**
     * Who has answered a survey.
     *
     * @param survey $survey The survey.
     * @return array IDs of the last response by person, and all responses as keys.
     */
    private static function load_people(survey $survey): array {
        global $DB;
        $conditions = ['academicsurveyid' => $survey->id(), 'status' => responses::COMPLETED];
        $fields = 'id, userid, respondent_hash';
        $all = $DB->get_records('academicsurvey_responses', $conditions, 'timesubmitted, id', $fields);
        $people = [];
        foreach ($all as $id => $response) {
            $person = $response->userid > 0 ? "user:$response->userid" : (string) $response->respondent_hash;
            if ($person !== '') {
                $people[$person] = (int) $id;
            }
        }
        return [$people, $all];
    }
}
