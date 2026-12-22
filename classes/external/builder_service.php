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
use mod_academicsurvey\local\schema\problem;
use mod_academicsurvey\local\schema\problem_text;
use mod_academicsurvey\local\survey;

/**
 * Parts that the services for editing questions share.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class builder_service extends external_api {
    /**
     * Check access and load the survey.
     *
     * @param int $cmid ID of the course module.
     * @return survey
     */
    protected static function open(int $cmid): survey {
        $survey = survey::from_cmid($cmid);
        self::validate_context($survey->context);
        require_capability('mod/academicsurvey:build', $survey->context);
        return $survey;
    }

    /**
     * Problems with their texts.
     *
     * @param problem[] $problems Problems.
     * @return array[]
     */
    protected static function describe(array $problems): array {
        return array_map(static fn(problem $problem): array => [
            'path' => $problem->path,
            'code' => $problem->code,
            'text' => problem_text::get($problem),
            'blocksdraft' => $problem->blocksdraft,
        ], $problems);
    }

    /**
     * Fields that say how the questions are stored.
     *
     * @return array
     */
    protected static function status_fields(): array {
        return [
            'revision' => new external_value(PARAM_ALPHANUM, 'Fingerprint of the stored questions'),
            'version' => new external_value(PARAM_INT, 'Number of the published version, 0 if there is none'),
            'haschanges' => new external_value(PARAM_BOOL, 'Whether there is a draft that is not published'),
            'problems' => new external_multiple_structure(new external_single_structure([
                'path' => new external_value(PARAM_RAW, 'Where it is'),
                'code' => new external_value(PARAM_ALPHA, 'What it is'),
                'text' => new external_value(PARAM_RAW, 'Explanation'),
                'blocksdraft' => new external_value(PARAM_BOOL, 'Whether not even a draft can be saved'),
            ]), 'Why the questions cannot be published'),
            'limits' => new external_multiple_structure(new external_single_structure([
                'key' => new external_value(PARAM_ALPHANUMEXT, 'Key'),
                'isfull' => new external_value(PARAM_BOOL, 'Whether the limit is reached'),
                'taken' => new external_value(
                    PARAM_INT,
                    'Responses so far, null if that cannot be shown',
                    VALUE_REQUIRED,
                    null,
                    NULL_ALLOWED
                ),
            ]), 'Limits of the published version'),
        ];
    }

    /**
     * List of names.
     *
     * @param string $description What they are.
     * @return external_multiple_structure
     */
    protected static function menu(string $description): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'id' => new external_value(PARAM_RAW, 'ID'),
            'name' => new external_value(PARAM_RAW, 'Name, plain text'),
        ]), $description);
    }

    /**
     * Turn names by ID into a list.
     *
     * @param string[] $names Names by ID.
     * @return array[]
     */
    protected static function to_menu(array $names): array {
        $entry = static fn($id, string $name): array => ['id' => (string) $id, 'name' => $name];
        return array_map($entry, array_keys($names), $names);
    }
}
