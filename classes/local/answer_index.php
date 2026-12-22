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
use mod_academicsurvey\local\logic\values;
use mod_academicsurvey\local\schema\definition;
use mod_academicsurvey\local\schema\question_type;

/**
 * Turns the answers of a response into rows of the table academicsurvey_ans_items, which reports read.
 *
 * | Answer | row_index | option_key | numeric_val | text_val |
 * | --- | --- | --- | --- | --- |
 * | Choice, one row for each option | 0 | Option | Code | Text of "Other" |
 * | Matrix, one row for each option | Row, from 1 | Option | Code | |
 * | Number on a scale | 0 | | Number | |
 * | Text | 0 | | Number, if the text has to be one | Text |
 * | Ranking, one row for each option | 0 | Option | Place, from 1 | Text of "Other" |
 * | Table, one row for each cell | Row, from 1 | Column | Number, or code of the option | Text, or option |
 * | Points on an image, two rows for each | Point, from 1 | x or y | Percent of the image | |
 * | Files, one row for each | File, from 1 | | | Token and name, see {@see uploads} |
 * | Hidden variable, calculated field | 0 | | Number | Text |
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class answer_index {
    /**
     * Rows for a response.
     *
     * @param definition $definition Questions.
     * @param evaluation $evaluation Answers.
     * @param string[] $hidden Hidden variables by key.
     * @return array[] Values by column, without those that are the same for the whole response.
     */
    public static function rows(definition $definition, evaluation $evaluation, array $hidden): array {
        $rows = [];
        foreach ($evaluation->questions as $key) {
            if (isset($evaluation->answers[$key])) {
                $rows[] = self::question($definition->questions[$key], $evaluation->answers);
            }
        }
        foreach ($hidden + $evaluation->calculated as $key => $value) {
            $isnumber = is_int($value) || is_float($value) || is_bool($value);
            if ($isnumber || is_string($value)) {
                $rows[] = [self::row($key, number: $isnumber ? $value : null, text: $isnumber ? null : $value)];
            }
        }
        return array_merge(...$rows);
    }

    /**
     * Rows for a question.
     *
     * @param array $question Question.
     * @param array $answers All answers by key.
     * @return array[]
     */
    private static function question(array $question, array $answers): array {
        $key = $question['key'];
        $answer = $answers[$key];
        return match (question_type::from($question['type'])) {
            question_type::SINGLE_CHOICE, question_type::MULTI_CHOICE => self::options($question, (array) $answer, 0, $answers),
            question_type::LIKERT_MATRIX => self::matrix($question, $answer),
            question_type::NPS, question_type::SLIDER => [self::row($key, number: $answer)],
            question_type::SHORT_TEXT => [self::row(
                $key,
                number: ($question['validation']['format'] ?? 'text') === 'number' ? values::number($answer) : null,
                text: $answer
            )],
            question_type::LONG_TEXT => [self::row($key, text: $answer)],
            question_type::RANKED_CHOICE => self::ranking($question, $answer, $answers),
            question_type::REPEATING_TABLE => self::table($question, $answer),
            question_type::HOTSPOT => self::points($key, $answer),
            question_type::FILE_UPLOAD => array_map(
                static fn(int $i, string $entry): array => self::row($key, $i + 1, text: $entry),
                array_keys($answer),
                $answer
            ),
            question_type::SECTION_INFO => [],
        };
    }

    /**
     * Rows for chosen options.
     *
     * @param array $question Question.
     * @param string[] $chosen Keys of the options.
     * @param int $number Number of the row in a matrix.
     * @param array $answers All answers by key.
     * @return array[]
     */
    private static function options(array $question, array $chosen, int $number, array $answers): array {
        $codes = array_column($question['options'], 'code', 'key');
        $key = $question['key'];
        $rows = [];
        foreach ($chosen as $option) {
            $rows[] = self::row($key, $number, $option, $codes[$option] ?? null, $answers["$key:$option"] ?? null);
        }
        return $rows;
    }

    /**
     * Rows for a matrix.
     *
     * @param array $question Question.
     * @param array $answer Options by row.
     * @return array[]
     */
    private static function matrix(array $question, array $answer): array {
        $rows = [];
        foreach (array_column($question['rows'], 'key') as $i => $row) {
            $rows[] = self::options($question, (array) ($answer[$row] ?? []), $i + 1, []);
        }
        return array_merge(...$rows);
    }

    /**
     * Rows for a ranking.
     *
     * @param array $question Question.
     * @param string[] $ranked Keys of the options, best first.
     * @param array $answers All answers by key.
     * @return array[]
     */
    private static function ranking(array $question, array $ranked, array $answers): array {
        $key = $question['key'];
        $rows = [];
        foreach ($ranked as $i => $option) {
            $rows[] = self::row($key, 0, $option, $i + 1, $answers["$key:$option"] ?? null);
        }
        return $rows;
    }

    /**
     * Rows for a table.
     *
     * @param array $question Question.
     * @param array[] $answer Cells by key of the column, for each row.
     * @return array[]
     */
    private static function table(array $question, array $answer): array {
        $rows = [];
        foreach ($answer as $i => $cells) {
            foreach ($question['columns'] as $column) {
                $cell = $cells[$column['key']] ?? null;
                if ($cell === null) {
                    continue;
                }
                $number = match ($column['type']) {
                    'number' => values::number($cell),
                    'choice' => array_column($column['options'], 'code', 'key')[$cell] ?? null,
                    default => null,
                };
                $rows[] = self::row($question['key'], $i + 1, $column['key'], $number, $cell);
            }
        }
        return $rows;
    }

    /**
     * Rows for points on an image.
     *
     * @param string $key Key of the question.
     * @param array[] $points Points.
     * @return array[]
     */
    private static function points(string $key, array $points): array {
        $rows = [];
        foreach ($points as $i => $point) {
            $rows[] = self::row($key, $i + 1, 'x', $point['x']);
            $rows[] = self::row($key, $i + 1, 'y', $point['y']);
        }
        return $rows;
    }

    /**
     * A row.
     *
     * @param string $key Key of the question.
     * @param int $index Number of the row, point or file.
     * @param string|null $option Key of the option or column.
     * @param int|float|bool|null $number Number.
     * @param string|null $text Text.
     * @return array
     */
    private static function row(
        string $key,
        int $index = 0,
        ?string $option = null,
        int|float|bool|null $number = null,
        ?string $text = null
    ): array {
        return [
            'question_key' => $key,
            'row_index' => $index,
            'option_key' => $option,
            // As a text, because database drivers shorten large numbers.
            'numeric_val' => $number === null ? null : sprintf('%.4F', $number),
            'text_val' => $text,
        ];
    }
}
