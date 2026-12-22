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

use mod_academicsurvey\local\schema\question_type;

/**
 * Reads the answer to a question as the browser sent it.
 *
 * Methods return the answer in its only form, or null if there is none, and the reason why it cannot be submitted, or null.
 * An answer that cannot come from the question has the error "invalid" and is dropped.
 *
 * The browser has the same rules in frontend/src/engine/answers.ts. The cases in tests/fixtures/engine check both.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class answer_reader {
    /** @var int Most rows of a table. */
    private const MAX_ROWS = 100;

    /** @var int Most points on an image, and most files. */
    private const MAX_ENTRIES = 20;

    /**
     * Read an answer.
     *
     * @param array $question Question.
     * @param mixed $answer Answer, or null.
     * @return array Answer and {@see answer_error}, each can be null.
     */
    public static function read(array $question, mixed $answer): array {
        $type = question_type::from($question['type']);
        if ($type === question_type::SECTION_INFO) {
            return [null, null];
        }
        [$value, $error] = $answer === null ? [null, null] : self::read_type($type, $question, $answer);
        if (!$error && !empty($question['required'])) {
            $error = self::check_complete($type, $question, $value);
        }
        return [$value, $error];
    }

    /**
     * Read the text that belongs to an option such as "Other".
     *
     * @param mixed $answer Text, or null.
     * @return array Answer and error, each can be null.
     */
    public static function read_option_text(mixed $answer): array {
        return $answer === null ? [null, null] : self::line($answer, []);
    }

    /**
     * Read an answer depending on the type of the question.
     *
     * @param question_type $type Type.
     * @param array $question Question.
     * @param mixed $answer Answer.
     * @return array Answer and error, each can be null.
     */
    private static function read_type(question_type $type, array $question, mixed $answer): array {
        $config = $question['config'] ?? [];
        $settings = $question['validation'] ?? [];
        return match ($type) {
            question_type::SINGLE_CHOICE => self::option($question, $answer),
            question_type::MULTI_CHOICE => self::options($question, $answer, false),
            question_type::RANKED_CHOICE => self::options($question, $answer, true),
            question_type::LIKERT_MATRIX => self::matrix($question, $answer),
            question_type::NPS => self::scale($answer, ['min' => 0, 'max' => 10, 'step' => 1]),
            question_type::SLIDER => self::scale($answer, $config),
            question_type::SHORT_TEXT => self::line($answer, $settings),
            question_type::LONG_TEXT => self::lines($answer, $settings),
            question_type::REPEATING_TABLE => self::table($question, $answer),
            question_type::HOTSPOT => self::points($answer, $settings),
            default => self::files($answer, $config),
        };
    }

    /**
     * Whether a required question is answered.
     *
     * @param question_type $type Type.
     * @param array $question Question.
     * @param mixed $value Answer.
     * @return answer_error|null
     */
    private static function check_complete(question_type $type, array $question, mixed $value): ?answer_error {
        if ($value === null) {
            return new answer_error('required');
        }
        $isopen = $type === question_type::LIKERT_MATRIX && count($value) < count($question['rows'] ?? []);
        return $isopen ? new answer_error('rows') : null;
    }

    /**
     * An answer that cannot come from the question.
     *
     * @return array
     */
    private static function invalid(): array {
        return [null, new answer_error('invalid')];
    }

    /**
     * Whether something is a list with a limited number of entries.
     *
     * @param mixed $value Value.
     * @param int $max Most entries.
     * @return bool
     */
    private static function is_list(mixed $value, int $max): bool {
        return is_array($value) && array_is_list($value) && count($value) <= $max;
    }

    /**
     * Check how many entries a list has.
     *
     * @param array $entries Entries.
     * @param int $min Fewest entries, if there are any.
     * @param int $max Most entries.
     * @return array Entries and error, each can be null.
     */
    private static function counted(array $entries, int $min, int $max): array {
        $count = count($entries);
        return [$entries ?: null, match (true) {
            $count > 0 && $count < $min => new answer_error('toofew', $min),
            $count > $max => new answer_error('toomany', $max),
            default => null,
        }];
    }

    /**
     * Key of an option.
     *
     * @param array $question Question, or column of a table.
     * @param mixed $answer Answer.
     * @return array Answer and error, each can be null.
     */
    private static function option(array $question, mixed $answer): array {
        $keys = array_column($question['options'] ?? [], 'key');
        return in_array($answer, $keys, true) ? [$answer, null] : self::invalid();
    }

    /**
     * List of option keys.
     *
     * @param array $question Question.
     * @param mixed $answer Answer.
     * @param bool $ranked Whether the order matters. Otherwise the options of the question give the order.
     * @return array Answer and error, each can be null.
     */
    private static function options(array $question, mixed $answer, bool $ranked): array {
        $keys = array_column($question['options'] ?? [], 'key');
        if (!self::is_list($answer, count($keys))) {
            return self::invalid();
        }
        $chosen = array_values(array_filter($keys, static fn(string $key): bool => in_array($key, $answer, true)));
        // Unknown and repeated keys are missing here.
        if (count($chosen) !== count($answer)) {
            return self::invalid();
        }
        $settings = $question['validation'] ?? [];
        return self::counted($ranked ? $answer : $chosen, $settings['minSelected'] ?? 0, $settings['maxSelected'] ?? count($keys));
    }

    /**
     * Options by row.
     *
     * @param array $question Question.
     * @param mixed $answer Answer.
     * @return array Answer and error, each can be null.
     */
    private static function matrix(array $question, mixed $answer): array {
        $rows = array_column($question['rows'] ?? [], 'key');
        if (!is_array($answer) || array_diff(array_keys($answer), $rows)) {
            return self::invalid();
        }
        $values = [];
        foreach ($rows as $row) {
            if (!isset($answer[$row])) {
                continue;
            }
            $ismultiple = !empty($question['config']['multiple']);
            [$value, $error] = $ismultiple
                ? self::options($question, $answer[$row], false)
                : self::option($question, $answer[$row]);
            if ($error) {
                return self::invalid();
            }
            if ($value !== null) {
                $values[$row] = $value;
            }
        }
        return [$values ?: null, null];
    }

    /**
     * Number on a scale.
     *
     * @param mixed $answer Answer.
     * @param array $scale Smallest and largest number, and the step.
     * @return array Answer and error, each can be null.
     */
    private static function scale(mixed $answer, array $scale): array {
        $number = is_int($answer) || is_float($answer) ? values::number($answer) : null;
        if ($number === null || $number < $scale['min'] || $number > $scale['max']) {
            return self::invalid();
        }
        $steps = ($number - $scale['min']) / (($scale['step'] ?? 1) ?: 1);
        return abs($steps - floor($steps + 0.5)) < 1.0e-6 ? [$number, null] : self::invalid();
    }

    /**
     * Text on one line.
     *
     * @param mixed $answer Answer.
     * @param array $settings Validation settings.
     * @return array Answer and error, each can be null.
     */
    private static function line(mixed $answer, array $settings): array {
        $text = text_format::line($answer);
        return match ($text) {
            null => self::invalid(),
            '' => [null, null],
            default => [$text, text_format::check_line($text, $settings)],
        };
    }

    /**
     * Text on several lines.
     *
     * @param mixed $answer Answer.
     * @param array $settings Validation settings.
     * @return array Answer and error, each can be null.
     */
    private static function lines(mixed $answer, array $settings): array {
        $text = text_format::lines($answer);
        return match ($text) {
            null => self::invalid(),
            '' => [null, null],
            default => [$text, text_format::check_lines($text, $settings)],
        };
    }

    /**
     * Rows of a table. Empty rows are dropped.
     *
     * @param array $question Question.
     * @param mixed $answer Answer.
     * @return array Answer and error, each can be null.
     */
    private static function table(array $question, mixed $answer): array {
        if (!self::is_list($answer, self::MAX_ROWS)) {
            return self::invalid();
        }
        $columns = array_column($question['columns'] ?? [], null, 'key');
        $rows = [];
        $first = null;
        foreach ($answer as $i => $row) {
            if (!is_array($row) || array_diff_key($row, $columns)) {
                return self::invalid();
            }
            [$cells, $errors] = self::cells($columns, $row, $i);
            if (in_array('invalid', array_column($errors, 'code'), true)) {
                return self::invalid();
            }
            if ($cells) {
                $rows[] = $cells;
                $first ??= $errors[0] ?? null;
            }
        }
        $settings = $question['validation'] ?? [];
        [$rows, $error] = self::counted($rows, $settings['minRows'] ?? 0, $settings['maxRows'] ?? self::MAX_ROWS);
        return [$rows, $error ?? $first];
    }

    /**
     * Cells of a row.
     *
     * @param array[] $columns Columns by key.
     * @param array $row Answers by key of the column.
     * @param int $number Number of the row.
     * @return array Cells that are not empty, and errors.
     */
    private static function cells(array $columns, array $row, int $number): array {
        $cells = [];
        $errors = [];
        foreach ($columns as $key => $column) {
            $cell = $row[$key] ?? null;
            [$value, $error] = match (true) {
                $cell === null || $cell === '' => [null, null],
                $column['type'] === 'choice' => self::option($column, $cell),
                default => self::line($cell, ['format' => $column['type']]),
            };
            if ($value !== null) {
                $cells[$key] = $value;
            } else if (!$error && !empty($column['required'])) {
                $error = new answer_error('required');
            }
            if ($error) {
                $errors[] = new answer_error($error->code, $error->limit, "$number.$key");
            }
        }
        return [$cells, $errors];
    }

    /**
     * Points on an image.
     *
     * @param mixed $answer Answer.
     * @param array $settings Validation settings.
     * @return array Answer and error, each can be null.
     */
    private static function points(mixed $answer, array $settings): array {
        if (!self::is_list($answer, self::MAX_ENTRIES)) {
            return self::invalid();
        }
        $points = [];
        foreach ($answer as $point) {
            $isvalid = is_array($point) && count($point) === 2;
            foreach (['x', 'y'] as $axis) {
                $number = $isvalid ? $point[$axis] ?? null : null;
                $isvalid = (is_int($number) || is_float($number)) && $number >= 0 && $number <= 100;
            }
            if (!$isvalid) {
                return self::invalid();
            }
            $points[] = ['x' => values::number($point['x']), 'y' => values::number($point['y'])];
        }
        return self::counted($points, $settings['minPoints'] ?? 0, $settings['maxPoints'] ?? 1);
    }

    /**
     * Files as token and name. Whether they exist is checked when the answers are submitted.
     *
     * @param mixed $answer Answer.
     * @param array $config Settings of the question.
     * @return array Answer and error, each can be null.
     */
    private static function files(mixed $answer, array $config): array {
        if (!self::is_list($answer, self::MAX_ENTRIES)) {
            return self::invalid();
        }
        foreach ($answer as $name) {
            if (!is_string($name) || $name === '' || \core_text::strlen($name) > 255) {
                return self::invalid();
            }
        }
        return self::counted($answer, 0, $config['maxFiles'] ?? 1);
    }
}
