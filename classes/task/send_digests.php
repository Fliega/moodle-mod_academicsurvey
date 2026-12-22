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

use mod_academicsurvey\local\action_dispatcher;
use mod_academicsurvey\local\responses;
use mod_academicsurvey\local\survey;

/**
 * Starts the actions of surveys without names, once a day for all new responses together.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class send_digests extends \core\task\scheduled_task {
    #[\Override]
    public function get_name(): string {
        return get_string('task:send_digests', 'mod_academicsurvey');
    }

    #[\Override]
    public function execute(): void {
        global $DB;
        $sql = 'SELECT DISTINCT academicsurveyid FROM {academicsurvey_responses} WHERE awaits_digest = 1 AND status = ?';
        $started = 0;
        foreach ($DB->get_fieldset_sql($sql, [responses::COMPLETED]) as $id) {
            $cm = get_coursemodule_from_instance('academicsurvey', $id);
            if ($cm) {
                $started += (new action_dispatcher(survey::from_cmid((int) $cm->id)))->digest();
            }
        }
        mtrace("Actions started: $started");
    }
}
