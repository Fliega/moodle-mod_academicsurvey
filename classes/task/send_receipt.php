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

use mod_academicsurvey\local\notifier;
use mod_academicsurvey\local\survey;

/**
 * Confirms to a person that they have submitted a survey. It says nothing about the answers.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class send_receipt extends survey_task {
    #[\Override]
    public function get_name(): string {
        return get_string('task:send_receipt', 'mod_academicsurvey');
    }

    #[\Override]
    protected function run(survey $survey, \stdClass $data): void {
        $user = \core_user::get_user($this->get_userid(), '*', MUST_EXIST);
        notifier::send($survey, 'receipt', $user, static function () use ($survey): array {
            $a = notifier::names($survey);
            return [
                get_string('message:receipt_subject', 'mod_academicsurvey', $a),
                get_string('message:receipt', 'mod_academicsurvey', $a),
            ];
        });
    }
}
