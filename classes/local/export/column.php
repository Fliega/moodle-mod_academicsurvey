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

namespace mod_academicsurvey\local\export;

/**
 * Something that every response has a value for.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class column {
    /** Value of a cell that would lead to few people. No answer looks like this. */
    public const WITHHELD = "\0withheld";

    /** How such a cell is written among numbers. */
    public const WITHHELD_CODE = 'hidden';

    /**
     * Constructor.
     *
     * @param string $name Name of the variable. Those that no question has are in upper case.
     * @param string $label Text of the question, or what else it is.
     * @param array $values Values by ID of the response. Missing without an answer.
     * @param array $labels Texts of the values, if they are keys.
     * @param array $codes Numbers of the values, if they are keys.
     * @param string $note Remark for the list of questions.
     */
    public function __construct(
        /** @var string Name of the variable. Those that no question has are in upper case. */
        public readonly string $name,
        /** @var string Text of the question, or what else it is. */
        public readonly string $label,
        /** @var array Values by ID of the response. Missing without an answer. */
        public readonly array $values,
        /** @var array Texts of the values, if they are keys. */
        public readonly array $labels = [],
        /** @var array Numbers of the values, if they are keys. */
        private readonly array $codes = [],
        /** @var string Remark for the list of questions. */
        public readonly string $note = '',
    ) {
    }

    /**
     * Column that says whether something applies.
     *
     * @param string $name Name of the variable.
     * @param string $label What it is about.
     * @param array $values 1 or 0 by ID of the response.
     * @param string $note Remark for the list of questions.
     * @return self
     */
    public static function yes_or_no(string $name, string $label, array $values, string $note = ''): self {
        return new self($name, $label, $values, [1 => get_string('yes'), 0 => get_string('no')], [], $note);
    }

    /**
     * Whether text and number of the values differ.
     *
     * @return bool
     */
    public function has_codes(): bool {
        return $this->labels !== [];
    }

    /**
     * Whether some cells are withheld.
     *
     * @return bool
     */
    public function has_withheld(): bool {
        return in_array(self::WITHHELD, $this->values, true);
    }

    /**
     * Number of a value.
     *
     * @param string|int|float|null $value Value.
     * @return string|int|float|null
     */
    public function code(string|int|float|null $value): string|int|float|null {
        return match (true) {
            $value === self::WITHHELD => self::WITHHELD_CODE,
            $value === null || !$this->has_codes() => $value,
            default => $this->codes[$value] ?? $value,
        };
    }

    /**
     * Text of a value.
     *
     * @param string|int|float|null $value Value.
     * @return string|int|float|null
     */
    public function text(string|int|float|null $value): string|int|float|null {
        return match (true) {
            $value === self::WITHHELD => get_string('report:hidden', 'mod_academicsurvey'),
            $value === null || !$this->has_codes() => $value,
            default => $this->labels[$value] ?? $value,
        };
    }

    /**
     * Names of the columns in the file.
     *
     * @param values $mode How options are written.
     * @return string[]
     */
    public function header(values $mode): array {
        return match ($mode) {
            values::LABELS => [$this->label],
            values::CODES => [$this->name],
            values::BOTH => ["$this->label [$this->name]", ...($this->has_codes() ? [$this->name] : [])],
        };
    }

    /**
     * Cells of a response.
     *
     * @param int $id ID of the response.
     * @param values $mode How options are written.
     * @return array
     */
    public function cells(int $id, values $mode): array {
        $value = $this->values[$id] ?? null;
        return match ($mode) {
            values::LABELS => [$this->text($value)],
            values::CODES => [$this->code($value)],
            values::BOTH => [$this->text($value), ...($this->has_codes() ? [$this->code($value)] : [])],
        };
    }
}
