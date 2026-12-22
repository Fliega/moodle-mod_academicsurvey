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

/**
 * Something that is wrong with the questions of a survey.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class problem {
    /**
     * Constructor.
     *
     * @param string $path Where it is, for example pages.0.questions.2.label.
     * @param string $code What it is, for example "unknown", "duplicate" or "order".
     * @param bool $blocksdraft Whether not even a draft can be saved, because the content cannot be read safely.
     */
    public function __construct(
        /** @var string Where it is, for example pages.0.questions.2.label. */
        public readonly string $path,
        /** @var string What it is, for example "unknown", "duplicate" or "order". */
        public readonly string $code,
        /** @var bool Whether not even a draft can be saved, because the content cannot be read safely. */
        public readonly bool $blocksdraft = false,
    ) {
    }
}
