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
 * Shows the results of a survey.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_academicsurvey\local\survey;
use mod_academicsurvey\output\frontend;

require(__DIR__ . '/../../config.php');

$survey = survey::from_cmid(required_param('id', PARAM_INT));
$course = $survey->cm->get_course();
require_login($course, false, $survey->cm);
require_capability('mod/academicsurvey:viewreports', $survey->context);

\mod_academicsurvey\event\report_viewed::create([
    'context' => $survey->context,
    'objectid' => $survey->id(),
])->trigger();

$title = get_string('results', 'mod_academicsurvey');
$PAGE->set_url('/mod/academicsurvey/report.php', ['id' => $survey->cm->id]);
$PAGE->set_title($course->shortname . ': ' . $survey->cm->get_formatted_name() . ': ' . $title);
$PAGE->set_heading(format_string($course->fullname, true, ['context' => context_course::instance($course->id)]));
$PAGE->set_activity_record($survey->record);
// The description and the completion of the activity would only take space.
$PAGE->activityheader->set_attrs(['description' => '', 'hidecompletion' => true]);
$PAGE->requires->css(frontend::url('academicsurvey.css'));
$PAGE->requires->js_call_amd('mod_academicsurvey/boot', 'report', [frontend::url('report.js')->out(false)]);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_academicsurvey/report', ['cmid' => (int) $survey->cm->id]);
echo $OUTPUT->footer();
