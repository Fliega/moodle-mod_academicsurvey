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

use core_external\external_api;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_academicsurvey\local\survey;

/**
 * Parts that the services for respondents share.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class respondent_parameters extends external_api {
    /**
     * Parameters of a survey: course module, and whether to change a submitted response.
     *
     * @return external_value[]
     */
    protected static function survey_parameters(): array {
        return [
            'cmid' => new external_value(PARAM_INT, 'ID of the course module'),
            'editing' => new external_value(PARAM_BOOL, 'Whether to change the submitted response'),
        ];
    }

    /**
     * Parameters with answers.
     *
     * @return external_value[]
     */
    protected static function answer_parameters(): array {
        return [
            'versionid' => new external_value(PARAM_INT, 'Version that was answered'),
            'answers' => new external_value(PARAM_RAW, 'Answers by key, as JSON'),
            'duration' => new external_value(PARAM_INT, 'Seconds the person has spent so far'),
        ];
    }

    /**
     * Parameter for the address of the page.
     *
     * @return external_multiple_structure
     */
    protected static function url_parameters(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'name' => new external_value(PARAM_ALPHANUMEXT, 'Name'),
            'value' => new external_value(PARAM_RAW, 'Value'),
        ]), 'Parameters in the address of the page', VALUE_DEFAULT, []);
    }

    /**
     * Check access and load the survey.
     *
     * @param int $cmid ID of the course module.
     * @return survey
     */
    protected static function open(int $cmid): survey {
        $survey = survey::from_cmid($cmid);
        self::validate_context($survey->context);
        require_capability('mod/academicsurvey:submit', $survey->context);
        return $survey;
    }
}
