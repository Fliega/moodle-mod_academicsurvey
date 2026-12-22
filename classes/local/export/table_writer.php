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

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Writes tables to files.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class table_writer {
    /** @var int Most characters of a cell in a workbook. */
    private const MAX_CELL = 32767;

    /** @var int Most characters in the name of a sheet. */
    private const MAX_TITLE = 31;

    /**
     * Write a table as text, in UTF-8 with a mark by which spreadsheets recognise it.
     *
     * @param table $table The table.
     * @param string $path Path of the new file.
     */
    public static function csv(table $table, string $path): void {
        $file = fopen($path, 'wb');
        fwrite($file, \core_text::UTF8_BOM);
        foreach ([$table->header, ...$table->rows] as $row) {
            // Without an escape character, a backslash before a quotation mark is only a backslash.
            fputcsv($file, array_map(self::harmless(...), $row), ',', '"', '');
        }
        fclose($file);
    }

    /**
     * Write a workbook with a sheet for each table.
     *
     * @param table[] $tables The tables.
     * @param string $path Path of the new file.
     */
    public static function xlsx(array $tables, string $path): void {
        $options = new Options();
        $options->setTempFolder(make_request_directory());
        $writer = new Writer($options);
        $writer->openToFile($path);
        $bold = (new Style())->setFontBold();
        foreach (array_values($tables) as $i => $table) {
            $sheet = $i ? $writer->addNewSheetAndMakeItCurrent() : $writer->getCurrentSheet();
            $sheet->setName(self::sheet_name($table->title, $i + 1));
            $writer->addRow(new Row(array_map(self::cell(...), $table->header), $bold));
            foreach ($table->rows as $row) {
                $writer->addRow(new Row(array_map(self::cell(...), $row)));
            }
        }
        $writer->close();
    }

    /**
     * A cell of a workbook. Texts are never formulas.
     *
     * @param string|int|float|null $value Value.
     * @return Cell
     */
    private static function cell(string|int|float|null $value): Cell {
        $value = self::harmless($value);
        return match (true) {
            $value === null => new Cell\EmptyCell(null, null),
            is_string($value) => new Cell\StringCell(\core_text::substr($value, 0, self::MAX_CELL), null),
            default => new Cell\NumericCell($value, null),
        };
    }

    /**
     * Put an apostrophe in front of texts that spreadsheets would read as a formula. Numbers stay as they are.
     *
     * @param string|int|float|null $value Value.
     * @return string|int|float|null
     */
    private static function harmless(string|int|float|null $value): string|int|float|null {
        return is_string($value) && !is_numeric($value) && preg_match('/^\s*[=+\-@]/', $value) ? "'$value" : $value;
    }

    /**
     * Name of a sheet without characters that are not allowed there.
     *
     * @param string $title Name of the table.
     * @param int $number Number of the sheet, which makes the name unique.
     * @return string
     */
    private static function sheet_name(string $title, int $number): string {
        $name = trim(str_replace(['\\', '/', '?', '*', ':', '[', ']', "'"], ' ', $title));
        return \core_text::substr($name === '' ? (string) $number : $name, 0, self::MAX_TITLE);
    }
}
