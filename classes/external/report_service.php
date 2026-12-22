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
use core_external\external_single_structure;
use core_external\external_value;
use mod_academicsurvey\local\survey;

/**
 * Base of the services for reports.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class report_service extends external_api {
    /**
     * Check access and load the survey.
     *
     * @param int $cmid ID of the course module.
     * @return survey
     */
    protected static function open(int $cmid): survey {
        $survey = survey::from_cmid($cmid);
        self::validate_context($survey->context);
        require_capability('mod/academicsurvey:viewreports', $survey->context);
        // Reports load the rows of a question at once, which is a lot with thousands of responses.
        raise_memory_limit(MEMORY_EXTRA);
        return $survey;
    }

    /**
     * Parameters that all reports have.
     *
     * @return array
     */
    protected static function common_parameters(): array {
        return [
            'cmid' => new external_value(PARAM_INT, 'ID of the course module'),
            'filter' => new external_single_structure([
                'quality' => new external_value(PARAM_ALPHA, 'good, flagged or empty for all', VALUE_DEFAULT, ''),
                'group' => new external_value(PARAM_INT, 'Group, 0 for all', VALUE_DEFAULT, 0),
                'cohort' => new external_value(PARAM_INT, 'Cohort, 0 for all', VALUE_DEFAULT, 0),
                'from' => new external_value(PARAM_INT, 'Start of the first day in UTC, 0 for no limit', VALUE_DEFAULT, 0),
                'until' => new external_value(PARAM_INT, 'Start of the last day in UTC, 0 for no limit', VALUE_DEFAULT, 0),
            ], 'Which responses to use', VALUE_DEFAULT, []),
        ];
    }

    /**
     * Result of all reports.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['report' => new external_value(PARAM_RAW, 'Results, as JSON')]);
    }

    /**
     * Write a result.
     *
     * @param array $report Results.
     * @return array
     */
    protected static function encode(array $report): array {
        return ['report' => json_encode($report, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
    }
}
