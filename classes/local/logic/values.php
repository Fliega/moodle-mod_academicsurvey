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
 * How logic rules read values: as numbers, as true or false, and when two of them are equal.
 *
 * The browser has the same rules in frontend/src/engine/values.ts. The cases in tests/fixtures/engine check both.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class values {
    /** @var float Larger numbers are not exact in both languages, so they count as no number. */
    private const LIMIT = 1.0e15;

    /** @var string White space around and between words. */
    private const SPACE = '[ \t\r\n\x{00A0}\x{3000}]';

    /**
     * Bring a number into its only form: whole numbers are integers.
     *
     * @param float $number Number.
     * @return int|float|null Null for numbers that are too large.
     */
    public static function tidy(float $number): int|float|null {
        if (!is_finite($number) || abs($number) > self::LIMIT) {
            return null;
        }
        return floor($number) === $number ? (int) $number : $number;
    }

    /**
     * Read a value as a number.
     *
     * @param mixed $value Value.
     * @return int|float|null Null if it is not a number.
     */
    public static function number(mixed $value): int|float|null {
        if (is_bool($value)) {
            return (int) $value;
        }
        if (is_string($value)) {
            $value = self::trim($value);
            return preg_match('/^-?[0-9]{1,20}(?:\.[0-9]{1,20})?$/D', $value) ? self::tidy((float) $value) : null;
        }
        return is_int($value) || is_float($value) ? self::tidy((float) $value) : null;
    }

    /**
     * Whether a value counts as true. Nothing, false, 0, an empty text and an empty list do not.
     *
     * @param mixed $value Value.
     * @return bool
     */
    public static function truthy(mixed $value): bool {
        return is_string($value) ? $value !== '' : (bool) $value;
    }

    /**
     * Whether two values are equal. Texts are compared as they are, a text and a number as numbers, lists never.
     *
     * @param mixed $first Value.
     * @param mixed $second Value.
     * @return bool
     */
    public static function equal(mixed $first, mixed $second): bool {
        if ($first === null || $second === null) {
            return $first === $second;
        }
        if (is_string($first) && is_string($second)) {
            return $first === $second;
        }
        $number = self::number($first);
        return $number !== null && $number === self::number($second);
    }

    /**
     * Compare two numbers or two dates.
     *
     * @param mixed $first Value.
     * @param mixed $second Value.
     * @return int|null Below, equal to or above 0. Null if they cannot be compared, for example without an answer.
     */
    public static function compare(mixed $first, mixed $second): ?int {
        $numbers = [self::number($first), self::number($second)];
        if ($numbers[0] !== null && $numbers[1] !== null) {
            return $numbers[0] <=> $numbers[1];
        }
        return self::is_date($first) && self::is_date($second) ? strcmp($first, $second) : null;
    }

    /**
     * Whether a value is a date like 2026-02-28.
     *
     * @param mixed $value Value.
     * @return bool
     */
    public static function is_date(mixed $value): bool {
        return is_string($value)
            && preg_match('/^([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})$/D', $value, $parts)
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    /**
     * Write a number for people, with up to four decimals.
     *
     * @param int|float $number Number.
     * @return string
     */
    public static function format(int|float $number): string {
        $rounded = self::tidy(floor($number * 10000 + 0.5) / 10000) ?? self::tidy((float) $number);
        return is_float($rounded) ? rtrim(sprintf('%.4F', $rounded), '0') : (string) $rounded;
    }

    /**
     * Remove white space from both ends.
     *
     * @param string $text Text.
     * @return string
     */
    public static function trim(string $text): string {
        return (string) preg_replace('/^' . self::SPACE . '+|' . self::SPACE . '+$/uD', '', $text);
    }

    /**
     * Number of words in a text.
     *
     * @param string $text Text.
     * @return int
     */
    public static function words(string $text): int {
        return count(preg_split('/' . self::SPACE . '+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }
}
