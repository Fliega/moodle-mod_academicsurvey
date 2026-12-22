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

/**
 * What somebody finds when they open a survey.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
enum survey_state: string {
    // No version was published.
    case UNPUBLISHED = 'unpublished';

    // The survey opens later.
    case NOT_OPEN = 'notopen';

    // The survey is over.
    case CLOSED = 'closed';

    // There are enough responses.
    case FULL = 'full';

    // The person has answered, and only one response is allowed.
    case SUBMITTED = 'submitted';

    // The person may look, but not answer.
    case NOT_ALLOWED = 'notallowed';

    // The person can answer.
    case READY = 'ready';
}
