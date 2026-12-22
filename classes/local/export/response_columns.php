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
use mod_academicsurvey\local\report\item;
use mod_academicsurvey\local\report\item_kind;
use mod_academicsurvey\local\report\summary;

/**
 * Turns the questions of a survey into columns.
 *
 * Without names, rare answers are hidden and texts are missing. They have a table of their own, because a text can show who has
 * written it, and must not lead to the other answers of this person.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class response_columns {
    /** @var column[] Columns. */
    private array $columns = [];

    /** @var string[] Names of the variables that too few people have answered, with their texts. */
    private array $withheld = [];

    /**
     * Constructor.
     *
     * @param catalog $catalog What the survey asks.
     * @param answers $answers Answers.
     * @param respondents $respondents Responses to use.
     */
    public function __construct(
        /** @var catalog What the survey asks. */
        private readonly catalog $catalog,
        /** @var answers Answers. */
        private readonly answers $answers,
        /** @var respondents Responses to use. */
        private readonly respondents $respondents,
    ) {
        $calculated = [];
        foreach ($catalog->by_question() as $key => $items) {
            if (!$respondents->isnamed && $catalog->is_calculated((string) $key)) {
                $calculated[] = $key;
                continue;
            }
            array_walk($items, $this->add_item(...));
        }
        foreach ($calculated as $key) {
            $this->add_calculated($catalog->by_question()[$key][0]);
        }
    }

    /**
     * Columns with enough answers.
     *
     * @return column[]
     */
    public function columns(): array {
        return $this->columns;
    }

    /**
     * What is left out, because too few people have answered.
     *
     * @return string[] Texts by name of the variable.
     */
    public function withheld(): array {
        return $this->withheld;
    }

    /**
     * Add a calculated field of a survey without names. Somebody who knows the formula could work out hidden answers from it.
     *
     * @param item $item The item.
     */
    private function add_calculated(item $item): void {
        $ishidden = $this->withheld
            || array_filter($this->columns, static fn(column $column): bool => $column->has_withheld() || $column->note !== '');
        if ($ishidden) {
            $this->withheld[self::name($item)] = $this->title($item);
        } else {
            $this->add_item($item);
        }
    }

    /**
     * Add the columns of an item.
     *
     * @param item $item The item.
     */
    private function add_item(item $item): void {
        if (!$this->respondents->isnamed && $item->kind->can_read()) {
            return;
        }
        $answers = $this->answers->of($item);
        if (!$this->respondents->are_enough($answers)) {
            $this->withheld[self::name($item)] = $this->title($item);
            return;
        }
        $answers = array_intersect_key($answers, $this->respondents->responses);
        match (true) {
            $item->scope === item::COLUMN || $item->kind->can_read() => $this->add_cells($item, $answers),
            $item->kind === item_kind::CHOICE && !$item->exclusive => $this->add_options($item, $answers),
            $item->kind->can_split() => $this->add_choice($item, $answers),
            $item->kind === item_kind::RANKING => $this->add_places($item, $answers),
            $item->kind === item_kind::POINTS => $this->add_points($item, $answers),
            default => $this->add($item, array_map(static fn(array $numbers): float => reset($numbers), $answers)),
        };
    }

    /**
     * Add a question with one answer.
     *
     * @param item $item The item.
     * @param array[] $answers Its values by ID of the response.
     */
    private function add_choice(item $item, array $answers): void {
        $values = array_map(static fn(array $answer): string|float => reset($answer), $answers);
        foreach ($this->rare($item, $answers)?->hidden ?? [] as $group) {
            foreach ($this->respondents->responses as $id => $response) {
                $value = $values[$id] ?? rare_answers::NONE;
                $own = is_float($value) ? summary::score_group($value) : $value;
                if ($own === $group) {
                    $values[$id] = column::WITHHELD;
                }
            }
        }
        $this->add($item, $values);
    }

    /**
     * Add a question with several answers, as a column for each option.
     *
     * @param item $item The item.
     * @param array[] $answers Its values by ID of the response.
     */
    private function add_options(item $item, array $answers): void {
        $rare = $this->rare($item, $answers);
        $together = $rare?->hidden ? $rare->together() : [[], []];
        if (!$together) {
            $this->withheld[self::name($item)] = $this->title($item);
            return;
        }
        [$hidden, $members] = $together;
        // If those without an answer are among the hidden, their empty cells would give them away.
        $base = in_array(rare_answers::NONE, $hidden, true) ? $this->respondents->responses : $answers;
        $name = self::name($item);
        $title = $this->title($item);
        foreach (array_diff_key($item->options, array_flip($hidden)) as $key => $label) {
            $values = [];
            foreach ($base as $id => $answer) {
                $values[$id] = (int) isset($answers[$id][$key]);
            }
            $this->columns[] = column::yes_or_no("$name.$key", "$title: $label", $values);
        }
        if ($hidden) {
            $values = [];
            foreach ($base as $id => $answer) {
                $values[$id] = (int) isset($members[$id]);
            }
            $labels = array_intersect_key($item->options, array_flip($hidden));
            if (in_array(rare_answers::NONE, $hidden, true)) {
                $labels[] = get_string('report:noanswer', 'mod_academicsurvey');
            }
            $note = get_string('export:together', 'mod_academicsurvey', implode('; ', $labels));
            $label = $title . ': ' . get_string('report:hidden', 'mod_academicsurvey');
            $this->columns[] = column::yes_or_no("$name.HIDDEN", $label, $values, $note);
        }
    }

    /**
     * Add the places of a ranking, as a column for each option.
     *
     * @param item $item The item.
     * @param array[] $answers Places by key of the option, by ID of the response.
     */
    private function add_places(item $item, array $answers): void {
        foreach ($item->options as $key => $label) {
            $values = array_map(static fn(array $places): ?float => $places[$key] ?? null, $answers);
            $this->columns[] = new column(self::name($item) . ".$key", $this->title($item) . ": $label", $values);
        }
    }

    /**
     * Add points, as two columns for each.
     *
     * @param item $item The item.
     * @param array[] $answers Points by ID of the response.
     */
    private function add_points(item $item, array $answers): void {
        foreach (self::numbers($answers) as $number) {
            foreach (['x', 'y'] as $axis) {
                $values = array_map(static fn(array $points): ?float => $points[$number][$axis] ?? null, $answers);
                $label = $this->title($item) . " $number $axis";
                $this->columns[] = new column(self::name($item) . ".$number.$axis", $label, $values);
            }
        }
    }

    /**
     * Add a column of a table, files or a text, as a column for each row.
     *
     * @param item $item The item.
     * @param array[] $answers Its values by ID of the response.
     */
    private function add_cells(item $item, array $answers): void {
        if ($item->kind === item_kind::CHOICE && $this->rare($item, $answers)?->hidden) {
            $this->withheld[self::name($item)] = $this->title($item);
            return;
        }
        $cells = array_intersect_key($this->answers->cells($item), $answers);
        foreach (self::numbers($cells) as $number) {
            $values = array_map(static fn(array $rows): string|float|null => $rows[$number] ?? null, $cells);
            $this->add($item, $values, $number);
        }
    }

    /**
     * Add a column.
     *
     * @param item $item The item.
     * @param array $values Values by ID of the response.
     * @param int $number Number of the row, 0 without rows.
     */
    private function add(item $item, array $values, int $number = 0): void {
        $this->columns[] = new column(
            self::name($item) . ($number ? ".$number" : ''),
            $this->title($item) . ($number ? " $number" : ''),
            $values,
            $item->options,
            $item->scope === item::VALUE ? $item->options : $item->codes
        );
    }

    /**
     * Rare answers of an item. Nothing is hidden in surveys with names, where every row says whose answers it has.
     *
     * @param item $item Item with choices or scores.
     * @param array[] $answers Its values by ID of the response.
     * @return rare_answers|null
     */
    private function rare(item $item, array $answers): ?rare_answers {
        return $this->respondents->isnamed
            ? null
            : new rare_answers($item, $answers, $this->respondents->responses, $this->respondents->limit);
    }

    /**
     * Numbers of the rows that anybody has.
     *
     * @param array[] $answers Values by number of the row, by ID of the response.
     * @return int[]
     */
    private static function numbers(array $answers): array {
        $numbers = array_keys(array_replace([], ...array_values($answers)));
        sort($numbers);
        return $numbers;
    }

    /**
     * Name of the variable for an item.
     *
     * @param item $item The item.
     * @return string
     */
    public static function name(item $item): string {
        return $item->scope === item::OPTION_TEXT ? "$item->question.$item->part.text" : $item->id();
    }

    /**
     * Text of an item that makes sense without the question above it.
     *
     * @param item $item The item.
     * @return string
     */
    private function title(item $item): string {
        return self::title_of($this->catalog, $item);
    }

    /**
     * Text of an item that makes sense without the question above it.
     *
     * @param catalog $catalog What the survey asks.
     * @param item $item The item.
     * @return string
     */
    public static function title_of(catalog $catalog, item $item): string {
        $question = $catalog->describe($item->question)['label'];
        return match ($item->scope) {
            item::WHOLE, item::VALUE => $question,
            item::OPTION_TEXT => "$question: " . get_string('report:optiontext', 'mod_academicsurvey', $item->label),
            default => "$question: $item->label",
        };
    }
}
