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

use mod_academicsurvey\local\anonymity;
use mod_academicsurvey\local\logic\expression;
use mod_academicsurvey\local\logic\piping;
use mod_academicsurvey\local\quota_action;

/**
 * Checks what rules and placeholders refer to.
 *
 * Whether a question is shown may only depend on questions before it. So a survey can be worked out in one pass, and two
 * questions can never depend on each other.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class references {
    /** @var int[] Names of values, with the number of the last question they depend on. -1 if they depend on none. */
    private array $positions = [];

    /** @var problem[] Problems so far. */
    private array $problems = [];

    /**
     * Constructor.
     *
     * @param definition $definition Questions with the right structure.
     * @param anonymity $mode Privacy mode of the survey.
     */
    public function __construct(
        /** @var definition Questions with the right structure. */
        private readonly definition $definition,
        /** @var anonymity Privacy mode of the survey. */
        private readonly anonymity $mode,
    ) {
    }

    /**
     * Find problems.
     *
     * @return problem[]
     */
    public function check(): array {
        $this->problems = [];
        $this->positions = [];
        foreach ($this->definition->hidden() as $i => $variable) {
            $this->positions[$variable['key']] = -1;
            $this->check_variable($variable, "hiddenVariables.$i");
        }
        foreach (array_values($this->definition->questions) as $i => $question) {
            $this->add_question($question, $i);
        }
        foreach ($this->definition->data['calculatedFields'] ?? [] as $i => $field) {
            $names = expression::names($field['formula']);
            $this->check_names($names, "calculatedFields.$i.formula", PHP_INT_MAX);
            // Added after the check, so a formula can only use the fields above it.
            $this->positions[$field['key']] = max([-1, ...array_map(fn(string $name) => $this->positions[$name] ?? -1, $names)]);
        }
        $this->check_pages();
        foreach ($this->definition->data['actions'] ?? [] as $i => $action) {
            $this->check_rule($action['triggerIf'] ?? null, "actions.$i.triggerIf", PHP_INT_MAX);
            foreach (['subject', 'body'] as $name) {
                $this->check_message($action[$name] ?? '', "actions.$i.$name");
            }
        }
        $this->check_quotas();
        return $this->problems;
    }

    /**
     * Check the text of a message. Without names, it is about several people and cannot contain anything about one of them.
     *
     * @param string $text Text.
     * @param string $path Where it is.
     */
    private function check_message(string $text, string $path): void {
        if ($this->mode === anonymity::IDENTIFIED) {
            $this->check_text($text, $path, PHP_INT_MAX);
            return;
        }
        foreach (piping::names($text) as $name) {
            if (!context_field::tryFrom($name)?->is_about_course()) {
                $this->problems[] = new problem($path, 'anonymity');
                return;
            }
        }
    }

    /**
     * Check the limits.
     */
    private function check_quotas(): void {
        $starts = [];
        $position = 0;
        foreach ($this->definition->pages() as $page) {
            $starts[$page['id']] = $position;
            $position += count($page['questions']);
        }
        foreach ($this->definition->data['quotas'] ?? [] as $i => $quota) {
            $before = PHP_INT_MAX;
            if ($quota['action'] === quota_action::HIDE->value) {
                $before = $starts[$quota['page'] ?? ''] ?? null;
                if ($before === null) {
                    $this->problems[] = new problem("quotas.$i.page", 'reference');
                }
            }
            $this->check_rule($quota['rule'] ?? null, "quotas.$i.rule", $before ?? PHP_INT_MAX);
            // Whoever sees that a limit for very few people is reached knows what these people have answered.
            if (isset($quota['rule']) && $quota['target'] < $this->mode->smallest_group()) {
                $this->problems[] = new problem("quotas.$i.target", 'range');
            }
        }
    }

    /**
     * Note the names that a question provides.
     *
     * @param array $question Question.
     * @param int $position Number of the question.
     */
    private function add_question(array $question, int $position): void {
        $key = $question['key'];
        if ($question['type'] === question_type::SECTION_INFO->value) {
            return;
        }
        $this->positions[$key] = $position;
        foreach ($question['rows'] ?? [] as $row) {
            $this->positions["$key.{$row['key']}"] = $position;
        }
        foreach ($question['options'] ?? [] as $option) {
            if (!empty($option['hasTextInput'])) {
                $this->positions["$key:{$option['key']}"] = $position;
            }
        }
    }

    /**
     * Check all pages and questions.
     */
    private function check_pages(): void {
        $position = 0;
        foreach ($this->definition->pages() as $p => $page) {
            $this->check_rule($page['visibleIf'] ?? null, "pages.$p.visibleIf", $position);
            $this->check_text($page['title'] ?? '', "pages.$p.title", $position);
            foreach ($page['questions'] as $q => $question) {
                $path = "pages.$p.questions.$q";
                $this->check_rule($question['logic']['visibleIf'] ?? null, "$path.logic.visibleIf", $position);
                foreach (['label', 'helpText', 'content'] as $name) {
                    $this->check_text($question[$name] ?? '', "$path.$name", $position);
                }
                foreach (['options', 'rows', 'columns'] as $list) {
                    foreach ($question[$list] ?? [] as $i => $entry) {
                        $this->check_text($entry['label'], "$path.$list.$i.label", $position);
                    }
                }
                $position++;
            }
        }
    }

    /**
     * Check where a hidden variable comes from.
     *
     * @param array $variable Hidden variable.
     * @param string $path Where it is.
     */
    private function check_variable(array $variable, string $path): void {
        if ($variable['source'] === 'moodle_context') {
            $field = context_field::tryFrom($variable['field'] ?? '');
            $code = match (true) {
                $field === null => 'blank',
                $field->is_allowed($this->mode) => null,
                default => 'anonymity',
            };
            $name = 'field';
        } else {
            // A link with a different value for each person would tell who answered.
            $code = $this->mode === anonymity::STRICT ? 'anonymity' : null;
            $code ??= isset($variable['param']) ? null : 'blank';
            $name = 'param';
        }
        if ($code) {
            $this->problems[] = new problem("$path.$name", $code);
        }
    }

    /**
     * Check a rule.
     *
     * @param mixed $rule Rule.
     * @param string $path Where it is.
     * @param int $before Number of the first question it cannot use.
     */
    private function check_rule(mixed $rule, string $path, int $before): void {
        $this->check_names(expression::names($rule), $path, $before);
    }

    /**
     * Check the placeholders in a text.
     *
     * @param string $text Text.
     * @param string $path Where it is.
     * @param int $before Number of the first question it cannot use.
     */
    private function check_text(string $text, string $path, int $before): void {
        $names = [];
        foreach (piping::names($text) as $name) {
            $field = context_field::tryFrom($name);
            if ($field === null) {
                $names[] = $name;
            } else if (!$field->is_allowed($this->mode)) {
                $this->problems[] = new problem($path, 'anonymity');
            }
        }
        $this->check_names($names, $path, $before);
    }

    /**
     * Check names of values.
     *
     * @param string[] $names Names.
     * @param string $path Where they are used.
     * @param int $before Number of the first question that cannot be used.
     */
    private function check_names(array $names, string $path, int $before): void {
        foreach ($names as $name) {
            $position = $this->positions[$name] ?? null;
            if ($position === null || $position >= $before) {
                $this->problems[] = new problem($path, $position === null ? 'reference' : 'order');
            }
        }
    }
}
