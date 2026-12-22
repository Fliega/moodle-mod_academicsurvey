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

/**
 * The questions of a survey, read from a version that passed the {@see validator}.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class definition {
    /** @var array[] Questions by key, in the order of the survey. */
    public readonly array $questions;

    /** @var array Formulas of calculated fields by key. */
    public readonly array $formulas;

    /**
     * Constructor.
     *
     * @param array $data Decoded JSON.
     */
    public function __construct(
        /** @var array Decoded JSON. */
        public readonly array $data,
    ) {
        $questions = [];
        foreach ($this->pages() as $page) {
            $questions += array_column($page['questions'], null, 'key');
        }
        $this->questions = $questions;
        $this->formulas = array_column($data['calculatedFields'] ?? [], 'formula', 'key');
    }

    /**
     * Read the JSON of a version.
     *
     * @param string $json JSON.
     * @return self
     * @throws \JsonException If it is no JSON.
     */
    public static function from_json(string $json): self {
        return new self(json_decode($json, true, 512, JSON_THROW_ON_ERROR));
    }

    /**
     * Pages in order.
     *
     * @return array[]
     */
    public function pages(): array {
        return $this->data['pages'] ?? [];
    }

    /**
     * Hidden variables.
     *
     * @return array[]
     */
    public function hidden(): array {
        return $this->data['hiddenVariables'] ?? [];
    }
}
