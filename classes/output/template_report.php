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

namespace mod_academicsurvey\output;

use mod_academicsurvey\local\report\benchmark;
use mod_academicsurvey\local\report\item;
use mod_academicsurvey\local\report\item_kind;

/**
 * Results of a template across courses: all questions, or one question for each survey.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class template_report implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param \stdClass $template Record of the template.
     * @param benchmark $benchmark Results.
     * @param string $selected Question to compare. Empty for all.
     */
    public function __construct(
        /** @var \stdClass Record of the template. */
        private readonly \stdClass $template,
        /** @var benchmark Results. */
        private readonly benchmark $benchmark,
        /** @var string Question to compare. Empty for all. */
        private readonly string $selected = '',
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        $items = $this->benchmark->items;
        $names = array_map(static fn(item $item): string => $item->label, $items);
        $published = array_filter($this->benchmark->surveys, static fn(\stdClass $survey): bool => (bool) $survey->published);
        return [
            'id' => (int) $this->template->id,
            'title' => $this->template->title,
            'surveys' => count($this->benchmark->surveys),
            'published' => count($published),
            'choices' => pages::options(['' => get_string('benchmark:all', 'mod_academicsurvey')] + $names, $this->selected),
            'questions' => $this->selected === '' ? array_values(array_map($this->total(...), $items)) : [],
            'comparison' => $this->selected === '' ? null : $this->comparison($items[$this->selected]),
            'drafts' => array_values(array_map(
                self::link(...),
                array_diff_key($this->benchmark->surveys, $published)
            )),
        ];
    }

    /**
     * Result of a question for all courses together.
     *
     * @param item $item What was asked.
     * @return array
     */
    private function total(item $item): array {
        $url = new \moodle_url('/mod/academicsurvey/templatereport.php', ['id' => $this->template->id, 'item' => $item->id()]);
        $total = $this->benchmark->compare($item)['total'];
        $options = [];
        foreach ($total['shares'] ?? [] as $key => $share) {
            $options[] = ['label' => $item->options[$key], 'share' => format_float($share, 0), 'width' => round($share)];
        }
        return [
            'label' => $item->label,
            'url' => $url->out(false),
            'hidden' => $total === null,
            'answered' => $total['answered'] ?? 0,
            'value' => $total && $total['mean'] !== null ? self::value($item, $total) : '',
            'options' => $options,
        ];
    }

    /**
     * Result of a question for each survey.
     *
     * @param item $item What was asked.
     * @return array
     */
    private function comparison(item $item): array {
        ['total' => $total, 'surveys' => $surveys, 'leftout' => $leftout] = $this->benchmark->compare($item);
        $columns = $item->kind === item_kind::CHOICE
            ? array_values($item->options)
            : array_filter([
                $item->kind === item_kind::SCORE ? get_string('report:score', 'mod_academicsurvey') : null,
                get_string('report:mean', 'mod_academicsurvey'),
            ]);
        $rows = [];
        foreach ($surveys as $id => $result) {
            $rows[] = self::link($this->benchmark->surveys[$id]) + self::cells($item, $result, count($columns));
        }
        return [
            'label' => $item->label,
            'columns' => array_values($columns),
            'total' => self::cells($item, $total, count($columns)),
            'rows' => $rows,
            'empty' => !$rows,
            'leftout' => $leftout,
        ];
    }

    /**
     * Cells of a row.
     *
     * @param item $item What was asked.
     * @param array|null $result Result, null if it is hidden.
     * @param int $columns Number of columns.
     * @return array
     */
    private static function cells(item $item, ?array $result, int $columns): array {
        if (!$result) {
            return ['hidden' => true, 'span' => $columns + 1];
        }
        $values = $item->kind === item_kind::CHOICE
            ? array_map(static fn(float $share): string => format_float($share, 0) . ' %', array_values($result['shares']))
            : array_values(array_filter([
                $item->kind === item_kind::SCORE ? self::score($result['score']) : null,
                format_float($result['mean'], 1),
            ], static fn(?string $value): bool => $value !== null));
        return ['hidden' => false, 'answered' => $result['answered'], 'values' => $values];
    }

    /**
     * The number that sums up a question.
     *
     * @param item $item What was asked.
     * @param array $result Result.
     * @return string
     */
    private static function value(item $item, array $result): string {
        $mean = get_string('report:mean', 'mod_academicsurvey') . ': ' . format_float($result['mean'], 1);
        return $item->kind === item_kind::SCORE
            ? get_string('report:score', 'mod_academicsurvey') . ': ' . self::score($result['score']) . ', ' . $mean
            : $mean;
    }

    /**
     * A Net Promoter Score with its sign.
     *
     * @param float $score Score.
     * @return string
     */
    private static function score(float $score): string {
        return ($score > 0 ? '+' : '') . format_float($score, 0);
    }

    /**
     * Link to a survey.
     *
     * @param \stdClass $survey Survey, see {@see benchmark::$surveys}.
     * @return array
     */
    private static function link(\stdClass $survey): array {
        return [
            'course' => pages::plain($survey->coursename),
            'survey' => pages::plain($survey->name),
            'surveyurl' => (new \moodle_url('/mod/academicsurvey/view.php', ['id' => $survey->cmid]))->out(false),
        ];
    }
}
