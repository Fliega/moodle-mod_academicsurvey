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

namespace mod_academicsurvey\local;

use mod_academicsurvey\local\logic\answer_reader;
use mod_academicsurvey\local\logic\evaluation;
use mod_academicsurvey\local\logic\expression;
use mod_academicsurvey\local\logic\values;
use mod_academicsurvey\local\schema\definition;

/**
 * Works out what a survey shows, and which answers count.
 *
 * Questions are read in order. Answers to hidden questions are dropped at once, so they have no effect on anything later.
 * Everything is computed here again when a response is submitted; results from the browser are never used.
 *
 * The browser has the same rules in frontend/src/engine/evaluate.ts. The cases in tests/fixtures/engine check both.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class logic_evaluator {
    /** @var array Answers that count so far, by key. */
    private array $values = [];

    /** @var array Results of calculated fields so far, by key. */
    private array $calculated = [];

    /** @var \mod_academicsurvey\local\logic\answer_error[] Errors by key of the question. */
    private array $errors = [];

    /**
     * Constructor.
     *
     * @param definition $definition Questions.
     * @param array $answers Answers as the browser sent them, by key.
     * @param string[] $hidden Hidden variables by key.
     */
    private function __construct(
        /** @var definition Questions. */
        private readonly definition $definition,
        /** @var array Answers as the browser sent them, by key. */
        private readonly array $answers,
        /** @var string[] Hidden variables by key. */
        private readonly array $hidden,
    ) {
    }

    /**
     * Work out a survey.
     *
     * @param definition $definition Questions.
     * @param array $answers Answers as the browser sent them, by key. Unknown ones are ignored.
     * @param string[] $hidden Hidden variables by key.
     * @return evaluation
     */
    public static function evaluate(definition $definition, array $answers, array $hidden = []): evaluation {
        return (new self($definition, $answers, $hidden))->run();
    }

    /**
     * Go through all pages.
     *
     * @return evaluation
     */
    private function run(): evaluation {
        $pages = [];
        $shown = [];
        foreach ($this->definition->pages() as $page) {
            if (!$this->is_visible($page['visibleIf'] ?? null)) {
                continue;
            }
            $before = count($shown);
            foreach ($page['questions'] as $question) {
                if ($this->is_visible($question['logic']['visibleIf'] ?? null)) {
                    $shown[] = $question['key'];
                    $this->read($question);
                }
            }
            if (count($shown) > $before) {
                $pages[] = $page['id'];
            }
        }
        $this->calculated = [];
        $calculated = [];
        foreach (array_keys($this->definition->formulas) as $key) {
            $calculated[$key] = $this->lookup($key);
        }
        return new evaluation($this->definition, $pages, $shown, $this->values, $calculated, $this->errors, $this->hidden);
    }

    /**
     * Whether a condition holds.
     *
     * @param mixed $rule Rule, or null for no condition.
     * @return bool
     */
    private function is_visible(mixed $rule): bool {
        return $rule === null || values::truthy(expression::evaluate($rule, $this->lookup(...)));
    }

    /**
     * Read the answer to a question that is shown.
     *
     * @param array $question Question.
     */
    private function read(array $question): void {
        $key = $question['key'];
        [$value, $error] = answer_reader::read($question, $this->answers[$key] ?? null);
        $this->keep($key, $key, $value, $error);
        foreach ($question['options'] ?? [] as $option) {
            $ischosen = in_array($option['key'], (array) $value, true);
            if ($ischosen && !empty($option['hasTextInput'])) {
                $name = "$key:{$option['key']}";
                $this->keep($key, $name, ...answer_reader::read_option_text($this->answers[$name] ?? null));
            }
        }
    }

    /**
     * Keep an answer and the first error of a question.
     *
     * @param string $question Key of the question.
     * @param string $name Name of the answer.
     * @param mixed $value Answer, or null.
     * @param \mod_academicsurvey\local\logic\answer_error|null $error Error.
     */
    private function keep(string $question, string $name, mixed $value, ?logic\answer_error $error): void {
        if ($value !== null) {
            $this->values[$name] = $value;
        }
        if ($error) {
            $this->errors[$question] ??= $error;
        }
    }

    /**
     * Get a value for a rule.
     *
     * @param string $name Name.
     * @return mixed
     */
    private function lookup(string $name): mixed {
        if (array_key_exists($name, $this->definition->formulas)) {
            if (!array_key_exists($name, $this->calculated)) {
                // A draft may have a formula that uses itself. It finds nothing then.
                $this->calculated[$name] = null;
                $this->calculated[$name] = expression::evaluate($this->definition->formulas[$name], $this->lookup(...));
            }
            return $this->calculated[$name];
        }
        [$key, $row] = explode('.', $name, 2) + [1 => null];
        if ($row !== null) {
            $rows = $this->values[$key] ?? null;
            return is_array($rows) ? $rows[$row] ?? null : null;
        }
        return $this->values[$name] ?? $this->hidden[$name] ?? null;
    }
}
