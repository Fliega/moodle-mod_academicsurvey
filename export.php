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
 * Sends a file with the results of a survey.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_academicsurvey\event\report_exported;
use mod_academicsurvey\local\export\content;
use mod_academicsurvey\local\export\format;
use mod_academicsurvey\local\export\values;
use mod_academicsurvey\local\export_builder;
use mod_academicsurvey\local\report\filter;
use mod_academicsurvey\local\survey;

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');

$survey = survey::from_cmid(required_param('id', PARAM_INT));
$format = format::tryFrom(optional_param('format', '', PARAM_ALPHA));
$values = values::tryFrom(optional_param('values', values::LABELS->value, PARAM_ALPHA));
$content = content::tryFrom(optional_param('content', content::RESPONSES->value, PARAM_ALPHA));

$PAGE->set_url('/mod/academicsurvey/report.php', ['id' => $survey->cm->id]);
require_login($survey->cm->get_course(), false, $survey->cm);
require_capability('mod/academicsurvey:viewreports', $survey->context);
if (data_submitted() === false) {
    // Somebody had to log in again, and what they have chosen is gone.
    redirect($PAGE->url);
}
require_sesskey();
if (!$format || !$values || !$content) {
    throw new invalid_parameter_exception('This kind of export does not exist.');
}
$filter = new filter(
    optional_param('quality', '', PARAM_ALPHA),
    optional_param('group', 0, PARAM_INT),
    optional_param('cohort', 0, PARAM_INT),
    optional_param('from', 0, PARAM_INT),
    optional_param('until', 0, PARAM_INT)
);

// Large surveys take a while. Other pages of the same person must not wait for that.
\core\session\manager::write_close();
core_php_time_limit::raise();
raise_memory_limit(MEMORY_EXTRA);

$builder = new export_builder($survey, $filter);
$path = $builder->create($format, $values, $content);
report_exported::create_for($survey, $format, $content)->trigger();
send_temp_file($path, $builder->filename($format, $content));
