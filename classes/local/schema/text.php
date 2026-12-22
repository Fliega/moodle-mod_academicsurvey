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
 * A text of a survey that can be translated.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class text {
    /**
     * Constructor.
     *
     * @param string $path Where it is. Made of keys, so it stays the same when questions are moved.
     * @param string $source The text as the author wrote it.
     * @param int $limit Most characters.
     * @param string $question Key of the question it belongs to. Empty for titles of pages.
     */
    public function __construct(
        /** @var string Where it is. Made of keys, so it stays the same when questions are moved. */
        public readonly string $path,
        /** @var string The text as the author wrote it. */
        public readonly string $source,
        /** @var int Most characters. */
        public readonly int $limit,
        /** @var string Key of the question it belongs to. Empty for titles of pages. */
        public readonly string $question,
    ) {
    }

    /**
     * Name for a form field. It changes with the text, so nobody translates a text that is no longer there.
     *
     * @return string 32 characters.
     */
    public function id(): string {
        return substr(hash('sha256', "$this->path\n$this->source"), 0, 32);
    }
}
