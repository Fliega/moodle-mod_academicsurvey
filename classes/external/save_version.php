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
use core_external\external_single_structure;
use core_external\external_value;
use mod_academicsurvey\local\builder;

/**
 * Service that saves the draft of the questions, or publishes it.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class save_version extends builder_service {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'ID of the course module'),
            'survey' => new external_value(PARAM_RAW, 'Questions, as JSON'),
            'revision' => new external_value(PARAM_ALPHANUM, 'Fingerprint of the questions that were edited'),
            'publish' => new external_value(PARAM_BOOL, 'Whether to publish them, if there are no problems'),
        ]);
    }

    /**
     * Save the questions.
     *
     * @param int $cmid ID of the course module.
     * @param string $survey Questions, as JSON.
     * @param string $revision Fingerprint of the questions that were edited.
     * @param bool $publish Whether to publish them.
     * @return array
     */
    public static function execute(int $cmid, string $survey, string $revision, bool $publish): array {
        global $USER;
        $names = ['cmid' => $cmid, 'survey' => $survey, 'revision' => $revision, 'publish' => $publish];
        $args = self::validate_parameters(self::execute_parameters(), $names);
        $builder = new builder(self::open($args['cmid']));
        $result = $builder->save($args['survey'], $args['revision'], $args['publish'], (int) $USER->id);
        return ['problems' => self::describe($result['problems'])] + $result;
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'saved' => new external_value(PARAM_BOOL, 'Whether the draft was saved'),
            'published' => new external_value(PARAM_BOOL, 'Whether it was published'),
            ...self::status_fields(),
        ]);
    }
}
