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
 * Patterns that teachers set for short texts.
 *
 * Only the part of regular expressions that PHP and browsers read in the same way is allowed, without constructions that can
 * take very long. Patterns always apply to the whole text.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pattern {
    /** @var int Longest pattern. */
    private const MAX_LENGTH = 200;

    /** @var int Most quantifiers without a fixed number. */
    private const MAX_OPEN = 5;

    /** @var int Largest number of repetitions. */
    private const MAX_REPEAT = 1000;

    /** @var string One part of a pattern. */
    private const TOKEN = '~\G(?:
        (?<quantifier>[*+?]|\{(?<from>[0-9]{1,4})(?<to>,[0-9]{0,4})?\}) |
        (?<open>\((?:\?:)?(?![?*])) |
        (?<sign>[)|^$]) |
        \[\^?(?:[^\\\\\[\]^-](?:-[^\\\\\[\]^-])?|\\\\[dw^$.|?*+()\[\]{}/\\\\-])+-?\] |
        \\\\[dw^$.|?*+()\[\]{}/\\\\] | [^\\\\^$.|?*+()\[\]{}] | \.
    )~ux';

    /**
     * Convert a pattern for use in PHP.
     *
     * @param string $pattern Pattern.
     * @return string|null Null if it is not allowed.
     */
    public static function compile(string $pattern): ?string {
        if ($pattern === '' || \core_text::strlen($pattern) > self::MAX_LENGTH || !self::is_allowed($pattern)) {
            return null;
        }
        $inclass = false;
        $php = preg_replace_callback('~\\\\.|[\[\]\~]~us', static function (array $match) use (&$inclass): string {
            $inclass = match ($match[0]) {
                '[' => true,
                ']' => false,
                default => $inclass,
            };
            $set = ['\d' => '0-9', '\w' => 'A-Za-z0-9_'][$match[0]] ?? null;
            if ($set === null) {
                return $match[0] === '~' ? '\~' : $match[0];
            }
            return $inclass ? $set : "[$set]";
        }, $pattern);
        $php = '~^(?:' . $php . ')$~uD';
        return @preg_match($php, '') === false ? null : $php;
    }

    /**
     * Whether a whole text fits a pattern. A pattern that is not allowed fits everything.
     *
     * @param string $pattern Pattern.
     * @param string $text Text.
     * @return bool
     */
    public static function matches(string $pattern, string $text): bool {
        $php = self::compile($pattern);
        return $php === null || preg_match($php, $text) === 1;
    }

    /**
     * Convert an input mask: 9 stands for a digit, A for a letter, * for either, everything else for itself.
     *
     * @param string $mask Mask.
     * @return string Pattern.
     */
    public static function from_mask(string $mask): string {
        $sets = ['9' => '[0-9]', 'A' => '[A-Za-z]', '*' => '[A-Za-z0-9]'];
        return (string) preg_replace_callback(
            '~.~us',
            static fn(array $match): string => $sets[$match[0]] ?? preg_replace('~[\^$.|?+()\[\]{}/\\\\]~', '\\\\$0', $match[0]),
            $mask
        );
    }

    /**
     * Check the parts of a pattern.
     *
     * The pattern becomes a text with one letter for each part, which is then simplified from the inside: "a" is something
     * that can be repeated, "f" has a fixed number of repetitions, "v" varies in length, "g" is a group that varies.
     *
     * @param string $pattern Pattern.
     * @return bool
     */
    private static function is_allowed(string $pattern): bool {
        preg_match_all(self::TOKEN, $pattern, $tokens, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        if (implode('', array_column($tokens, 0)) !== $pattern) {
            return false;
        }
        $parts = implode('', array_map(self::part(...), $tokens));
        if (substr_count($parts, '+') + substr_count($parts, '?') > self::MAX_OPEN) {
            return false;
        }
        do {
            $before = $parts;
            $parts = preg_replace(
                ['/a[+?]|g\?|g(?![+?=])/', '/a=/', '/\([af^]*\)/', '/\([afv|^]*\)/'],
                ['v', 'f', 'a', 'g'],
                $parts
            );
        } while ($parts !== $before);
        return (bool) preg_match('/^[afv|^]*$/D', $parts);
    }

    /**
     * Letter for a part of a pattern.
     *
     * @param array $token Part of a pattern.
     * @return string "+" and "?" for a varying and "=" for a fixed number of repetitions, "!" if the number is not allowed.
     */
    private static function part(array $token): string {
        if ($token['quantifier'] === null) {
            return $token['open'] ? '(' : strtr($token['sign'] ?? 'a', '$', '^');
        }
        if ($token['from'] === null) {
            return $token[0] === '?' ? '?' : '+';
        }
        $from = (int) $token['from'];
        $to = match ($token['to']) {
            null => $from,
            ',' => self::MAX_REPEAT,
            default => (int) substr($token['to'], 1),
        };
        return match (true) {
            $from > $to || $to > self::MAX_REPEAT => '!',
            $from === $to => '=',
            default => '+',
        };
    }
}
