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
use core_external\external_value;
use mod_academicsurvey\local\report\comments;
use mod_academicsurvey\local\report\filter;

/**
 * Loads texts and files that people have sent.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_comments extends report_service {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            ...self::common_parameters(),
            'item' => new external_value(PARAM_RAW, 'Question, or part of it'),
            'tag' => new external_value(PARAM_RAW, 'Only texts with this tag, empty for all', VALUE_DEFAULT, ''),
            'page' => new external_value(PARAM_INT, 'Page, from 0', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Loads texts and files that people have sent.
     *
     * @param int $cmid ID of the course module.
     * @param array $filter Which responses to use.
     * @param string $item Question, or part of it.
     * @param string $tag Only texts with this tag.
     * @param int $page Page.
     * @return array
     */
    public static function execute(int $cmid, array $filter, string $item, string $tag = '', int $page = 0): array {
        $args = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'filter' => $filter,
            'item' => $item,
            'tag' => $tag,
            'page' => $page,
        ]);
        $comments = new comments(self::open($args['cmid']));
        $filter = new filter(...$args['filter']);
        return self::encode($comments->get($args['item'], $filter, $args['tag'], $args['page']));
    }
}
