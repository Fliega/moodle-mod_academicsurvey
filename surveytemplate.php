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
 * Starts a survey from a template, or makes a template from its questions.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_academicsurvey\form\template_form;
use mod_academicsurvey\local\builder;
use mod_academicsurvey\local\survey;
use mod_academicsurvey\local\template_bank;
use mod_academicsurvey\output\pages;
use mod_academicsurvey\output\template_list;

require(__DIR__ . '/../../config.php');

$survey = survey::from_cmid(required_param('id', PARAM_INT));
require_login($survey->cm->get_course(), false, $survey->cm);
require_capability('mod/academicsurvey:build', $survey->context);
$canmanage = has_capability('mod/academicsurvey:managetemplates', context_system::instance());
$title = get_string('templates', 'mod_academicsurvey');
pages::start_survey($survey, 'surveytemplate.php', [], $title);

$ispossible = template_bank::is_possible($survey);
$use = optional_param('use', 0, PARAM_INT);
if ($use) {
    require_sesskey();
    template_bank::apply(template_bank::get(['id' => $use]), $survey, (int) $USER->id);
    $url = new moodle_url('/mod/academicsurvey/build.php', ['id' => $survey->cm->id]);
    redirect($url, get_string('template:used', 'mod_academicsurvey'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$hasquestions = (bool) (new builder($survey))->version();
$form = null;
if ($canmanage && $hasquestions) {
    // Without the address, Moodle would come back to this page without its parameters when somebody had to log in again.
    $options = ['cancel' => false, 'submit' => get_string('template:save', 'mod_academicsurvey')];
    $form = new template_form($PAGE->url->out(false), $options);
    $form->set_data(['id' => $survey->cm->id, 'title' => $survey->record->name]);
    $data = $form->get_data();
    if ($data) {
        $list = new moodle_url('/mod/academicsurvey/templates.php');
        try {
            template_bank::create($survey, $data, (int) $USER->id);
            redirect($list, get_string('template:created', 'mod_academicsurvey'), null, \core\output\notification::NOTIFY_SUCCESS);
        } catch (moodle_exception $exception) {
            if ($exception->errorcode !== 'error:templateproblems') {
                throw $exception;
            }
            \core\notification::error($exception->getMessage());
        }
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('template:start', 'mod_academicsurvey'), 3);
if ($ispossible) {
    $name = $hasquestions ? 'template:startreplace' : 'template:startintro';
    echo html_writer::tag('p', get_string($name, 'mod_academicsurvey'));
    $list = new template_list(false, false, (int) $survey->cm->id);
    echo $OUTPUT->render_from_template('mod_academicsurvey/template_list', $list->export_for_template($OUTPUT));
} else {
    echo html_writer::tag('p', get_string('error:templatelate', 'mod_academicsurvey'));
}
if ($form) {
    echo $OUTPUT->heading(get_string('template:make', 'mod_academicsurvey'), 3);
    echo html_writer::tag('p', get_string('template:makeintro', 'mod_academicsurvey'));
    $form->display();
}
if ($canmanage) {
    $url = new moodle_url('/mod/academicsurvey/templates.php');
    echo html_writer::tag('p', html_writer::link($url, get_string('templates:site', 'mod_academicsurvey')));
}
echo $OUTPUT->footer();
