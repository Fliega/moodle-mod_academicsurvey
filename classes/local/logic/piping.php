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
 * Placeholders such as {{q_name}} or {{course.fullname}} in texts.
 *
 * The browser has the same rules in frontend/src/engine/piping.ts. The cases in tests/fixtures/engine check both.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class piping {
    /** @var string Pattern of a placeholder. */
    private const PLACEHOLDER = '/\{\{[ ]*(' . expression::NAME . ')[ ]*\}\}/';

    /**
     * Fill in the placeholders.
     *
     * @param string $text Text.
     * @param \Closure $lookup Gets a name and returns the text for it. Values that people entered are not cleaned.
     * @param bool $html Whether the text is HTML, so values have to be escaped.
     * @return string
     */
    public static function fill(string $text, \Closure $lookup, bool $html = false): string {
        return (string) preg_replace_callback(self::PLACEHOLDER, static function (array $match) use ($lookup, $html): string {
            $value = $lookup($match[1]);
            return $html ? htmlspecialchars($value, ENT_QUOTES | ENT_HTML401, 'UTF-8') : $value;
        }, $text);
    }

    /**
     * Names in the placeholders of a text.
     *
     * @param string $text Text.
     * @return string[]
     */
    public static function names(string $text): array {
        preg_match_all(self::PLACEHOLDER, $text, $matches);
        return array_values(array_unique($matches[1]));
    }
}
