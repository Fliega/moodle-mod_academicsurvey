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
use mod_academicsurvey\task\run_action;

/**
 * Decides which actions a response starts. They run later, in tasks of their own.
 *
 * Only surveys that store names start them for single responses. In all others, a message right after a submission would
 * lead from the log to the answers. There, responses wait for a daily digest that only says how many of them fit.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class action_dispatcher {
    /**
     * Constructor.
     *
     * @param survey $survey The survey.
     */
    public function __construct(
        /** @var survey The survey. */
        private readonly survey $survey,
    ) {
    }

    /**
     * Whether a new response has to wait for the digest.
     *
     * @param definition $definition Questions.
     * @return bool
     */
    public function uses_digest(definition $definition): bool {
        return $this->survey->anonymity() !== anonymity::IDENTIFIED && !empty($definition->data['actions']);
    }

    /**
     * Start the actions for a response.
     *
     * @param definition $definition Questions.
     * @param \stdClass $response Record with id, version_id and answers_json.
     */
    public function dispatch(definition $definition, \stdClass $response): void {
        if ($this->survey->anonymity() !== anonymity::IDENTIFIED) {
            return;
        }
        $values = answer_values::from_json($response->answers_json);
        foreach ($definition->data['actions'] ?? [] as $action) {
            if ($values->fulfil($action['triggerIf'] ?? null)) {
                $this->queue($action['id'], (int) $response->version_id, ['responseid' => (int) $response->id]);
            }
        }
    }

    /**
     * Start the actions for all responses that wait, if they are enough not to tell anything about single people. They are
     * compared with the actions of the published version.
     *
     * @return int Number of actions that were started.
     */
    public function digest(): int {
        global $DB;
        $versionid = (int) $this->survey->record->active_version_id;
        $conditions = ['academicsurveyid' => $this->survey->id(), 'status' => responses::COMPLETED, 'awaits_digest' => 1];
        $waiting = $DB->get_records_menu('academicsurvey_responses', $conditions, 'id', 'id, answers_json');
        $json = $DB->get_field('academicsurvey_versions', 'schema_json', ['id' => $versionid]);
        $limit = small_groups::limit($this->survey);
        if (!$json || count($waiting) < $limit) {
            return 0;
        }
        $waiting = array_map(answer_values::from_json(...), $waiting);
        $total = count($waiting);
        $started = 0;
        $transaction = $DB->start_delegated_transaction();
        foreach (definition::from_json($json)->data['actions'] ?? [] as $action) {
            $rule = $action['triggerIf'] ?? null;
            $matches = count(array_filter($waiting, static fn(answer_values $values): bool => $values->fulfil($rule)));
            if ($matches) {
                $isshown = $matches >= $limit && ($matches === $total || $total - $matches >= $limit);
                $this->queue($action['id'], $versionid, ['matches' => $isshown ? $matches : null, 'total' => $total]);
                $started++;
            }
        }
        foreach (array_chunk(array_keys($waiting), 1000) as $ids) {
            [$insql, $params] = $DB->get_in_or_equal($ids);
            $DB->set_field_select('academicsurvey_responses', 'awaits_digest', 0, "id $insql", $params);
        }
        $transaction->allow_commit();
        return $started;
    }

    /**
     * Let a task run an action.
     *
     * @param string $id ID of the action.
     * @param int $versionid Version it belongs to.
     * @param array $data What it is about: the response, or the numbers of a digest.
     */
    private function queue(string $id, int $versionid, array $data): void {
        $task = new run_action();
        $task->set_component('mod_academicsurvey');
        $task->set_custom_data(['cmid' => (int) $this->survey->cm->id, 'versionid' => $versionid, 'action' => $id] + $data);
        \core\task\manager::queue_adhoc_task($task);
    }
}
