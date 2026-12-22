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

/**
 * Finds and replaces the texts that respondents read. Messages to staff and names of limits are not among them.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class texts {
    /** @var int[] Texts of a question, with their most characters. */
    private const QUESTION = ['label' => 2000, 'helpText' => 5000, 'content' => 50000];

    /** @var int[][] Texts in the settings of a question, with their most characters. */
    private const SETTINGS = [
        'config' => ['lowLabel' => 255, 'highLabel' => 255, 'placeholder' => 255, 'imageAlt' => 1000],
        'validation' => ['patternMessage' => 255],
    ];

    /**
     * All texts that are not empty, in the order of the survey.
     *
     * @param definition $definition Questions.
     * @return text[]
     */
    public static function all(definition $definition): array {
        $texts = [];
        self::replace($definition, static function (text $text) use (&$texts): string {
            $texts[] = $text;
            return $text->source;
        });
        return $texts;
    }

    /**
     * Replace the texts.
     *
     * @param definition $definition Questions.
     * @param \Closure $change Gets a text and returns the new one.
     * @return definition
     */
    public static function replace(definition $definition, \Closure $change): definition {
        $data = $definition->data;
        foreach ($data['pages'] ?? [] as $p => $page) {
            $page = self::fields($page, ['title' => 255], "page.$page[id]", '', $change);
            foreach ($page['questions'] as $q => $question) {
                $page['questions'][$q] = self::question($question, $change);
            }
            $data['pages'][$p] = $page;
        }
        return new definition($data);
    }

    /**
     * Replace the texts of a question.
     *
     * @param array $question Question.
     * @param \Closure $change Gets a text and returns the new one.
     * @return array
     */
    private static function question(array $question, \Closure $change): array {
        $key = $question['key'];
        $path = "question.$key";
        $question = self::fields($question, self::QUESTION, $path, $key, $change);
        foreach (self::SETTINGS as $name => $limits) {
            if (isset($question[$name])) {
                $question[$name] = self::fields($question[$name], $limits, "$path.$name", $key, $change);
            }
        }
        return self::parts($question, $path, $key, $change);
    }

    /**
     * Replace the texts of options, rows and columns. Columns have options too.
     *
     * @param array $parent Question or column.
     * @param string $path Where it is.
     * @param string $key Key of the question.
     * @param \Closure $change Gets a text and returns the new one.
     * @return array
     */
    private static function parts(array $parent, string $path, string $key, \Closure $change): array {
        foreach (['options', 'rows', 'columns'] as $list) {
            foreach ($parent[$list] ?? [] as $i => $part) {
                $place = "$path.$list.$part[key]";
                $part = self::fields($part, ['label' => 1000], $place, $key, $change);
                $parent[$list][$i] = self::parts($part, $place, $key, $change);
            }
        }
        return $parent;
    }

    /**
     * Replace the texts in some fields.
     *
     * @param array $values Values by name.
     * @param int[] $limits Most characters by name of the field.
     * @param string $path Where the values are.
     * @param string $key Key of the question.
     * @param \Closure $change Gets a text and returns the new one.
     * @return array
     */
    private static function fields(array $values, array $limits, string $path, string $key, \Closure $change): array {
        foreach ($limits as $name => $limit) {
            if (trim($values[$name] ?? '') !== '') {
                $values[$name] = $change(new text("$path.$name", $values[$name], $limit, $key));
            }
        }
        return $values;
    }
}
