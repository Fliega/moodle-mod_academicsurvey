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

use mod_academicsurvey\local\logic\evaluation;
use mod_academicsurvey\local\schema\definition;
use mod_academicsurvey\local\schema\question_type;

/**
 * Looks for signs that a survey was answered in a hurry or without reading.
 *
 * Reports can leave such responses out. They are never rejected.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class quality_checker {
    /** The survey was answered faster than it can be read. */
    public const SPEEDER = 'speeder';

    /** All rows of a matrix have the same answer. */
    public const STRAIGHTLINER = 'straightliner';

    /** Nothing was found. */
    public const NONE = 'none';

    /** @var int Seconds a question takes at least. */
    private const SECONDS_PER_QUESTION = 2;

    /** @var int Rows with the same answer that are suspicious. */
    private const ROWS = 5;

    /**
     * Check a response.
     *
     * @param definition $definition Questions.
     * @param evaluation $evaluation Answers.
     * @param int $duration Seconds it took to answer.
     * @return string Flags, separated by commas.
     */
    public static function analyze(definition $definition, evaluation $evaluation, int $duration): string {
        $asked = 0;
        $flags = [];
        foreach ($evaluation->questions as $key) {
            $type = question_type::from($definition->questions[$key]['type']);
            $asked += (int) ($type !== question_type::SECTION_INFO);
            if ($type === question_type::LIKERT_MATRIX && self::is_straight($evaluation->answers[$key] ?? [])) {
                $flags[self::STRAIGHTLINER] = self::STRAIGHTLINER;
            }
        }
        if ($duration < $asked * self::SECONDS_PER_QUESTION) {
            $flags = [self::SPEEDER => self::SPEEDER] + $flags;
        }
        return implode(',', $flags) ?: self::NONE;
    }

    /**
     * Whether enough rows were answered, and all in the same way.
     *
     * @param array $rows Answers by row.
     * @return bool
     */
    private static function is_straight(array $rows): bool {
        return count($rows) >= self::ROWS && count(array_unique(array_map('json_encode', $rows))) === 1;
    }
}
