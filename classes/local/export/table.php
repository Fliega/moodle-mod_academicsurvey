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

namespace mod_academicsurvey\local\export;

/**
 * A table that can be written to a file.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class table {
    /**
     * Constructor.
     *
     * @param string $title Name.
     * @param string[] $header Names of the columns.
     * @param array[] $rows Texts, numbers or null by position of the column.
     */
    public function __construct(
        /** @var string Name. */
        public readonly string $title,
        /** @var string[] Names of the columns. */
        public readonly array $header,
        /** @var array[] Texts, numbers or null by position of the column. */
        public readonly array $rows,
    ) {
    }
}
