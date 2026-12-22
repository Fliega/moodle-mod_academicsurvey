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
use mod_academicsurvey\local\action_recipients;
use mod_academicsurvey\local\anonymity;
use mod_academicsurvey\local\builder;
use mod_academicsurvey\local\images;
use mod_academicsurvey\local\persona;
use mod_academicsurvey\local\schema\context_field;
use mod_academicsurvey\local\webhook;

/**
 * Service that loads the questions for editing.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class get_builder_data extends builder_service {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'ID of the course module'),
        ]);
    }

    /**
     * Load the questions.
     *
     * @param int $cmid ID of the course module.
     * @return array
     */
    public static function execute(int $cmid): array {
        $args = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid]);
        $survey = self::open($args['cmid']);
        $data = (new builder($survey))->load();
        $mode = $survey->anonymity();
        $images = new images($survey);
        $fields = [];
        foreach (context_field::cases() as $field) {
            if ($field->is_allowed($mode)) {
                $fields[$field->value] = $field->label();
            }
        }
        return [
            'used' => json_encode((object) $data['used'], JSON_THROW_ON_ERROR),
            'problems' => self::describe($data['problems']),
            'fields' => self::to_menu($fields),
            'urlparams' => $mode !== anonymity::STRICT,
            'roles' => self::to_menu(persona::roles($survey)),
            'groups' => self::to_menu(persona::groups($survey)),
            'recipients' => self::to_menu((new action_recipients($survey))->roles()),
            'webhooks' => webhook::is_enabled(),
            'named' => $mode === anonymity::IDENTIFIED,
            'imageurl' => $images->url(),
            'maximagebytes' => $images->max_bytes(),
        ] + $data;
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'survey' => new external_value(PARAM_RAW, 'Questions, as JSON'),
            'used' => new external_value(PARAM_RAW, 'Published questions by key with type and parts, as JSON'),
            'locked' => new external_multiple_structure(
                new external_value(PARAM_ALPHANUMEXT, 'Key'),
                'Questions that the template does not allow to change'
            ),
            'fields' => self::menu('What texts and hidden variables can use from the site'),
            'urlparams' => new external_value(PARAM_BOOL, 'Whether hidden variables can come from the address'),
            'roles' => self::menu('Roles for testing'),
            'groups' => self::menu('Groups for testing'),
            'recipients' => self::menu('Roles that can get messages about responses'),
            'webhooks' => new external_value(PARAM_BOOL, 'Whether the site sends data to other servers'),
            'named' => new external_value(PARAM_BOOL, 'Whether responses are stored with names'),
            'imageurl' => new external_value(PARAM_URL, 'Address of the folder with the images of questions'),
            'maximagebytes' => new external_value(PARAM_INT, 'Largest image that can be uploaded'),
            ...self::status_fields(),
        ]);
    }
}
