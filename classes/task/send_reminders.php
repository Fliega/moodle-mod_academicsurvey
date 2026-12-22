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

use mod_academicsurvey\local\reminder_manager;

/**
 * Finds surveys that close soon and people who have not answered them.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class send_reminders extends \core\task\scheduled_task {
    #[\Override]
    public function get_name(): string {
        return get_string('task:send_reminders', 'mod_academicsurvey');
    }

    #[\Override]
    public function execute(): void {
        mtrace('People to remind: ' . reminder_manager::queue_due());
    }
}
