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

use mod_academicsurvey\local\survey;

/**
 * Something that is done later for a survey.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class survey_task extends \core\task\adhoc_task {
    #[\Override]
    public function execute(): void {
        $data = $this->get_custom_data();
        // The survey may be gone since the task was created.
        if (get_coursemodule_from_id('academicsurvey', $data->cmid)) {
            $this->run(survey::from_cmid((int) $data->cmid), $data);
        }
    }

    /**
     * Do it.
     *
     * @param survey $survey The survey.
     * @param \stdClass $data Data of the task.
     */
    abstract protected function run(survey $survey, \stdClass $data): void;
}
