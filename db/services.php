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
 * Services of the Academic Survey activity.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'mod_academicsurvey_get_builder_data' => [
        'classname' => 'mod_academicsurvey\external\get_builder_data',
        'description' => 'Loads the questions for editing.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/academicsurvey:build',
    ],
    'mod_academicsurvey_save_version' => [
        'classname' => 'mod_academicsurvey\external\save_version',
        'description' => 'Saves the draft of the questions, or publishes it.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/academicsurvey:build',
    ],
    'mod_academicsurvey_preview_version' => [
        'classname' => 'mod_academicsurvey\external\preview_version',
        'description' => 'Prepares questions for a test without storing anything.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/academicsurvey:build',
    ],
    'mod_academicsurvey_get_bootstrap_data' => [
        'classname' => 'mod_academicsurvey\external\get_bootstrap_data',
        'description' => 'Loads the questions and what the person has answered so far.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/academicsurvey:submit',
    ],
    'mod_academicsurvey_save_draft' => [
        'classname' => 'mod_academicsurvey\external\save_draft',
        'description' => 'Saves unfinished answers.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/academicsurvey:submit',
    ],
    'mod_academicsurvey_submit_response' => [
        'classname' => 'mod_academicsurvey\external\submit_response',
        'description' => 'Submits a response, or changes a submitted one.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/academicsurvey:submit',
    ],
    'mod_academicsurvey_get_analytics' => [
        'classname' => 'mod_academicsurvey\external\get_analytics',
        'description' => 'Loads the results of all questions.',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'mod/academicsurvey:viewreports',
    ],
    'mod_academicsurvey_get_crosstab' => [
        'classname' => 'mod_academicsurvey\external\get_crosstab',
        'description' => 'Compares the answers of groups.',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'mod/academicsurvey:viewreports',
    ],
    'mod_academicsurvey_get_comments' => [
        'classname' => 'mod_academicsurvey\external\get_comments',
        'description' => 'Loads texts and files that people have sent.',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'mod/academicsurvey:viewreports',
    ],
    'mod_academicsurvey_tag_text_response' => [
        'classname' => 'mod_academicsurvey\external\tag_text_response',
        'description' => 'Changes the tags of a text.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/academicsurvey:viewreports',
    ],
    'mod_academicsurvey_bulk_deploy' => [
        'classname' => 'mod_academicsurvey\external\bulk_deploy',
        'description' => 'Makes surveys from a template in several courses.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/academicsurvey:managetemplates',
    ],
];
