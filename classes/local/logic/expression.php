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
 * Rules in the JSON Logic format, for conditions and calculated fields.
 *
 * Only the operators below exist, and they are stricter than the original: comparing something that was not answered is
 * never true, and a calculation without all its numbers has no result. The browser has the same rules in
 * frontend/src/engine/expression.ts. The cases in tests/fixtures/engine check both.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class expression {
    /** @var int[][] Operators with the smallest and the largest number of arguments. */
    private const OPERATORS = [
        'var' => [1, 2],
        'and' => [1, 50],
        'or' => [1, 50],
        'if' => [2, 51],
        '!' => [1, 1],
        '!!' => [1, 1],
        '==' => [2, 2],
        '!=' => [2, 2],
        '<' => [2, 3],
        '<=' => [2, 3],
        '>' => [2, 2],
        '>=' => [2, 2],
        'in' => [2, 2],
        '+' => [1, 50],
        '*' => [1, 50],
        'min' => [1, 50],
        'max' => [1, 50],
        '-' => [1, 2],
        '/' => [2, 2],
        '%' => [2, 2],
    ];

    /** @var int How deep rules can be nested. */
    private const MAX_DEPTH = 20;

    /** @var int Longest text in a rule. */
    private const MAX_TEXT = 1000;

    /** @var int Most values in a fixed list. */
    private const MAX_LIST = 200;

    /** @var string Name of a value: a question, the text of an option (question:option) or a matrix row (question.row). */
    public const NAME = '[a-z][a-z0-9_]{0,63}(?:[:.][a-z][a-z0-9_]{0,63})?';

    /**
     * Work out a rule.
     *
     * @param mixed $rule Rule that passed {@see self::is_valid()}. Anything unknown in it has no value.
     * @param \Closure $lookup Gets the name of a value and returns it, or null.
     * @return mixed
     */
    public static function evaluate(mixed $rule, \Closure $lookup): mixed {
        if (!is_array($rule)) {
            return is_int($rule) || is_float($rule) ? values::tidy((float) $rule) : $rule;
        }
        if (array_is_list($rule)) {
            return $rule;
        }
        $operator = (string) array_key_first($rule);
        $arguments = self::arguments($rule);
        $inner = static fn(mixed $argument): mixed => self::evaluate($argument, $lookup);
        return match ($operator) {
            'var' => $lookup((string) $arguments[0]) ?? $arguments[1] ?? null,
            'and' => self::all($arguments, $inner, true),
            'or' => !self::all($arguments, $inner, false),
            'if' => self::choose($arguments, $inner),
            default => self::apply($operator, array_map($inner, $arguments)),
        };
    }

    /**
     * Whether a rule is well formed.
     *
     * @param mixed $rule Rule.
     * @param int $depth How deep it is nested.
     * @return bool
     */
    public static function is_valid(mixed $rule, int $depth = 0): bool {
        if (!is_array($rule)) {
            return self::is_literal($rule);
        }
        if (array_is_list($rule)) {
            return count($rule) <= self::MAX_LIST && self::every($rule, self::is_literal(...));
        }
        // Unknown operators have no number of arguments that fits.
        [$min, $max] = self::OPERATORS[array_key_first($rule)] ?? [1, 0];
        $arguments = self::arguments($rule);
        $fits = count($arguments) >= $min && count($arguments) <= $max;
        if (!$fits || count($rule) !== 1 || $depth >= self::MAX_DEPTH) {
            return false;
        }
        if (array_key_exists('var', $rule)) {
            return self::is_name($arguments[0]) && self::is_literal($arguments[1] ?? null);
        }
        return self::every($arguments, static fn(mixed $argument): bool => self::is_valid($argument, $depth + 1));
    }

    /**
     * Names of the values that a rule uses.
     *
     * @param mixed $rule Valid rule.
     * @return string[]
     */
    public static function names(mixed $rule): array {
        if (!is_array($rule) || array_is_list($rule)) {
            return [];
        }
        $arguments = self::arguments($rule);
        if (array_key_exists('var', $rule)) {
            return [$arguments[0]];
        }
        return array_values(array_unique(array_merge(...array_map(self::names(...), $arguments))));
    }

    /**
     * Arguments of a rule. A single one may come without a list.
     *
     * @param array $rule Rule with one operator.
     * @return array
     */
    private static function arguments(array $rule): array {
        $arguments = reset($rule);
        return is_array($arguments) && array_is_list($arguments) ? $arguments : [$arguments];
    }

    /**
     * Whether something is a fixed value.
     *
     * @param mixed $value Value.
     * @return bool
     */
    private static function is_literal(mixed $value): bool {
        return match (true) {
            is_string($value) => \core_text::strlen($value) <= self::MAX_TEXT,
            is_int($value), is_float($value) => values::number($value) !== null,
            default => $value === null || is_bool($value),
        };
    }

    /**
     * Whether something is the name of a value.
     *
     * @param mixed $name Name.
     * @return bool
     */
    private static function is_name(mixed $name): bool {
        return is_string($name) && preg_match('/^' . self::NAME . '$/D', $name);
    }

    /**
     * Whether a test passes for all items.
     *
     * @param array $items Items.
     * @param \Closure $test Gets an item and returns whether it passes.
     * @return bool
     */
    private static function every(array $items, \Closure $test): bool {
        foreach ($items as $item) {
            if (!$test($item)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Whether all arguments count as the wanted truth value. Stops at the first that does not.
     *
     * @param array $arguments Arguments.
     * @param \Closure $inner Works out an argument.
     * @param bool $wanted Truth value.
     * @return bool
     */
    private static function all(array $arguments, \Closure $inner, bool $wanted): bool {
        return self::every($arguments, static fn(mixed $argument): bool => values::truthy($inner($argument)) === $wanted);
    }

    /**
     * Pick a value: condition, value, further pairs of them, and a value for all other cases.
     *
     * @param array $arguments Arguments.
     * @param \Closure $inner Works out an argument.
     * @return mixed
     */
    private static function choose(array $arguments, \Closure $inner): mixed {
        foreach (array_chunk($arguments, 2) as $pair) {
            if (count($pair) === 1) {
                return $inner($pair[0]);
            }
            if (values::truthy($inner($pair[0]))) {
                return $inner($pair[1]);
            }
        }
        return null;
    }

    /**
     * Apply an operator to values.
     *
     * @param string $operator Operator.
     * @param array $values Values.
     * @return mixed
     */
    private static function apply(string $operator, array $values): mixed {
        return match ($operator) {
            '!' => !values::truthy($values[0]),
            '!!' => values::truthy($values[0]),
            '==' => values::equal($values[0], $values[1]),
            '!=' => !values::equal($values[0], $values[1]),
            '<', '<=', '>', '>=' => self::ordered($operator, $values),
            'in' => self::contains($values[1], $values[0]),
            default => self::calculate($operator, array_map(values::number(...), $values)),
        };
    }

    /**
     * Whether each value and the next are in order.
     *
     * @param string $operator Comparison.
     * @param array $values Two or three values.
     * @return bool
     */
    private static function ordered(string $operator, array $values): bool {
        foreach (array_slice($values, 1) as $i => $value) {
            $order = values::compare($values[$i], $value);
            $passes = $order !== null && match ($operator) {
                '<' => $order < 0,
                '<=' => $order <= 0,
                '>' => $order > 0,
                default => $order >= 0,
            };
            if (!$passes) {
                return false;
            }
        }
        return true;
    }

    /**
     * Whether a list contains a value, or a text another text.
     *
     * @param mixed $container List or text.
     * @param mixed $value Value.
     * @return bool
     */
    private static function contains(mixed $container, mixed $value): bool {
        if (is_array($container) && array_is_list($container)) {
            return !self::every($container, static fn(mixed $item): bool => !values::equal($item, $value));
        }
        return is_string($container) && is_string($value) && $value !== '' && str_contains($container, $value);
    }

    /**
     * Calculate with numbers.
     *
     * @param string $operator Operator.
     * @param array $numbers Numbers, null where there is none.
     * @return int|float|null Null if a number is missing or there is no result.
     */
    private static function calculate(string $operator, array $numbers): int|float|null {
        if (in_array(null, $numbers, true)) {
            return null;
        }
        $numbers = array_map(floatval(...), $numbers);
        $result = match ($operator) {
            '+' => array_sum($numbers),
            '*' => array_product($numbers),
            'min' => min($numbers),
            'max' => max($numbers),
            '-' => count($numbers) === 1 ? -$numbers[0] : $numbers[0] - $numbers[1],
            '/' => $numbers[1] ? $numbers[0] / $numbers[1] : null,
            '%' => $numbers[1] ? fmod($numbers[0], $numbers[1]) : null,
            default => null,
        };
        return $result === null ? null : values::tidy((float) $result);
    }
}
