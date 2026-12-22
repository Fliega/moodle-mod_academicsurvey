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

use mod_academicsurvey\local\images;
use mod_academicsurvey\local\report\catalog;
use mod_academicsurvey\local\report\filter;
use mod_academicsurvey\local\report\item;
use mod_academicsurvey\local\report\item_kind;
use mod_academicsurvey\local\report\overview;
use mod_academicsurvey\local\report\people;
use mod_academicsurvey\local\schema\question_type;
use mod_academicsurvey\local\survey;

/**
 * Summary of the results to print. It shows the same as the overview on the page, so the same small groups are hidden.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pdf_summary {
    /** @var int Most options of a matrix that fit into a table. */
    private const MAX_COLUMNS = 7;

    /** @var int Largest width of an image in pixels. */
    private const MAX_PIXELS = 1200;

    /** @var string Between two facts in a line. */
    private const SEPARATOR = " \u{00B7} ";

    /** @var pdf_page Document. */
    private pdf_page $page;

    /**
     * Constructor.
     *
     * @param survey $survey The survey.
     * @param filter $filter Which responses to use.
     */
    public function __construct(
        /** @var survey The survey. */
        private readonly survey $survey,
        /** @var filter Which responses to use. */
        private readonly filter $filter,
    ) {
    }

    /**
     * Write the summary.
     *
     * @param string $path Path of the new file.
     * @throws \moodle_exception If too few people have answered.
     */
    public function write(string $path): void {
        $report = (new overview($this->survey))->get($this->filter);
        if ($report['status'] !== 'ready') {
            throw new \moodle_exception('error:fewresponses', 'mod_academicsurvey', '', $report['limit']);
        }
        $options = ['context' => $this->survey->context, 'escape' => false];
        $title = format_string($this->survey->record->name, true, $options);
        $this->page = new pdf_page($title);
        $this->page->heading($title, 16);
        $now = \core\di::get(\core\clock::class)->time();
        $course = format_string($this->survey->cm->get_course()->fullname, true, $options);
        $this->page->remark($course . self::SEPARATOR . userdate($now, get_string('strftimedatefullshort', 'langconfig')));
        $this->figures($report);
        $this->filters($report['menus']);
        foreach ($report['questions'] as $question) {
            $this->question($question);
        }
        $this->page->save($path);
    }

    /**
     * Write the numbers about the whole survey.
     *
     * @param array $report Results, see {@see overview::get()}.
     */
    private function figures(array $report): void {
        $facts = ['report:responses' => (string) $report['responses']];
        if ($report['turnout']['invited']) {
            $facts['report:turnout'] = self::percent($report['turnout']['answered'], $report['turnout']['invited'])
                . ' (' . self::text('turnout_note', $report['turnout']) . ')';
        }
        if ($report['duration'] !== null) {
            $seconds = (int) round($report['duration']);
            $facts['report:duration'] = self::text('duration_value', [
                'minutes' => intdiv($seconds, 60),
                'seconds' => $seconds % 60,
            ]);
        }
        $facts['report:speeders'] = (string) $report['flags']['speeder'];
        $facts['report:straightliners'] = (string) $report['flags']['straightliner'];
        foreach ($facts as $name => $value) {
            $this->page->paragraph(get_string($name, 'mod_academicsurvey') . ": $value");
        }
    }

    /**
     * Write which responses are used, unless they are all.
     *
     * @param array $menus What people can choose as a filter.
     */
    private function filters(array $menus): void {
        $people = new people($this->survey);
        $date = static fn(int $day): string => userdate($day, get_string('strftimedatefullshort', 'langconfig'), 'UTC');
        $facts = array_filter([
            'quality' => $this->filter->quality === '' ? '' : self::text("quality_{$this->filter->quality}"),
            'group' => $people->names(people::GROUP)[$this->filter->group] ?? '',
            'cohort' => $people->names(people::COHORT)[$this->filter->cohort] ?? '',
            'from' => $this->filter->from ? $date($this->filter->from) : '',
            'until' => $this->filter->until ? $date($this->filter->until) : '',
        ]);
        if ($facts) {
            $texts = array_map(
                static fn(string $name, string $value): string => self::text($name) . ": $value",
                array_keys($facts),
                $facts
            );
            $this->page->paragraph(self::text('filter') . ': ' . implode(self::SEPARATOR, $texts));
        }
    }

    /**
     * Write the result of a question.
     *
     * @param array $question Question with its items.
     */
    private function question(array $question): void {
        $this->page->heading($question['label']);
        $notes = array_filter([
            $question['type'] === '' ? self::text('variable') : '',
            $question['removed'] ? self::text('removed') : '',
        ]);
        if ($notes) {
            $this->page->remark(implode(' ', $notes));
        }
        $shown = array_filter($question['items'], static fn(array $item): bool => $item['hidden'] || $item['answered'] > 0);
        if (!$shown) {
            $this->page->remark(self::text('noanswers'));
        } else if ($question['type'] === question_type::LIKERT_MATRIX->value && $this->fits_table($shown)) {
            $this->matrix($shown);
        } else {
            foreach ($shown as $item) {
                $this->item($item, $question['key']);
            }
        }
    }

    /**
     * Whether the rows of a matrix fit into one table.
     *
     * @param array[] $items Rows.
     * @return bool
     */
    private function fits_table(array $items): bool {
        $options = array_filter(array_column($items, 'options'));
        return $options && count(reset($options)) <= self::MAX_COLUMNS;
    }

    /**
     * Write the rows of a matrix.
     *
     * @param array[] $items Rows.
     */
    private function matrix(array $items): void {
        $lists = array_filter(array_column($items, 'options'));
        $labels = array_column(reset($lists), 'label');
        $rows = [];
        foreach ($items as $item) {
            $cells = $item['hidden'] ? array_fill(0, count($labels), self::text('hidden')) : array_map(
                static fn(array $option): string => self::share($option['count'], $item['answered']),
                $item['options']
            );
            $rows[] = [$item['label'], ...$cells, $item['hidden'] ? '' : (string) $item['answered']];
        }
        $this->page->table(['', ...$labels, self::text('people')], $rows);
    }

    /**
     * Write the result of an item.
     *
     * @param array $item Result.
     * @param string $key Key of the question.
     */
    private function item(array $item, string $key): void {
        if ($item['scope'] === item::OPTION_TEXT) {
            $this->page->heading(self::text('optiontext', $item['label']), 10);
        } else if (in_array($item['scope'], [item::ROW, item::COLUMN], true)) {
            $this->page->heading($item['label'], 10);
        }
        if ($item['hidden']) {
            $this->page->remark(self::text('few'));
            return;
        }
        $this->page->remark(self::text('answered', $item['answered']));
        match (item_kind::from($item['kind'])) {
            item_kind::CHOICE => $this->options($item),
            item_kind::SCORE => $this->score($item),
            item_kind::NUMBER => $this->numbers($item),
            item_kind::RANKING => $this->ranking($item),
            item_kind::POINTS => $this->points($item['points'], $key),
            // Texts are not part of a summary.
            item_kind::TEXT, item_kind::FILES => null,
        };
    }

    /**
     * Write how many people chose each option.
     *
     * @param array $item Result.
     */
    private function options(array $item): void {
        foreach ($item['options'] as $option) {
            $this->bar($option['label'], $option['count'], $item['answered']);
        }
    }

    /**
     * Write a Net Promoter Score.
     *
     * @param array $item Result.
     */
    private function score(array $item): void {
        $facts = [self::text('score') . ': ' . sprintf('%+d', (int) round($item['score']))];
        foreach (['promoters', 'passives', 'detractors'] as $group) {
            $facts[] = self::text($group) . ': ' . self::percent($item[$group], $item['answered']);
        }
        $this->page->paragraph(implode(self::SEPARATOR, $facts));
        foreach ($item['counts'] as $score => $count) {
            $this->bar((string) $score, $count, $item['answered']);
        }
    }

    /**
     * Write the result of a number.
     *
     * @param array $item Result.
     */
    private function numbers(array $item): void {
        $facts = array_map(
            static fn(string $name): string => self::text($name) . ': ' . self::number($item[$name]),
            ['mean', 'median', 'min', 'max']
        );
        $this->page->paragraph(implode(self::SEPARATOR, $facts));
        $total = array_sum(array_column($item['bars'], 'count'));
        foreach ($item['bars'] as ['from' => $from, 'to' => $to, 'count' => $count]) {
            $label = $from === $to ? self::number($from) : self::number($from) . " \u{2013} " . self::number($to);
            $this->bar($label, $count, $total);
        }
    }

    /**
     * Write a ranking.
     *
     * @param array $item Result.
     */
    private function ranking(array $item): void {
        $this->page->table(
            ['', self::text('people'), self::text('first'), self::text('place')],
            array_map(static fn(array $option): array => [
                $option['label'],
                (string) $option['count'],
                (string) $option['first'],
                $option['mean'] === null ? '' : self::number($option['mean']),
            ], $item['options'])
        );
    }

    /**
     * Show points on their image.
     *
     * @param float[][] $points Pairs of x and y, in percent.
     * @param string $key Key of the question.
     */
    private function points(array $points, string $key): void {
        $content = (new images($this->survey))->content((new catalog($this->survey))->image($key));
        $image = $content === null ? false : @imagecreatefromstring($content);
        if (!$image) {
            return;
        }
        if (imagesx($image) > self::MAX_PIXELS) {
            $image = imagescale($image, self::MAX_PIXELS);
        }
        [$width, $height] = [imagesx($image), imagesy($image)];
        // A white background, because printers show transparent parts in black.
        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $image, 0, 0, 0, 0, $width, $height);
        $size = max(6, intdiv($width, 50));
        $border = imagecolorallocate($canvas, 255, 255, 255);
        $colour = imagecolorallocatealpha($canvas, 200, 30, 30, 40);
        foreach ($points as [$x, $y]) {
            [$left, $top] = [(int) round($x * $width / 100), (int) round($y * $height / 100)];
            imagefilledellipse($canvas, $left, $top, $size + 2, $size + 2, $border);
            imagefilledellipse($canvas, $left, $top, $size, $size, $colour);
        }
        ob_start();
        imagepng($canvas);
        $this->page->image(ob_get_clean(), $height / $width);
    }

    /**
     * Write a line with a bar.
     *
     * @param string $label Text.
     * @param int $count Number of people.
     * @param int $total Number of people who answered.
     */
    private function bar(string $label, int $count, int $total): void {
        $this->page->bar($label, $total ? $count / $total : 0, self::share($count, $total));
    }

    /**
     * Number of people and their share.
     *
     * @param int $count Number of people.
     * @param int $total Number of people who answered.
     * @return string
     */
    private static function share(int $count, int $total): string {
        return "$count (" . self::percent($count, $total) . ')';
    }

    /**
     * Share in whole percent.
     *
     * @param int $count Number of people.
     * @param int $total Number of all.
     * @return string
     */
    private static function percent(int $count, int $total): string {
        return ($total ? (int) round($count * 100 / $total) : 0) . '%';
    }

    /**
     * A number in the language of the user.
     *
     * @param float $number Number.
     * @return string
     */
    private static function number(float $number): string {
        return format_float($number, 2, true, true);
    }

    /**
     * A text of the results page.
     *
     * @param string $name Name of the language string without its prefix.
     * @param mixed $a Values for the text.
     * @return string
     */
    private static function text(string $name, mixed $a = null): string {
        return get_string("report:$name", 'mod_academicsurvey', $a);
    }
}
