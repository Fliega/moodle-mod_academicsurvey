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
 * Shows a survey.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_academicsurvey\local\survey;
use mod_academicsurvey\output\frontend;
use mod_academicsurvey\output\view_page;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/completionlib.php');

$survey = survey::from_cmid(required_param('id', PARAM_INT));
$course = $survey->cm->get_course();
require_login($course, true, $survey->cm);

$PAGE->set_url('/mod/academicsurvey/view.php', ['id' => $survey->cm->id]);
$PAGE->set_title($course->shortname . ': ' . $survey->cm->get_formatted_name());
$PAGE->set_heading(format_string($course->fullname, true, ['context' => context_course::instance($course->id)]));
$PAGE->set_activity_record($survey->record);

$event = \mod_academicsurvey\event\course_module_viewed::create([
    'context' => $survey->context,
    'objectid' => $survey->id(),
]);
$event->add_record_snapshot('course', $course);
$event->add_record_snapshot('academicsurvey', $survey->record);
$event->trigger();
(new completion_info($course))->set_module_viewed($survey->cm);

$editing = optional_param('edit', false, PARAM_BOOL);
$done = optional_param('done', false, PARAM_BOOL);
$page = new view_page($survey, (int) $USER->id, $editing, $done);
// The script and the stylesheet have to be known before the header, when $OUTPUT is not a real renderer yet.
$data = $page->export_for_template($PAGE->get_renderer('core'));
if ($data['ready']) {
    $PAGE->requires->css(frontend::url('academicsurvey.css'));
    $PAGE->requires->js_call_amd('mod_academicsurvey/boot', 'init', [frontend::url('academicsurvey.js')->out(false)]);
}
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_academicsurvey/view', $data);
echo $OUTPUT->footer();
