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
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_academicsurvey\local\deployer;
use mod_academicsurvey\local\deployment;
use mod_academicsurvey\local\template_bank;

/**
 * Service that makes surveys from a template in several courses.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class bulk_deploy extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'template' => new external_value(PARAM_ALPHANUMEXT, 'UUID of the template'),
            'courseids' => new external_multiple_structure(new external_value(PARAM_INT, 'ID of a course')),
            'name' => new external_value(PARAM_TEXT, 'Name of the surveys'),
            'mode' => new external_value(PARAM_ALPHAEXT, 'identified, pseudonymous or strict_anonymous'),
            'smallest' => new external_value(PARAM_INT, 'Smallest group in reports', VALUE_DEFAULT, 5),
            'timeopen' => new external_value(PARAM_INT, 'When the surveys open, 0 for at once', VALUE_DEFAULT, 0),
            'timeclose' => new external_value(PARAM_INT, 'When the surveys close, 0 for never', VALUE_DEFAULT, 0),
            'visible' => new external_value(PARAM_BOOL, 'Whether students see the surveys', VALUE_DEFAULT, true),
            'publish' => new external_value(PARAM_BOOL, 'Whether to publish the questions', VALUE_DEFAULT, true),
            'linked' => new external_value(PARAM_BOOL, 'Whether to link them for comparing the same people', VALUE_DEFAULT, false),
            'again' => new external_value(PARAM_BOOL, 'Whether courses can get another survey', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Prepare the surveys. Cron makes them.
     *
     * @param string $template UUID of the template.
     * @param int[] $courseids IDs of the courses.
     * @param string $name Name of the surveys.
     * @param string $mode Privacy mode.
     * @param int $smallest Smallest group in reports.
     * @param int $timeopen When the surveys open.
     * @param int $timeclose When the surveys close.
     * @param bool $visible Whether students see the surveys.
     * @param bool $publish Whether to publish the questions.
     * @param bool $linked Whether to link them for comparing the same people.
     * @param bool $again Whether courses can get another survey.
     * @return array[]
     */
    public static function execute(
        string $template,
        array $courseids,
        string $name,
        string $mode,
        int $smallest = 5,
        int $timeopen = 0,
        int $timeclose = 0,
        bool $visible = true,
        bool $publish = true,
        bool $linked = false,
        bool $again = false
    ): array {
        global $USER;
        $names = array_keys(self::execute_parameters()->keys);
        $args = self::validate_parameters(self::execute_parameters(), array_combine($names, [
            $template, $courseids, $name, $mode, $smallest, $timeopen, $timeclose, $visible, $publish, $linked, $again,
        ]));
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('mod/academicsurvey:managetemplates', $context);
        $templateid = (int) template_bank::get(['uuid' => $args['template']])->id;
        $courseids = $args['courseids'];
        unset($args['template'], $args['courseids']);
        $result = deployer::queue(new deployment(...['templateid' => $templateid] + $args), $courseids, (int) $USER->id);
        return array_map(
            static fn(int $courseid, string $status): array => ['courseid' => $courseid, 'status' => $status],
            array_keys($result),
            $result
        );
    }

    /**
     * Result.
     *
     * @return external_multiple_structure
     */
    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'courseid' => new external_value(PARAM_INT, 'ID of the course'),
            'status' => new external_value(PARAM_ALPHA, 'queued, forbidden or exists'),
        ]));
    }
}
