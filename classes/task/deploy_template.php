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

use mod_academicsurvey\local\deployer;
use mod_academicsurvey\local\deployment;

/**
 * Makes a survey from a template in one course.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class deploy_template extends \core\task\adhoc_task {
    #[\Override]
    public function get_name(): string {
        return get_string('task:deploy_template', 'mod_academicsurvey');
    }

    #[\Override]
    public function execute(): void {
        global $DB;
        $data = $this->get_custom_data();
        $deployment = new deployment(...(array) $data->deployment);
        // The template may be gone since the task was created.
        if ($DB->record_exists('academicsurvey_templates', ['id' => $deployment->templateid])) {
            deployer::run($deployment, (int) $data->courseid, (int) $this->get_userid());
        }
    }
}
