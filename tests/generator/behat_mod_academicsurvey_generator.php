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

/**
 * Behat data generator of the Academic Survey activity.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_academicsurvey_generator extends behat_generator_base {
    #[\Override]
    protected function get_creatable_entities(): array {
        return [
            'versions' => [
                'singular' => 'version',
                'datagenerator' => 'published_version',
                // As "questions", the name of a file in tests/fixtures is possible.
                'required' => ['survey'],
                'switchids' => ['survey' => 'surveyid'],
            ],
            'responses' => [
                'singular' => 'response',
                'datagenerator' => 'survey_submission',
                // The answers are JSON.
                'required' => ['survey', 'user', 'answers'],
                'switchids' => ['survey' => 'surveyid', 'user' => 'userid'],
            ],
        ];
    }

    /**
     * ID of a survey.
     *
     * @param string $name Name of the survey.
     * @return int
     */
    protected function get_survey_id(string $name): int {
        global $DB;
        return (int) $DB->get_field('academicsurvey', 'id', ['name' => $name], MUST_EXIST);
    }
}
