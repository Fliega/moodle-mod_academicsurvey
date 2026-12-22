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

declare(strict_types=1);

namespace mod_academicsurvey\completion;

use core_completion\activity_custom_completion;
use mod_academicsurvey\local\responses;

/**
 * Completion by submitting the survey.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class custom_completion extends activity_custom_completion {
    #[\Override]
    public function get_state(string $rule): int {
        $this->validate_rule($rule);
        $submissions = responses::submissions((int) $this->cm->instance, (int) $this->userid);
        return $submissions > 0 ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE;
    }

    #[\Override]
    public static function get_defined_custom_rules(): array {
        return ['completionsubmit'];
    }

    #[\Override]
    public function get_custom_rule_descriptions(): array {
        return ['completionsubmit' => get_string('completiondetail:submit', 'mod_academicsurvey')];
    }

    #[\Override]
    public function get_sort_order(): array {
        return ['completionview', 'completionsubmit', 'completionusegrade', 'completionpassgrade'];
    }
}
