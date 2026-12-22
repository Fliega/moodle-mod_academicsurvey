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
 * Values of a submitted response, for rules that are not part of the questions: limits and actions.
 *
 * A stored response has the answers, hidden variables and calculated fields side by side, so nothing is worked out again.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class answer_values {
    /**
     * Constructor.
     *
     * @param array $values Values by key, as they are stored.
     */
    public function __construct(
        /** @var array Values by key, as they are stored. */
        private readonly array $values,
    ) {
    }

    /**
     * Read a stored response.
     *
     * @param string $json JSON.
     * @return self
     */
    public static function from_json(string $json): self {
        return new self((array) json_decode($json, true));
    }

    /**
     * Whether a rule applies to the response.
     *
     * @param mixed $rule Rule, or null for all responses.
     * @return bool
     */
    public function fulfil(mixed $rule): bool {
        return $rule === null || values::truthy(expression::evaluate($rule, $this->get(...)));
    }

    /**
     * Get a value.
     *
     * @param string $name Name of an answer, the text of an option, or a row of a matrix.
     * @return mixed Null if there is none.
     */
    private function get(string $name): mixed {
        [$key, $row] = explode('.', $name, 2) + [1 => null];
        $value = $this->values[$key] ?? null;
        if ($row === null) {
            return $value;
        }
        return is_array($value) ? $value[$row] ?? null : null;
    }
}
