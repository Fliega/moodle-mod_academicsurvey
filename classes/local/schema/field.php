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

use mod_academicsurvey\local\logic\expression;
use mod_academicsurvey\local\logic\values;

/**
 * What a field in the questions of a survey may contain.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class field {
    /** @var string Pattern of all keys. They start with a letter, so PHP never turns them into numbers. */
    public const KEY = '/^[a-z][a-z0-9_]{0,63}$/D';

    /**
     * Constructor.
     *
     * @param \Closure $test Gets a value and its path, returns problems.
     * @param bool $required Whether the field has to exist.
     */
    private function __construct(
        /** @var \Closure Gets a value and its path, returns problems. */
        private readonly \Closure $test,
        /** @var bool Whether the field has to exist. */
        private readonly bool $required = false,
    ) {
    }

    /**
     * The same field, but it has to exist.
     *
     * @return self
     */
    public function required(): self {
        return new self($this->test, true);
    }

    /**
     * Find problems in a value.
     *
     * @param mixed $value Value.
     * @param string $path Where it is.
     * @return problem[]
     */
    public function check(mixed $value, string $path): array {
        return ($this->test)($value, $path);
    }

    /**
     * True or false.
     *
     * @return self
     */
    public static function flag(): self {
        return self::simple(is_bool(...));
    }

    /**
     * A whole number.
     *
     * @param int $min Smallest value.
     * @param int $max Largest value.
     * @return self
     */
    public static function whole(int $min, int $max): self {
        return self::simple(static fn(mixed $value): bool => is_int($value) && $value >= $min && $value <= $max);
    }

    /**
     * A number.
     *
     * @return self
     */
    public static function number(): self {
        return self::simple(
            static fn(mixed $value): bool => (is_int($value) || is_float($value)) && values::number($value) !== null
        );
    }

    /**
     * A text.
     *
     * @param int $max Most characters.
     * @return self
     */
    public static function text(int $max): self {
        return self::simple(static fn(mixed $value): bool => is_string($value) && \core_text::strlen($value) <= $max);
    }

    /**
     * A key.
     *
     * @return self
     */
    public static function key(): self {
        return self::simple(static fn(mixed $value): bool => is_string($value) && preg_match(self::KEY, $value));
    }

    /**
     * One of several values.
     *
     * @param array $values Values.
     * @return self
     */
    public static function choice(array $values): self {
        return self::simple(static fn(mixed $value): bool => in_array($value, $values, true));
    }

    /**
     * A rule in the JSON Logic format.
     *
     * @return self
     */
    public static function rule(): self {
        return self::simple(static fn(mixed $value): bool => expression::is_valid($value));
    }

    /**
     * A list.
     *
     * @param self $item What the items contain.
     * @param int $max Most items.
     * @return self
     */
    public static function items(self $item, int $max): self {
        return new self(static function (mixed $value, string $path) use ($item, $max): array {
            if (!is_array($value) || !array_is_list($value) || count($value) > $max) {
                return [new problem($path, 'invalid', true)];
            }
            $problems = [];
            foreach ($value as $i => $entry) {
                $problems[] = $item->check($entry, "$path.$i");
            }
            return array_merge(...$problems);
        });
    }

    /**
     * An object.
     *
     * @param self[] $fields Fields by name.
     * @return self
     */
    public static function object(array $fields): self {
        return new self(static function (mixed $value, string $path) use ($fields): array {
            if (!is_array($value) || ($value && array_is_list($value))) {
                return [new problem($path, 'invalid', true)];
            }
            $prefix = $path === '' ? '' : "$path.";
            $problems = [];
            foreach (array_diff_key($value, $fields) as $name => $unused) {
                $problems[] = [new problem($prefix . $name, 'unknown', true)];
            }
            foreach ($fields as $name => $field) {
                if (isset($value[$name])) {
                    $problems[] = $field->check($value[$name], $prefix . $name);
                } else if ($field->required) {
                    $problems[] = [new problem($prefix . $name, 'missing', true)];
                }
            }
            return array_merge(...$problems);
        });
    }

    /**
     * An object whose fields depend on its type.
     *
     * @param self[] $objects Objects by type.
     * @return self
     */
    public static function typed(array $objects): self {
        return new self(static function (mixed $value, string $path) use ($objects): array {
            $type = is_array($value) ? $value['type'] ?? null : null;
            $object = is_string($type) ? $objects[$type] ?? null : null;
            return $object ? $object->check($value, $path) : [new problem("$path.type", 'invalid', true)];
        });
    }

    /**
     * A value with a single test.
     *
     * @param \Closure $test Gets a value and returns whether it is allowed.
     * @return self
     */
    private static function simple(\Closure $test): self {
        return new self(
            static fn(mixed $value, string $path): array => $test($value) ? [] : [new problem($path, 'invalid', true)]
        );
    }
}
