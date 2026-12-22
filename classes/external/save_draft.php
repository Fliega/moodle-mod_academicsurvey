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
use mod_academicsurvey\local\answer_input;
use mod_academicsurvey\local\attempt;

/**
 * Service that saves unfinished answers.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class save_draft extends respondent_parameters {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'ID of the course module'),
            ...self::answer_parameters(),
            'pageid' => new external_value(PARAM_ALPHANUMEXT, 'Page the person is on'),
            'params' => self::url_parameters(),
        ]);
    }

    /**
     * Save a draft.
     *
     * @param int $cmid ID of the course module.
     * @param int $versionid Version that was answered.
     * @param string $answers Answers by key, as JSON.
     * @param int $duration Seconds the person has spent so far.
     * @param string $pageid Page the person is on.
     * @param array[] $params Parameters in the address of the page.
     * @return array
     */
    public static function execute(
        int $cmid,
        int $versionid,
        string $answers,
        int $duration,
        string $pageid,
        array $params = []
    ): array {
        global $USER;
        $args = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'versionid' => $versionid,
            'answers' => $answers,
            'duration' => $duration,
            'pageid' => $pageid,
            'params' => $params,
        ]);
        $survey = self::open($args['cmid']);
        $params = array_column($args['params'], 'value', 'name');
        $input = new answer_input($args['versionid'], $args['answers'], $args['duration'], $params);
        $save = static fn(attempt $attempt) => $attempt->save($input, $args['pageid']);
        attempt::run($survey, (int) $USER->id, false, $save);
        return ['saved' => true];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'saved' => new external_value(PARAM_BOOL, 'Whether the draft was saved'),
        ]);
    }
}
