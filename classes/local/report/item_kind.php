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

namespace mod_academicsurvey\local\report;

/**
 * What a report can show about something that was asked.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
enum item_kind: string {
    // One or several of a list of options.
    case CHOICE = 'choice';

    // Whole number from 0 to 10, for the Net Promoter Score.
    case SCORE = 'score';

    // Any number.
    case NUMBER = 'number';

    // Options with their places.
    case RANKING = 'ranking';

    // Points on an image.
    case POINTS = 'points';

    // Text that somebody has to read.
    case TEXT = 'text';

    // Uploaded files.
    case FILES = 'files';

    /**
     * Whether the answers divide people into groups that can be compared.
     *
     * @return bool
     */
    public function can_split(): bool {
        return $this === self::CHOICE || $this === self::SCORE;
    }

    /**
     * Whether a crosstab can show how groups differ in this.
     *
     * @return bool
     */
    public function can_compare(): bool {
        return $this->can_split() || $this === self::NUMBER;
    }

    /**
     * Whether single answers can be read and tagged.
     *
     * @return bool
     */
    public function can_read(): bool {
        return $this === self::TEXT || $this === self::FILES;
    }
}
