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

use core_form\filetypes_util;
use mod_academicsurvey\local\logic\pattern;
use mod_academicsurvey\local\logic\values;
use mod_academicsurvey\local\quota_action;

/**
 * Checks whether questions are complete and make sense on their own.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class content {
    /** @var string[][] Settings that must not be larger than another. */
    private const RANGES = [
        ['minSelected', 'maxSelected'],
        ['minLength', 'maxLength'],
        ['minWords', 'maxWords'],
        ['minPoints', 'maxPoints'],
        ['minRows', 'maxRows'],
    ];

    /** @var problem[] Problems so far. */
    private array $problems = [];

    /**
     * Constructor.
     *
     * @param definition $definition Questions with the right structure.
     */
    public function __construct(
        /** @var definition Questions with the right structure. */
        private readonly definition $definition,
    ) {
    }

    /**
     * Find problems.
     *
     * @return problem[]
     */
    public function check(): array {
        $this->problems = [];
        $this->check_keys();
        $asked = 0;
        foreach ($this->definition->pages() as $p => $page) {
            foreach ($page['questions'] as $q => $question) {
                $type = question_type::from($question['type']);
                $asked += (int) ($type !== question_type::SECTION_INFO);
                $this->check_question($type, $question, "pages.$p.questions.$q");
            }
        }
        $this->require($asked > 0, 'pages', 'toofew');
        foreach ($this->definition->data['actions'] ?? [] as $a => $action) {
            $this->check_action($action, "actions.$a");
        }
        foreach ($this->definition->data['quotas'] ?? [] as $i => $quota) {
            $this->require(values::trim($quota['label']) !== '', "quotas.$i.label", 'blank');
            // Without a condition nobody would see any question. That is what closing the survey is for.
            $haseffect = $quota['action'] !== quota_action::SKIP->value || isset($quota['rule']);
            $this->require($haseffect, "quotas.$i.rule", 'blank');
        }
        return $this->problems;
    }

    /**
     * Note a problem unless a condition holds.
     *
     * @param bool $condition Condition.
     * @param string $path Where the problem is.
     * @param string $code What it is.
     * @param bool $blocksdraft Whether drafts cannot be saved either.
     */
    private function require(bool $condition, string $path, string $code, bool $blocksdraft = false): void {
        if (!$condition) {
            $this->problems[] = new problem($path, $code, $blocksdraft);
        }
    }

    /**
     * Keys are unique. Questions, hidden variables and calculated fields share theirs, because rules use them side by side.
     */
    private function check_keys(): void {
        $keys = [];
        foreach ($this->definition->pages() as $p => $page) {
            foreach ($page['questions'] as $q => $question) {
                $keys["pages.$p.questions.$q.key"] = $question['key'];
            }
        }
        foreach (['hiddenVariables', 'calculatedFields'] as $list) {
            foreach ($this->definition->data[$list] ?? [] as $i => $entry) {
                $keys["$list.$i.key"] = $entry['key'];
            }
        }
        $this->check_unique($keys);
        foreach ($keys as $path => $key) {
            // Texts use these names for the course and the person.
            $this->require(!in_array($key, ['course', 'user'], true), $path, 'reserved', true);
        }
        $this->check_list('pages', $this->definition->pages(), 'id');
        $this->check_list('actions', $this->definition->data['actions'] ?? [], 'id');
        $this->check_list('quotas', $this->definition->data['quotas'] ?? []);
    }

    /**
     * Values are unique.
     *
     * @param string[] $values Values by path.
     */
    private function check_unique(array $values): void {
        foreach (array_diff_key($values, array_unique($values)) as $path => $unused) {
            $this->require(false, $path, 'duplicate', true);
        }
    }

    /**
     * The entries of a list have unique keys.
     *
     * @param string $path Where the list is.
     * @param array[] $entries Entries.
     * @param string $name Name of the key.
     */
    private function check_list(string $path, array $entries, string $name = 'key'): void {
        $values = [];
        foreach ($entries as $i => $entry) {
            $values["$path.$i.$name"] = $entry[$name];
        }
        $this->check_unique($values);
    }

    /**
     * Check a question.
     *
     * @param question_type $type Type.
     * @param array $question Question.
     * @param string $path Where it is.
     */
    private function check_question(question_type $type, array $question, string $path): void {
        $text = $question['label'] . ($type === question_type::SECTION_INFO ? $question['content'] ?? '' : '');
        $this->require(values::trim($text) !== '', "$path.label", 'blank');
        if ($type->has_options()) {
            $this->check_options($question, $path);
        }
        $this->check_ranges($question, "$path.validation");
        match ($type) {
            question_type::LIKERT_MATRIX => $this->check_labels($question['rows'] ?? [], "$path.rows", 1),
            question_type::SLIDER => $this->check_slider($question['config'], "$path.config"),
            question_type::SHORT_TEXT => $this->check_format($question['validation'] ?? [], "$path.validation"),
            question_type::REPEATING_TABLE => $this->check_columns($question['columns'] ?? [], "$path.columns"),
            question_type::HOTSPOT => $this->check_image($question['config'] ?? [], "$path.config"),
            question_type::FILE_UPLOAD => $this->check_types($question['config']['types'] ?? [], "$path.config.types"),
            default => null,
        };
    }

    /**
     * Check a list of things with a key and a label.
     *
     * @param array[] $entries Entries.
     * @param string $path Where the list is.
     * @param int $min How many there have to be.
     */
    private function check_labels(array $entries, string $path, int $min): void {
        $this->require(count($entries) >= $min, $path, 'toofew');
        $this->check_list($path, $entries);
        foreach ($entries as $i => $entry) {
            $this->require(values::trim($entry['label']) !== '', "$path.$i.label", 'blank');
        }
    }

    /**
     * Check the options of a question.
     *
     * @param array $question Question.
     * @param string $path Where it is.
     */
    private function check_options(array $question, string $path): void {
        $options = $question['options'] ?? [];
        $this->check_labels($options, "$path.options", 2);
        $keys = array_column($options, 'key');
        foreach ($question['anchorLastOptions'] ?? [] as $i => $key) {
            $this->require(in_array($key, $keys, true), "$path.anchorLastOptions.$i", 'reference');
        }
        $fits = ($question['validation']['minSelected'] ?? 0) <= count($options);
        $this->require($fits, "$path.validation.minSelected", 'range');
    }

    /**
     * No minimum is larger than its maximum.
     *
     * @param array $question Question.
     * @param string $path Where its validation settings are.
     */
    private function check_ranges(array $question, string $path): void {
        $settings = $question['validation'] ?? [];
        foreach (self::RANGES as [$min, $max]) {
            $fits = ($settings[$min] ?? 0) <= ($settings[$max] ?? PHP_INT_MAX);
            $this->require($fits, "$path.$min", 'range');
        }
    }

    /**
     * Check the scale of a slider.
     *
     * @param array $config Settings.
     * @param string $path Where they are.
     */
    private function check_slider(array $config, string $path): void {
        $length = $config['max'] - $config['min'];
        $step = $config['step'] ?? 1;
        $this->require($length > 0, "$path.max", 'range');
        $this->require($step > 0 && ($length <= 0 || $step <= $length), "$path.step", 'range');
    }

    /**
     * Check what a short text has to look like.
     *
     * @param array $settings Settings.
     * @param string $path Where they are.
     */
    private function check_format(array $settings, string $path): void {
        $isvalid = match ($settings['format'] ?? 'text') {
            'number' => static fn(string $limit): bool => values::number($limit) !== null,
            'date' => values::is_date(...),
            default => static fn(): bool => false,
        };
        $limits = array_intersect_key($settings, ['min' => true, 'max' => true]);
        foreach ($limits as $name => $limit) {
            $this->require($isvalid($limit), "$path.$name", 'invalid');
        }
        if (count($limits) === 2) {
            $this->require((values::compare($limits['min'], $limits['max']) ?? 0) <= 0, "$path.min", 'range');
        }
        if (isset($settings['pattern'])) {
            $this->require(pattern::compile($settings['pattern']) !== null, "$path.pattern", 'pattern');
        }
    }

    /**
     * Check the columns of a table.
     *
     * @param array[] $columns Columns.
     * @param string $path Where they are.
     */
    private function check_columns(array $columns, string $path): void {
        $this->check_labels($columns, $path, 1);
        foreach ($columns as $i => $column) {
            if ($column['type'] === 'choice') {
                $this->check_labels($column['options'] ?? [], "$path.$i.options", 2);
            }
        }
    }

    /**
     * Check the image people mark points on. Its description is for everybody who cannot see it.
     *
     * @param array $config Settings.
     * @param string $path Where they are.
     */
    private function check_image(array $config, string $path): void {
        foreach (['image', 'imageAlt'] as $name) {
            $this->require(values::trim($config[$name] ?? '') !== '', "$path.$name", 'blank');
        }
    }

    /**
     * Check which files people can upload: extensions like .pdf, or groups of types that Moodle knows.
     *
     * @param string[] $types Types.
     * @param string $path Where they are.
     */
    private function check_types(array $types, string $path): void {
        foreach ($types as $i => $type) {
            $this->require((new filetypes_util())->normalize_file_types([$type]) === [$type], "$path.$i", 'invalid');
        }
    }

    /**
     * Check an action.
     *
     * @param array $action Action.
     * @param string $path Where it is.
     */
    private function check_action(array $action, string $path): void {
        if ($action['type'] === 'webhook') {
            $isurl = str_starts_with($action['url'], 'https://') && clean_param($action['url'], PARAM_URL) === $action['url'];
            $this->require($isurl, "$path.url", 'invalid');
            return;
        }
        foreach (['subject', 'body'] as $name) {
            $this->require(values::trim($action[$name]) !== '', "$path.$name", 'blank');
        }
    }
}
