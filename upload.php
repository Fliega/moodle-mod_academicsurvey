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
 * Takes a file: an answer of a respondent, or an image for a question.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_academicsurvey\local\attempt;
use mod_academicsurvey\local\images;
use mod_academicsurvey\local\survey;

define('AJAX_SCRIPT', true);

require(__DIR__ . '/../../config.php');

$survey = survey::from_cmid(required_param('id', PARAM_INT));
// The key comes first: when the login has ended, the page then knows that this is the reason, and not a missing right.
require_sesskey();
require_login($survey->cm->get_course(), false, $survey->cm, false, true);

$file = $_FILES['file'] ?? null;
if (!is_array($file) || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
    throw new moodle_exception('error:upload', 'mod_academicsurvey');
}

$question = optional_param('question', '', PARAM_ALPHANUMEXT);
if ($question === '') {
    require_capability('mod/academicsurvey:build', $survey->context);
    $name = (new images($survey))->receive($file['tmp_name']);
} else {
    require_capability('mod/academicsurvey:submit', $survey->context);
    $versionid = required_param('versionid', PARAM_INT);
    $editing = required_param('editing', PARAM_BOOL);
    $upload = static fn(attempt $attempt): string => $attempt->upload($versionid, $question, $file['tmp_name'], $file['name']);
    $name = attempt::run($survey, (int) $USER->id, $editing, $upload);
}

echo $OUTPUT->header();
echo json_encode(['name' => $name], JSON_THROW_ON_ERROR);
