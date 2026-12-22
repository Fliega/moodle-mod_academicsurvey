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
 * Translates the texts of a survey.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_academicsurvey\local\survey;
use mod_academicsurvey\local\translations;
use mod_academicsurvey\output\pages;
use mod_academicsurvey\output\translate_page;

require(__DIR__ . '/../../config.php');

$survey = survey::from_cmid(required_param('id', PARAM_INT));
// Codes of languages that are not installed become empty.
$lang = optional_param('lang', '', PARAM_LANG);
require_login($survey->cm->get_course(), false, $survey->cm);
require_capability('mod/academicsurvey:build', $survey->context);
$title = get_string('translations', 'mod_academicsurvey');
pages::start_survey($survey, 'translate.php', $lang === '' ? [] : ['lang' => $lang], $title);

$translations = new translations($survey);
$values = [];
$errors = [];
if ($lang !== '' && optional_param('save', false, PARAM_BOOL)) {
    require_sesskey();
    // PHP silently drops fields if there are too many. This one is the last.
    if (!optional_param('complete', false, PARAM_BOOL)) {
        throw new moodle_exception('error:manyfields', 'mod_academicsurvey');
    }
    $values = optional_param_array('texts', [], PARAM_RAW);
    $errors = $translations->save($lang, $values, (int) $USER->id);
    if (!$errors) {
        $url = new moodle_url('/mod/academicsurvey/translate.php', ['id' => $survey->cm->id]);
        redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title, 3);
$page = new translate_page($survey, $translations, $lang, $values, $errors);
echo $OUTPUT->render_from_template('mod_academicsurvey/translate', $page->export_for_template($OUTPUT));
echo $OUTPUT->footer();
