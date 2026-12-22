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

namespace mod_academicsurvey\local;

use mod_academicsurvey\local\export\content;
use mod_academicsurvey\local\export\format;
use mod_academicsurvey\local\export\pdf_summary;
use mod_academicsurvey\local\export\table_writer;
use mod_academicsurvey\local\export\tables;
use mod_academicsurvey\local\export\values;
use mod_academicsurvey\local\report\filter;

/**
 * Creates files with the results of a survey.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class export_builder {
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
     * Create a file.
     *
     * @param format $format Kind of file.
     * @param values $values How chosen options are written. A summary shows only texts.
     * @param content $content Which table to write as CSV. A workbook has all of them.
     * @return string Path of the file, which is deleted after the request.
     * @throws \moodle_exception If too few people have answered.
     */
    public function create(
        format $format,
        values $values = values::LABELS,
        content $content = content::RESPONSES
    ): string {
        $path = make_request_directory() . "/export.$format->value";
        if ($format === format::PDF) {
            (new pdf_summary($this->survey, $this->filter))->write($path);
            return $path;
        }
        $tables = new tables($this->survey, $this->filter, $values);
        if ($format === format::CSV) {
            table_writer::csv($tables->get($content), $path);
        } else {
            table_writer::xlsx(array_map($tables->get(...), content::cases()), $path);
        }
        return $path;
    }

    /**
     * Name for a file.
     *
     * @param format $format Kind of file.
     * @param content $content Which table it has, if it is a CSV file.
     * @return string
     */
    public function filename(format $format, content $content = content::RESPONSES): string {
        $options = ['context' => $this->survey->context, 'escape' => false];
        $parts = [
            format_string($this->survey->cm->get_course()->shortname, true, $options),
            format_string($this->survey->record->name, true, $options),
            ...($format === format::CSV ? [$content->title()] : []),
            userdate(\core\di::get(\core\clock::class)->time(), '%Y-%m-%d', 99, false),
        ];
        return clean_filename(implode(' - ', $parts) . ".$format->value");
    }
}
