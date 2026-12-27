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

use mod_academicsurvey\local\report\panel;
use mod_academicsurvey\local\survey;

/**
 * What has changed between two surveys of a panel.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class panel_page implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param survey $survey Survey the page belongs to.
     * @param survey[] $surveys Surveys of the panel by ID of the course module.
     * @param int $from The earlier survey, 0 for the first.
     * @param int $to The later survey, 0 for the last.
     */
    public function __construct(
        /** @var survey Survey the page belongs to. */
        private readonly survey $survey,
        /** @var survey[] Surveys of the panel by ID of the course module. */
        private readonly array $surveys,
        /** @var int The earlier survey, 0 for the first. */
        private readonly int $from = 0,
        /** @var int The later survey, 0 for the last. */
        private readonly int $to = 0,
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        $data = ['cmid' => (int) $this->survey->cm->id, 'single' => count($this->surveys) < 2];
        if ($data['single']) {
            return $data;
        }
        $from = isset($this->surveys[$this->from]) ? $this->from : array_key_first($this->surveys);
        $to = isset($this->surveys[$this->to]) ? $this->to : array_key_last($this->surveys);
        $names = array_map($this->name(...), $this->surveys);
        $data += [
            'from' => pages::options($names, $from),
            'to' => pages::options($names, $to),
            'fromname' => $names[$from],
            'toname' => $names[$to],
            'same' => $from === $to,
        ];
        if ($data['same']) {
            return $data;
        }
        $result = panel::compare($this->surveys[$from], $this->surveys[$to]);
        return $data + [
            'limit' => $result['limit'],
            'few' => $result['people'] === null,
            'people' => (int) $result['people'],
            'noitems' => $result['people'] !== null && !$result['items'],
            'items' => array_map(self::describe(...), $result['items']),
        ];
    }

    /**
     * Name of a survey, with the course if it is in another one. A copied course has surveys with the same names.
     *
     * @param survey $survey The survey.
     * @return string
     */
    private function name(survey $survey): string {
        $name = $survey->cm->get_formatted_name(['escape' => false]);
        if ((int) $survey->cm->course === (int) $this->survey->cm->course) {
            return $name;
        }
        $options = ['context' => $survey->context->get_course_context(), 'escape' => false];
        return format_string($survey->cm->get_course()->shortname, true, $options) . ": $name";
    }

    /**
     * Describe the result of a question.
     *
     * @param array $result Result, see {@see panel::compare()}.
     * @return array
     */
    private static function describe(array $result): array {
        $data = [
            'label' => $result['item']->label,
            'question' => $result['item']->question,
            'hidden' => $result['people'] === null,
            'people' => (int) $result['people'],
        ];
        if ($data['hidden']) {
            return $data;
        }
        $share = static fn(int $count): string => format_float(100 * $count / $result['people'], 0) . ' %';
        if (isset($result['options'])) {
            return $data + ['options' => array_map(static fn(array $option): array => [
                'label' => $option['label'],
                'before' => $share($option['before']),
                'after' => $share($option['after']),
            ], $result['options'])];
        }
        $change = $result['after'] - $result['before'];
        return $data + ['number' => [
            'before' => format_float($result['before'], 1),
            'after' => format_float($result['after'], 1),
            'change' => ($change > 0 ? '+' : '') . format_float($change, 1),
            'directions' => array_map(static fn(string $name, ?int $size): array => [
                'name' => get_string("panel:$name", 'mod_academicsurvey'),
                'size' => $size ?? get_string('report:hidden', 'mod_academicsurvey'),
            ], array_keys($result['directions']), $result['directions']),
        ]];
    }
}
