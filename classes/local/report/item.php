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

/**
 * Something a report has a result for: a question, a row of a matrix, a column of a table, the text of an option such as "Other",
 * a hidden variable or a calculated field.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class item {
    /** The item is a whole question. */
    public const WHOLE = 'whole';

    /** The item is a row of a matrix. */
    public const ROW = 'row';

    /** The item is a column of a table. */
    public const COLUMN = 'column';

    /** The item is the text that people wrote for an option. */
    public const OPTION_TEXT = 'optiontext';

    /** The item is a hidden variable or a calculated field with texts. */
    public const VALUE = 'value';

    /** Key of the group with all values that are too rare to be shown. */
    public const OTHER = 'other';

    /**
     * Constructor.
     *
     * @param string $question Key of the question.
     * @param item_kind $kind What can be shown.
     * @param string $label Text of the question, or of the part of it.
     * @param string $scope Which part of the question it is, one of the constants.
     * @param string $part Key of the row, column or option. Empty for whole questions.
     * @param string[] $options Texts of the options by key.
     * @param bool $exclusive Whether everybody has at most one of the options.
     * @param int[] $rows Number of the row in the index by ID of the version, for rows of a matrix.
     * @param array $codes Numbers of the options by key. Options without a number are missing.
     */
    public function __construct(
        /** @var string Key of the question. */
        public readonly string $question,
        /** @var item_kind What can be shown. */
        public readonly item_kind $kind,
        /** @var string Text of the question, or of the part of it. */
        public readonly string $label,
        /** @var string Which part of the question it is, one of the constants. */
        public readonly string $scope = self::WHOLE,
        /** @var string Key of the row, column or option. Empty for whole questions. */
        public readonly string $part = '',
        /** @var string[] Texts of the options by key. */
        public readonly array $options = [],
        /** @var bool Whether everybody has at most one of the options. */
        public readonly bool $exclusive = true,
        /** @var int[] Number of the row in the index by ID of the version, for rows of a matrix. */
        public readonly array $rows = [],
        /** @var array Numbers of the options by key. Options without a number are missing. */
        public readonly array $codes = [],
    ) {
    }

    /**
     * Name of the item, unique in the survey.
     *
     * @return string
     */
    public function id(): string {
        $separator = $this->scope === self::OPTION_TEXT ? ':' : '.';
        return $this->part === '' ? $this->question : $this->question . $separator . $this->part;
    }
}
