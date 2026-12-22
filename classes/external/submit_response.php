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
use core_external\external_single_structure;
use core_external\external_value;
use mod_academicsurvey\local\answer_input;
use mod_academicsurvey\local\attempt;

/**
 * Service that submits a response, or changes a submitted one.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class submit_response extends respondent_parameters {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            ...self::survey_parameters(),
            ...self::answer_parameters(),
            'params' => self::url_parameters(),
        ]);
    }

    /**
     * Submit the answers.
     *
     * @param int $cmid ID of the course module.
     * @param bool $editing Whether to change the submitted response.
     * @param int $versionid Version that was answered.
     * @param string $answers Answers by key, as JSON.
     * @param int $duration Seconds the person has spent so far.
     * @param array[] $params Parameters in the address of the page.
     * @return array
     */
    public static function execute(
        int $cmid,
        bool $editing,
        int $versionid,
        string $answers,
        int $duration,
        array $params = []
    ): array {
        global $USER;
        $args = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'editing' => $editing,
            'versionid' => $versionid,
            'answers' => $answers,
            'duration' => $duration,
            'params' => $params,
        ]);
        $survey = self::open($args['cmid']);
        $params = array_column($args['params'], 'value', 'name');
        $input = new answer_input($args['versionid'], $args['answers'], $args['duration'], $params);
        $submit = static fn(attempt $attempt): array => $attempt->submit($input);
        $errors = [];
        foreach (attempt::run($survey, (int) $USER->id, $args['editing'], $submit) as $key => $error) {
            $errors[] = ['question' => $key, 'code' => $error->code, 'limit' => $error->limit, 'at' => $error->at];
        }
        return ['submitted' => !$errors, 'errors' => $errors];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'submitted' => new external_value(PARAM_BOOL, 'Whether the response was submitted'),
            'errors' => new external_multiple_structure(new external_single_structure([
                'question' => new external_value(PARAM_ALPHANUMEXT, 'Key of the question'),
                'code' => new external_value(PARAM_ALPHA, 'Reason'),
                'limit' => new external_value(PARAM_RAW, 'The limit that was missed', VALUE_REQUIRED, null, NULL_ALLOWED),
                'at' => new external_value(PARAM_RAW, 'Cell of a table', VALUE_REQUIRED, null, NULL_ALLOWED),
            ]), 'Why the answers cannot be submitted'),
        ]);
    }
}
