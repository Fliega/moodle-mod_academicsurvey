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
use mod_academicsurvey\local\report\crosstab;
use mod_academicsurvey\local\report\filter;

/**
 * Compares the answers of groups.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_crosstab extends report_service {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            ...self::common_parameters(),
            'item' => new external_value(PARAM_RAW, 'What to compare'),
            'split' => new external_value(PARAM_RAW, 'What makes the groups'),
        ]);
    }

    /**
     * Compares the answers of groups.
     *
     * @param int $cmid ID of the course module.
     * @param array $filter Which responses to use.
     * @param string $item What to compare.
     * @param string $split What makes the groups.
     * @return array
     */
    public static function execute(int $cmid, array $filter, string $item, string $split): array {
        $args = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'filter' => $filter,
            'item' => $item,
            'split' => $split,
        ]);
        $crosstab = new crosstab(self::open($args['cmid']));
        return self::encode($crosstab->get($args['item'], $args['split'], new filter(...$args['filter'])));
    }
}
