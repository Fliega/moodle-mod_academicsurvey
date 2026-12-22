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

namespace mod_academicsurvey\local\schema;

use mod_academicsurvey\local\anonymity;

/**
 * What a survey can use from the site: in texts, and stored with a response as a hidden variable.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
enum context_field: string {
    // Short name of the course.
    case COURSE_SHORTNAME = 'course.shortname';

    // Full name of the course.
    case COURSE_FULLNAME = 'course.fullname';

    // Name of a site-wide group of the person.
    case USER_COHORT = 'user.cohort';

    // Name of a course group of the person.
    case USER_GROUP = 'user.group';

    // Role of the person in the course.
    case USER_ROLE = 'user.role';

    // Language of the person.
    case USER_LANG = 'user.lang';

    // First name of the person.
    case USER_FIRSTNAME = 'user.firstname';

    // Full name of the person.
    case USER_FULLNAME = 'user.fullname';

    /**
     * Whether a survey may use this. Names need a survey that stores names, and strict anonymity excludes everything about
     * the person.
     *
     * @param anonymity $mode Privacy mode of the survey.
     * @return bool
     */
    public function is_allowed(anonymity $mode): bool {
        return match ($this) {
            self::COURSE_SHORTNAME, self::COURSE_FULLNAME => true,
            self::USER_FIRSTNAME, self::USER_FULLNAME => $mode === anonymity::IDENTIFIED,
            default => $mode !== anonymity::STRICT,
        };
    }

    /**
     * Whether this is the same for everybody in the course.
     *
     * @return bool
     */
    public function is_about_course(): bool {
        return $this === self::COURSE_SHORTNAME || $this === self::COURSE_FULLNAME;
    }

    /**
     * Name for people who edit questions.
     *
     * @return string
     */
    public function label(): string {
        return get_string('contextfield:' . str_replace('.', '_', $this->value), 'mod_academicsurvey');
    }
}
