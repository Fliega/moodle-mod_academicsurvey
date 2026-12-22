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
use mod_academicsurvey\local\anonymity;
use mod_academicsurvey\local\browser_definition;
use mod_academicsurvey\local\builder;
use mod_academicsurvey\local\draft_mode;
use mod_academicsurvey\local\person_context;
use mod_academicsurvey\local\persona;
use mod_academicsurvey\local\schema\definition;
use mod_academicsurvey\local\schema\validator;
use mod_academicsurvey\local\translations;

/**
 * Service that prepares questions for a test, as somebody with a certain role and group would get them. Stores nothing.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class preview_version extends builder_service {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'ID of the course module'),
            'survey' => new external_value(PARAM_RAW, 'Questions, as JSON'),
            'roleid' => new external_value(PARAM_INT, 'Role, 0 for none'),
            'groupid' => new external_value(PARAM_INT, 'Group, 0 for none'),
            'params' => respondent_parameters::url_parameters(),
        ]);
    }

    /**
     * Prepare the questions.
     *
     * @param int $cmid ID of the course module.
     * @param string $survey Questions, as JSON.
     * @param int $roleid Role, 0 for none.
     * @param int $groupid Group, 0 for none.
     * @param array[] $params Parameters in the address of the page.
     * @return array
     * @throws \moodle_exception If the questions cannot be read.
     */
    public static function execute(int $cmid, string $survey, int $roleid, int $groupid, array $params = []): array {
        global $USER;
        $args = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'survey' => $survey,
            'roleid' => $roleid,
            'groupid' => $groupid,
            'params' => $params,
        ]);
        $activity = self::open($args['cmid']);
        foreach (validator::check($args['survey'], $activity->anonymity()) as $problem) {
            if ($problem->blocksdraft) {
                throw new \moodle_exception('error:previewproblems', 'mod_academicsurvey');
            }
        }
        $definition = definition::from_json($args['survey']);
        $persona = persona::create($activity, $args['roleid'], $args['groupid']);
        $person = new person_context($activity, (int) $USER->id, $persona);
        // As far as the translations fit the unsaved questions.
        $version = (int) (new builder($activity))->version()?->id;
        $data = browser_definition::export(translations::localize($definition, $version), $activity);
        return get_bootstrap_data::encode([
            'versionid' => 0,
            'survey' => $data,
            'context' => $person->placeholders(new definition($data)),
            'hidden' => $person->hidden($definition, array_column($args['params'], 'value', 'name')),
            'answers' => [],
            'pageid' => '',
            'duration' => 0,
            'drafts' => draft_mode::NONE->value,
            'anonymous' => $activity->anonymity() === anonymity::STRICT,
            'seed' => random_int(0, 0xfffffff),
        ]);
    }

    /**
     * Result, the same as for respondents.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return get_bootstrap_data::execute_returns();
    }
}
