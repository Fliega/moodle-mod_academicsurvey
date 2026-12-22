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
use mod_academicsurvey\local\attempt;

/**
 * Service that loads the questions and what the person has answered so far.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_bootstrap_data extends respondent_parameters {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(
            self::survey_parameters() + ['params' => self::url_parameters()]
        );
    }

    /**
     * Load a survey.
     *
     * @param int $cmid ID of the course module.
     * @param bool $editing Whether to change the submitted response.
     * @param array[] $params Parameters in the address of the page.
     * @return array
     */
    public static function execute(int $cmid, bool $editing, array $params = []): array {
        global $USER;
        $names = ['cmid' => $cmid, 'editing' => $editing, 'params' => $params];
        $args = self::validate_parameters(self::execute_parameters(), $names);
        $survey = self::open($args['cmid']);
        $params = array_column($args['params'], 'value', 'name');
        $load = static fn(attempt $attempt): array => $attempt->data($params);
        return self::encode(attempt::run($survey, (int) $USER->id, $args['editing'], $load));
    }

    /**
     * Turn the parts without a fixed structure into JSON.
     *
     * @param array $data Result of {@see attempt::data()}, or something with the same structure.
     * @return array
     */
    public static function encode(array $data): array {
        foreach (['survey', 'context', 'hidden', 'answers'] as $name) {
            $data[$name] = json_encode((object) $data[$name], JSON_THROW_ON_ERROR);
        }
        return $data;
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'versionid' => new external_value(PARAM_INT, 'Version to answer'),
            'survey' => new external_value(PARAM_RAW, 'Questions, as JSON'),
            'context' => new external_value(PARAM_RAW, 'Texts for placeholders by name, as JSON'),
            'hidden' => new external_value(PARAM_RAW, 'Hidden variables by key, as JSON'),
            'answers' => new external_value(PARAM_RAW, 'Answers so far by key, as JSON'),
            'pageid' => new external_value(PARAM_ALPHANUMEXT, 'Page to continue on, or empty'),
            'duration' => new external_value(PARAM_INT, 'Seconds the person has spent so far'),
            'drafts' => new external_value(PARAM_ALPHA, 'Where drafts are kept: server, browser or none'),
            'anonymous' => new external_value(PARAM_BOOL, 'Whether nobody can find out whose response it is'),
            'seed' => new external_value(PARAM_INT, 'Number for the random order of options'),
        ]);
    }
}
