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

use mod_academicsurvey\local\responses;
use mod_academicsurvey\local\survey;

/**
 * Reads the answers to an item from the index.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class answers {
    /** @var string|null Key of the question whose rows are loaded. */
    private ?string $question = null;

    /** @var \stdClass[] Rows of the question. */
    private array $rows = [];

    /**
     * Constructor.
     *
     * @param survey $survey The survey.
     */
    public function __construct(
        /** @var survey The survey. */
        private readonly survey $survey,
    ) {
    }

    /**
     * Answers to an item.
     *
     * @param item $item The item.
     * @return array[] Values by ID of the response: keys of options, numbers, places by key of the option, or points. For texts
     *     and files only that there are some. Whoever has not answered is missing.
     */
    public function of(item $item): array {
        $this->load($item->question);
        $values = [];
        foreach ($this->rows as $row) {
            if (!self::belongs($row, $item)) {
                continue;
            }
            $id = (int) $row->response_id;
            $number = $row->numeric_val === null ? null : (float) $row->numeric_val;
            switch ($item->kind) {
                case item_kind::CHOICE:
                    $option = self::option($row, $item);
                    // The rows of a table can have the same option several times, but people count once.
                    $values[$id][$option] = $option;
                    break;
                case item_kind::SCORE:
                case item_kind::NUMBER:
                    if ($number !== null) {
                        $values[$id][] = $number;
                    }
                    break;
                case item_kind::RANKING:
                    $values[$id][$row->option_key] = $number;
                    break;
                case item_kind::POINTS:
                    $values[$id][$row->row_index][$row->option_key] = $number;
                    break;
                default:
                    $values[$id] = [true];
            }
        }
        return $values;
    }

    /**
     * Single answers to an item, for those with several rows and for texts.
     *
     * @param item $item Column of a table, text or files.
     * @return array[] By ID of the response and number of the row: key of the option, number, text or name of the file.
     */
    public function cells(item $item): array {
        $this->load($item->question);
        $cells = [];
        foreach ($this->rows as $row) {
            if (self::belongs($row, $item)) {
                $cells[(int) $row->response_id][(int) $row->row_index] = match ($item->kind) {
                    item_kind::CHOICE => self::option($row, $item),
                    item_kind::NUMBER => $row->numeric_val === null ? null : (float) $row->numeric_val,
                    item_kind::FILES => explode('/', $row->text_val, 2)[1],
                    default => $row->text_val,
                };
            }
        }
        return $cells;
    }

    /**
     * Load the rows of a question, unless they are there already.
     *
     * @param string $question Key.
     */
    private function load(string $question): void {
        global $DB;
        if ($this->question === $question) {
            return;
        }
        $sql = 'SELECT a.id, a.response_id, a.row_index, a.option_key, a.numeric_val, a.text_val, r.version_id
                  FROM {academicsurvey_ans_items} a
                  JOIN {academicsurvey_responses} r ON r.id = a.response_id
                 WHERE a.academicsurveyid = ? AND a.question_key = ? AND r.status = ?
              ORDER BY a.id';
        $this->rows = $DB->get_records_sql($sql, [$this->survey->id(), $question, responses::COMPLETED]);
        $this->question = $question;
    }

    /**
     * Whether a row is about an item of its question.
     *
     * @param \stdClass $row Row.
     * @param item $item The item.
     * @return bool
     */
    private static function belongs(\stdClass $row, item $item): bool {
        return match ($item->scope) {
            item::ROW => (int) $row->row_index === ($item->rows[(int) $row->version_id] ?? 0),
            item::COLUMN => $row->option_key === $item->part,
            item::OPTION_TEXT => $row->option_key === $item->part && $row->text_val !== null,
            default => true,
        };
    }

    /**
     * The option that a row stands for.
     *
     * @param \stdClass $row Row.
     * @param item $item The item.
     * @return string Key.
     */
    private static function option(\stdClass $row, item $item): string {
        return match ($item->scope) {
            item::COLUMN => (string) $row->text_val,
            item::VALUE => isset($item->options["=$row->text_val"]) ? "=$row->text_val" : item::OTHER,
            default => (string) $row->option_key,
        };
    }
}
