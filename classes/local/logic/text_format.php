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
 * Checks texts that people entered.
 *
 * The browser has the same rules in frontend/src/engine/text.ts. The cases in tests/fixtures/engine check both.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class text_format {
    /** @var string Pattern of an email address. */
    private const EMAIL = '/^[A-Za-z0-9.!#$%&\'*+\/=?^_\x60{|}~-]{1,64}@(?:[A-Za-z0-9-]{1,63}\.){1,8}[A-Za-z]{2,63}$/D';

    /** @var string Pattern of a number. */
    private const NUMBER = '/^-?[0-9]{1,12}(?:\.[0-9]{1,6})?$/D';

    /** @var int Longest text on one line. */
    public const MAX_LINE = 1000;

    /** @var int Longest text on several lines. */
    private const MAX_TEXT = 50000;

    /**
     * Read a text on one line.
     *
     * @param mixed $value Value.
     * @return string|null Text without white space at both ends. Null if it is something else.
     */
    public static function line(mixed $value): ?string {
        return is_string($value) && !preg_match('/[\x00-\x1F\x7F]/', $value) ? values::trim($value) : null;
    }

    /**
     * Read a text on several lines.
     *
     * @param mixed $value Value.
     * @return string|null Null if it is something else.
     */
    public static function lines(mixed $value): ?string {
        if (!is_string($value) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
            return null;
        }
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        return values::trim($value) === '' ? '' : $value;
    }

    /**
     * Check a text on one line.
     *
     * @param string $text Text, not empty.
     * @param array $settings Validation settings of the question.
     * @return answer_error|null
     */
    public static function check_line(string $text, array $settings): ?answer_error {
        $format = $settings['format'] ?? 'text';
        return self::check_length($text, $settings, self::MAX_LINE)
            ?? (self::has_format($text, $format) ? null : new answer_error($format))
            ?? ($format === 'text' ? null : self::check_limits($text, $settings))
            ?? self::check_pattern($text, $settings);
    }

    /**
     * Check a text on several lines.
     *
     * @param string $text Text, not empty.
     * @param array $settings Validation settings of the question.
     * @return answer_error|null
     */
    public static function check_lines(string $text, array $settings): ?answer_error {
        $words = values::words($text);
        return self::check_length($text, $settings, self::MAX_TEXT) ?? match (true) {
            $words < ($settings['minWords'] ?? 0) => new answer_error('fewwords', $settings['minWords']),
            $words > ($settings['maxWords'] ?? PHP_INT_MAX) => new answer_error('manywords', $settings['maxWords']),
            default => null,
        };
    }

    /**
     * Whether a text has a format.
     *
     * @param string $text Text.
     * @param string $format Format: text, email, number or date.
     * @return bool
     */
    public static function has_format(string $text, string $format): bool {
        return match ($format) {
            'email' => (bool) preg_match(self::EMAIL, $text),
            'number' => (bool) preg_match(self::NUMBER, $text),
            'date' => values::is_date($text),
            default => true,
        };
    }

    /**
     * Check the number of characters.
     *
     * @param string $text Text.
     * @param array $settings Validation settings of the question.
     * @param int $max Most characters without a setting.
     * @return answer_error|null
     */
    private static function check_length(string $text, array $settings, int $max): ?answer_error {
        $length = \core_text::strlen($text);
        $max = $settings['maxLength'] ?? $max;
        return match (true) {
            $length > $max => new answer_error('toolong', $max),
            $length < ($settings['minLength'] ?? 0) => new answer_error('tooshort', $settings['minLength']),
            default => null,
        };
    }

    /**
     * Check the smallest and largest number or date.
     *
     * @param string $text Number or date.
     * @param array $settings Validation settings of the question.
     * @return answer_error|null
     */
    private static function check_limits(string $text, array $settings): ?answer_error {
        $min = $settings['min'] ?? null;
        $max = $settings['max'] ?? null;
        return match (true) {
            (values::compare($text, $min) ?? 0) < 0 => new answer_error('toosmall', $min),
            (values::compare($text, $max) ?? 0) > 0 => new answer_error('toolarge', $max),
            default => null,
        };
    }

    /**
     * Check input mask and pattern.
     *
     * @param string $text Text.
     * @param array $settings Validation settings of the question.
     * @return answer_error|null
     */
    private static function check_pattern(string $text, array $settings): ?answer_error {
        $mask = $settings['mask'] ?? '';
        if ($mask !== '' && !pattern::matches(pattern::from_mask($mask), $text)) {
            return new answer_error('mask', $mask);
        }
        return pattern::matches($settings['pattern'] ?? '', $text) ? null : new answer_error('pattern');
    }
}
