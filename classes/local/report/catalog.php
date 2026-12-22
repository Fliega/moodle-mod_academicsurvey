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

namespace mod_academicsurvey\local\report;

use mod_academicsurvey\local\images;
use mod_academicsurvey\local\logic\piping;
use mod_academicsurvey\local\schema\context_field;
use mod_academicsurvey\local\schema\definition;
use mod_academicsurvey\local\schema\question_type;
use mod_academicsurvey\local\survey;

/**
 * Everything a survey has asked, in all published versions together.
 *
 * Keys keep their meaning from version to version, so answers can be put together by key. Texts come from the latest version.
 * What is no longer asked follows at the end.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class catalog {
    /** @var int Most values of a hidden variable that are shown. The others are put together. */
    private const MAX_VALUES = 30;

    /** @var array[] Questions by key, each with its parts from all versions. */
    private array $questions = [];

    /** @var int[][][] Number of a matrix row by key of the question, key of the row and ID of the version. */
    private array $rows = [];

    /** @var true[] Keys that the active version still has. */
    private array $current = [];

    /** @var string[] Keys of hidden variables and calculated fields. */
    private array $variables = [];

    /** @var true[] Keys of calculated fields. */
    private array $calculated = [];

    /** @var item[] Items by ID. */
    private array $items = [];

    /**
     * Constructor.
     *
     * @param survey $survey The survey.
     */
    public function __construct(
        /** @var survey The survey. */
        private readonly survey $survey,
    ) {
        global $DB;
        $select = 'academicsurveyid = ? AND status <> ?';
        $fields = 'id, schema_json';
        $params = [$survey->id(), 'draft'];
        $versions = $DB->get_records_select('academicsurvey_versions', $select, $params, 'version_num DESC', $fields);
        $active = (int) $survey->record->active_version_id;
        uksort($versions, static fn(int $a, int $b): int => ($b === $active) <=> ($a === $active));
        foreach ($versions as $id => $version) {
            $this->add_version((int) $id, definition::from_json($version->schema_json), $id === $active);
        }
        foreach ($this->questions as $question) {
            foreach ($this->items_of($question) as $item) {
                $this->items[$item->id()] = $item;
            }
        }
        foreach ($this->variables as $key) {
            $item = $this->variable($key);
            if ($item) {
                $this->items[$item->id()] = $item;
            }
        }
    }

    /**
     * Find an item.
     *
     * @param string $id ID.
     * @return item
     * @throws \invalid_parameter_exception If there is none.
     */
    public function item(string $id): item {
        return $this->items[$id] ?? throw new \invalid_parameter_exception('The survey does not ask this.');
    }

    /**
     * Items by key of the question they belong to.
     *
     * @return item[][]
     */
    public function by_question(): array {
        $result = [];
        foreach ($this->items as $item) {
            $result[$item->question][] = $item;
        }
        return $result;
    }

    /**
     * Whether something is worked out from the answers.
     *
     * @param string $key Key of a question, hidden variable or calculated field.
     * @return bool
     */
    public function is_calculated(string $key): bool {
        return isset($this->calculated[$key]);
    }

    /**
     * Name of the image of a question.
     *
     * @param string $key Key of a question.
     * @return string Empty if it has none.
     */
    public function image(string $key): string {
        return $this->questions[$key]['config']['image'] ?? '';
    }

    /**
     * Describe a question for the page.
     *
     * @param string $key Key of a question, hidden variable or calculated field.
     * @return array
     */
    public function describe(string $key): array {
        $question = $this->questions[$key] ?? null;
        $result = [
            'key' => $key,
            'label' => $question ? $this->text($question['label'] ?: $key) : $key,
            'type' => $question['type'] ?? '',
            'removed' => !isset($this->current[$key]),
        ];
        $image = $this->image($key);
        if ($image !== '') {
            $result['image'] = (new images($this->survey))->url($image);
            $result['imagealt'] = $question['config']['imageAlt'] ?? '';
        }
        return $result;
    }

    /**
     * Add what a version asks. The first version decides about texts and order.
     *
     * @param int $id ID of the version.
     * @param definition $definition Questions.
     * @param bool $isactive Whether people answer this version now.
     */
    private function add_version(int $id, definition $definition, bool $isactive): void {
        foreach ($definition->questions as $key => $question) {
            $key = (string) $key;
            $this->questions[$key] ??= $question;
            foreach (['options', 'rows', 'columns'] as $list) {
                if (isset($question[$list])) {
                    $this->questions[$key][$list] = self::merge($this->questions[$key][$list] ?? [], $question[$list]);
                }
            }
            foreach ($question['rows'] ?? [] as $i => $row) {
                $this->rows[$key][$row['key']][$id] = $i + 1;
            }
            $this->current += $isactive ? [$key => true] : [];
        }
        $this->calculated += array_fill_keys(array_keys($definition->formulas), true);
        foreach ([...array_column($definition->hidden(), 'key'), ...array_keys($definition->formulas)] as $key) {
            if (!isset($this->questions[$key]) && !in_array((string) $key, $this->variables, true)) {
                $this->variables[] = (string) $key;
            }
            $this->current += $isactive ? [$key => true] : [];
        }
    }

    /**
     * Add parts that a list does not have yet.
     *
     * @param array[] $known Options, rows or columns.
     * @param array[] $more The same from another version.
     * @return array[]
     */
    private static function merge(array $known, array $more): array {
        $result = array_column($known, null, 'key');
        foreach ($more as $part) {
            $key = $part['key'];
            $options = self::options_of($result[$key] ?? []) || self::options_of($part)
                ? ['options' => self::merge_options($result[$key]['options'] ?? [], $part['options'] ?? [])]
                : [];
            $result[$key] = $options + ($result[$key] ?? $part);
        }
        return array_values($result);
    }

    /**
     * Add options of a column that a list does not have yet.
     *
     * @param array[] $known Options.
     * @param array[] $more Options of another version.
     * @return array[]
     */
    private static function merge_options(array $known, array $more): array {
        return array_values(array_column($known, null, 'key') + array_column($more, null, 'key'));
    }

    /**
     * Texts of options by key.
     *
     * @param array $part Question or column.
     * @return string[]
     */
    private static function options_of(array $part): array {
        return array_column($part['options'] ?? [], 'label', 'key');
    }

    /**
     * Numbers of options by key.
     *
     * @param array $part Question or column.
     * @return array
     */
    private static function codes_of(array $part): array {
        return array_column($part['options'] ?? [], 'code', 'key');
    }

    /**
     * Items of a question.
     *
     * @param array $question Question.
     * @return item[]
     */
    private function items_of(array $question): array {
        $type = question_type::from($question['type']);
        $options = array_map($this->text(...), self::options_of($question));
        $whole = fn(item_kind $kind, bool $exclusive = true): item => new item(
            $question['key'],
            $kind,
            $this->text($question['label'] ?: $question['key']),
            options: $options,
            exclusive: $exclusive,
            codes: self::codes_of($question)
        );
        return match ($type) {
            question_type::SINGLE_CHOICE => [$whole(item_kind::CHOICE), ...$this->option_texts($question)],
            question_type::MULTI_CHOICE => [$whole(item_kind::CHOICE, false), ...$this->option_texts($question)],
            question_type::RANKED_CHOICE => [$whole(item_kind::RANKING), ...$this->option_texts($question)],
            question_type::LIKERT_MATRIX => $this->matrix_rows($question, $options),
            question_type::NPS => [$whole(item_kind::SCORE)],
            question_type::SLIDER => [$whole(item_kind::NUMBER)],
            question_type::SHORT_TEXT => [
                $whole(($question['validation']['format'] ?? 'text') === 'number' ? item_kind::NUMBER : item_kind::TEXT),
            ],
            question_type::LONG_TEXT => [$whole(item_kind::TEXT)],
            question_type::REPEATING_TABLE => $this->table_columns($question),
            question_type::HOTSPOT => [$whole(item_kind::POINTS)],
            question_type::FILE_UPLOAD => [$whole(item_kind::FILES)],
            question_type::SECTION_INFO => [],
        };
    }

    /**
     * Items for the texts of options.
     *
     * @param array $question Question.
     * @return item[]
     */
    private function option_texts(array $question): array {
        $items = [];
        foreach ($question['options'] as $option) {
            if ($option['hasTextInput'] ?? false) {
                $label = $this->text($option['label']);
                $items[] = new item($question['key'], item_kind::TEXT, $label, item::OPTION_TEXT, $option['key']);
            }
        }
        return $items;
    }

    /**
     * Items for the rows of a matrix.
     *
     * @param array $question Question.
     * @param string[] $options Texts of the options by key.
     * @return item[]
     */
    private function matrix_rows(array $question, array $options): array {
        return array_map(fn(array $row): item => new item(
            $question['key'],
            item_kind::CHOICE,
            $this->text($row['label']),
            item::ROW,
            $row['key'],
            $options,
            !($question['config']['multiple'] ?? false),
            $this->rows[$question['key']][$row['key']],
            self::codes_of($question)
        ), $question['rows']);
    }

    /**
     * Items for the columns of a table.
     *
     * @param array $question Question.
     * @return item[]
     */
    private function table_columns(array $question): array {
        return array_map(fn(array $column): item => new item(
            $question['key'],
            match ($column['type']) {
                'choice' => item_kind::CHOICE,
                'number' => item_kind::NUMBER,
                default => item_kind::TEXT,
            },
            $this->text($column['label']),
            item::COLUMN,
            $column['key'],
            array_map($this->text(...), self::options_of($column)),
            false,
            codes: self::codes_of($column)
        ), $question['columns']);
    }

    /**
     * Item for a hidden variable or a calculated field. Which kind it is depends on what is stored. Rare values are put
     * together, because the value itself can lead to a person, for example in a link that was made for them.
     *
     * @param string $key Key.
     * @return item|null Null if there are no values.
     */
    private function variable(string $key): ?item {
        global $DB;
        $conditions = ['academicsurveyid' => $this->survey->id(), 'question_key' => $key];
        $counts = [];
        $values = $DB->get_recordset('academicsurvey_ans_items', $conditions, '', 'id, numeric_val, text_val');
        $isnumber = false;
        foreach ($values as $value) {
            if ($value->numeric_val !== null) {
                $isnumber = true;
                break;
            }
            // With a sign in front, PHP does not turn the text into a number.
            $counts["=$value->text_val"] = ($counts["=$value->text_val"] ?? 0) + 1;
        }
        $values->close();
        if ($isnumber) {
            return new item($key, item_kind::NUMBER, $key);
        }
        if (!$counts) {
            return null;
        }
        ksort($counts, SORT_STRING);
        arsort($counts);
        $limit = small_groups::limit($this->survey);
        $kept = array_slice(array_filter($counts, static fn(int $count): bool => $count >= $limit), 0, self::MAX_VALUES);
        $options = [];
        foreach (array_keys($kept) as $value) {
            $options[$value] = substr($value, 1);
        }
        if (count($kept) < count($counts)) {
            $options[item::OTHER] = get_string('report:othervalues', 'mod_academicsurvey');
        }
        return new item($key, item_kind::CHOICE, $key, item::VALUE, options: $options);
    }

    /**
     * Fill in the placeholders of a text. Only what is the same for everybody has a value here.
     *
     * @param string $text Text.
     * @return string
     */
    private function text(string $text): string {
        $course = $this->survey->cm->get_course();
        $options = ['context' => $this->survey->context, 'escape' => false];
        return piping::fill($text, static fn(string $name): string => match ($name) {
            context_field::COURSE_SHORTNAME->value => format_string($course->shortname, true, $options),
            context_field::COURSE_FULLNAME->value => format_string($course->fullname, true, $options),
            default => "[$name]",
        });
    }
}
