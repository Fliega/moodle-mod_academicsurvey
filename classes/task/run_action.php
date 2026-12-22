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

namespace mod_academicsurvey\task;

use mod_academicsurvey\local\action_runner;
use mod_academicsurvey\local\anonymity;
use mod_academicsurvey\local\responses;
use mod_academicsurvey\local\schema\definition;
use mod_academicsurvey\local\survey;

/**
 * Runs an action after a survey was submitted.
 *
 * The task has no answers, only the ID of the response. If the response is deleted before, nothing is sent.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class run_action extends survey_task {
    #[\Override]
    public function get_name(): string {
        return get_string('task:run_action', 'mod_academicsurvey');
    }

    #[\Override]
    protected function run(survey $survey, \stdClass $data): void {
        global $DB;
        $conditions = ['id' => $data->versionid, 'academicsurveyid' => $survey->id()];
        $json = $DB->get_field('academicsurvey_versions', 'schema_json', $conditions);
        $definition = $json ? definition::from_json($json) : null;
        $action = array_column($definition?->data['actions'] ?? [], null, 'id')[$data->action] ?? null;
        if (!$action) {
            return;
        }
        $runner = new action_runner($survey, $definition, $action);
        if (!isset($data->responseid)) {
            $runner->run_for_digest($data->matches, $data->total);
            return;
        }
        $conditions = ['id' => $data->responseid, 'academicsurveyid' => $survey->id(), 'status' => responses::COMPLETED];
        $response = $DB->get_record('academicsurvey_responses', $conditions);
        if ($response && $survey->anonymity() === anonymity::IDENTIFIED) {
            $runner->run_for_response($response);
        }
    }
}
