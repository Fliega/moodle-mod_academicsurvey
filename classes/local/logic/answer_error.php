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

namespace mod_academicsurvey\local\logic;

/**
 * Why an answer cannot be submitted.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class answer_error {
    /**
     * Constructor.
     *
     * @param string $code Reason, for example "required" or "toolong".
     * @param int|float|string|null $limit The limit that was missed, if there is one.
     * @param string|null $at Cell of a table, as number of the row and key of the column: 0.name.
     */
    public function __construct(
        /** @var string Reason, for example "required" or "toolong". */
        public readonly string $code,
        /** @var int|float|string|null The limit that was missed, if there is one. */
        public readonly int|float|string|null $limit = null,
        /** @var string|null Cell of a table, as number of the row and key of the column: 0.name. */
        public readonly ?string $at = null,
    ) {
    }
}
