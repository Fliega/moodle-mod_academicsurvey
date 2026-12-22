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

use mod_academicsurvey\local\schema\definition;
use mod_academicsurvey\local\schema\question_type;

/**
 * What a survey looks like with certain answers.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class evaluation {
    /**
     * Constructor.
     *
     * @param definition $definition Questions.
     * @param string[] $pages IDs of the pages with something to show.
     * @param string[] $questions Keys of the questions that are shown.
     * @param array $answers Answers to these questions by key. Texts of options have the key question:option.
     * @param array $calculated Values of the calculated fields by key, null where there is no result.
     * @param answer_error[] $errors Why the answers cannot be submitted, by key of the question.
     * @param string[] $hidden Hidden variables by key.
     */
    public function __construct(
        /** @var definition Questions. */
        private readonly definition $definition,
        /** @var string[] IDs of the pages with something to show. */
        public readonly array $pages,
        /** @var string[] Keys of the questions that are shown. */
        public readonly array $questions,
        /** @var array Answers to these questions by key. Texts of options have the key question:option. */
        public readonly array $answers,
        /** @var array Values of the calculated fields by key, null where there is no result. */
        public readonly array $calculated,
        /** @var answer_error[] Why the answers cannot be submitted, by key of the question. */
        public readonly array $errors,
        /** @var string[] Hidden variables by key. */
        private readonly array $hidden,
    ) {
    }

    /**
     * Fill in the placeholders of a text.
     *
     * @param string $text Text.
     * @param string[] $context Texts for the names in {@see \mod_academicsurvey\local\schema\context_field}.
     * @param bool $html Whether the text is HTML. Otherwise the result has to be escaped when it is shown.
     * @return string
     */
    public function fill(string $text, array $context = [], bool $html = false): string {
        return piping::fill($text, fn(string $name): string => $context[$name] ?? $this->describe($name), $html);
    }

    /**
     * Write a value for people.
     *
     * @param string $name Name of the value.
     * @return string Empty if there is none.
     */
    private function describe(string $name): string {
        [$key, $row] = explode('.', $name, 2) + [1 => null];
        $value = $this->answers[$name] ?? $this->calculated[$name] ?? $this->hidden[$name] ?? null;
        if ($row !== null) {
            $value = $this->answers[$key][$row] ?? null;
        }
        $labels = array_column($this->definition->questions[$key]['options'] ?? [], 'label', 'key');
        $isfile = ($this->definition->questions[$key]['type'] ?? '') === question_type::FILE_UPLOAD->value;
        $texts = [];
        foreach (is_array($value) && array_is_list($value) ? $value : [$value] as $item) {
            $texts[] = match (true) {
                is_string($item) => $labels[$item] ?? ($isfile ? preg_replace('~^[0-9a-f]{32}/~', '', $item) : $item),
                is_int($item), is_float($item) => values::format($item),
                default => '',
            };
        }
        return implode(', ', array_filter($texts, static fn(string $text): bool => $text !== ''));
    }
}
