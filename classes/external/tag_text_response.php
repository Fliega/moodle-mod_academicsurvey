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

namespace mod_academicsurvey\external;

use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_value;
use mod_academicsurvey\local\report\comments;

/**
 * Changes the tags of a text.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class tag_text_response extends report_service {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'ID of the course module'),
            'item' => new external_value(PARAM_RAW, 'Question, or part of it'),
            'reference' => new external_value(PARAM_ALPHANUM, 'The text'),
            'tags' => new external_multiple_structure(new external_value(PARAM_TEXT, 'Tag'), 'All tags the text should have'),
        ]);
    }

    /**
     * Change the tags.
     *
     * @param int $cmid ID of the course module.
     * @param string $item Question, or part of it.
     * @param string $reference The text.
     * @param string[] $tags All tags the text should have.
     * @return array
     */
    public static function execute(int $cmid, string $item, string $reference, array $tags): array {
        $args = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'item' => $item,
            'reference' => $reference,
            'tags' => $tags,
        ]);
        $comments = new comments(self::open($args['cmid']));
        return self::encode(['tags' => $comments->tag($args['item'], $args['reference'], $args['tags'])]);
    }
}
