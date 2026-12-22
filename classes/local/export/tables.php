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

use mod_academicsurvey\local\report\answers;
use mod_academicsurvey\local\report\catalog;
use mod_academicsurvey\local\report\comments;
use mod_academicsurvey\local\report\filter;
use mod_academicsurvey\local\survey;

/**
 * Builds the tables of an export.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class tables {
    /** @var catalog What the survey asks. */
    private readonly catalog $catalog;

    /** @var response_columns Columns of the questions. */
    private readonly response_columns $questions;

    /** @var column[] All columns. */
    private readonly array $columns;

    /** @var respondents Responses to use. */
    private readonly respondents $respondents;

    /**
     * Constructor.
     *
     * @param survey $survey The survey.
     * @param filter $filter Which responses to use.
     * @param values $mode How options are written.
     * @throws \moodle_exception If too few people have answered.
     */
    public function __construct(
        /** @var survey The survey. */
        private readonly survey $survey,
        /** @var filter Which responses to use. */
        private readonly filter $filter,
        /** @var values How options are written. */
        private readonly values $mode,
    ) {
        $this->respondents = new respondents($survey, $filter);
        if (!$this->respondents->is_ready()) {
            throw new \moodle_exception('error:fewresponses', 'mod_academicsurvey', '', $this->respondents->limit);
        }
        $this->catalog = new catalog($survey);
        $this->questions = new response_columns($this->catalog, new answers($survey), $this->respondents);
        $this->columns = [...$this->respondents->columns(), ...$this->questions->columns()];
    }

    /**
     * Build a table.
     *
     * @param content $content Which one.
     * @return table
     */
    public function get(content $content): table {
        [$header, $rows] = match ($content) {
            content::RESPONSES => $this->responses(),
            content::TEXTS => $this->texts(),
            content::QUESTIONS => $this->questions(),
        };
        return new table($content->title(), $header, $rows);
    }

    /**
     * A row for each response. Without names, the rows are sorted by their content, so the order says nothing about who has
     * answered first.
     *
     * @return array Names of the columns and rows.
     */
    private function responses(): array {
        $header = array_merge(...array_map(fn(column $column): array => $column->header($this->mode), $this->columns));
        $rows = [];
        foreach (array_keys($this->respondents->responses) as $id) {
            $rows[] = array_merge(...array_map(fn(column $column): array => $column->cells($id, $this->mode), $this->columns));
        }
        if (!$this->respondents->isnamed) {
            $keys = array_map(static fn(array $row): string => json_encode($row, JSON_THROW_ON_ERROR), $rows);
            array_multisort($keys, SORT_STRING, $rows);
        }
        return [$header, $rows];
    }

    /**
     * A row for each text, in an order that says nothing about the people.
     *
     * @return array Names of the columns and rows.
     */
    private function texts(): array {
        $comments = new comments($this->survey);
        $rows = [];
        foreach (array_merge(...array_values($this->catalog->by_question())) as $item) {
            if (!$item->kind->can_read()) {
                continue;
            }
            $title = response_columns::title_of($this->catalog, $item);
            foreach ($comments->all($item->id(), $this->filter) ?? [] as ['text' => $text, 'tags' => $tags]) {
                $rows[] = [response_columns::name($item), $title, $text, implode('; ', $tags)];
            }
        }
        return [self::strings(['export:variable', 'report:question', 'export:text', 'export:tags']), $rows];
    }

    /**
     * What the columns and their numbers mean.
     *
     * @return array Names of the columns and rows.
     */
    private function questions(): array {
        $rows = [];
        foreach ($this->columns as $column) {
            $start = [$column->name, $column->label];
            $note = $this->note($column);
            $values = array_keys($column->labels);
            if ($column->has_withheld()) {
                $values[] = column::WITHHELD;
            }
            foreach ($values as $value) {
                $rows[] = [...$start, $column->code($value), $column->text($value), $note];
            }
            if (!$values) {
                $rows[] = [...$start, null, null, $note];
            }
        }
        foreach ($this->questions->withheld() as $name => $label) {
            $rows[] = [$name, $label, null, null, get_string('export:withheld', 'mod_academicsurvey', $this->respondents->limit)];
        }
        $header = self::strings(['export:variable', 'report:question', 'export:code', 'report:answer', 'export:note']);
        return [$header, $rows];
    }

    /**
     * Remark about a column.
     *
     * @param column $column The column.
     * @return string|null
     */
    private function note(column $column): ?string {
        $question = explode('.', $column->name)[0];
        // Only names of questions are in lower case.
        $isremoved = $question === \core_text::strtolower($question) && $this->catalog->describe($question)['removed'];
        $notes = [
            $column->note,
            $column->has_withheld() ? get_string('export:rare', 'mod_academicsurvey', $this->respondents->limit) : '',
            $isremoved ? get_string('report:removed', 'mod_academicsurvey') : '',
        ];
        return implode(' ', array_filter($notes)) ?: null;
    }

    /**
     * Texts for the names of columns.
     *
     * @param string[] $names Names of the language strings.
     * @return string[]
     */
    private static function strings(array $names): array {
        return array_map(static fn(string $name): string => get_string($name, 'mod_academicsurvey'), $names);
    }
}
