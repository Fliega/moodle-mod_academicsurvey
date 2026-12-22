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
 * Shows what has changed between surveys that the same people have answered.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_academicsurvey\event\report_viewed;
use mod_academicsurvey\local\report\panel;
use mod_academicsurvey\local\survey;
use mod_academicsurvey\output\pages;
use mod_academicsurvey\output\panel_page;

require(__DIR__ . '/../../config.php');

$survey = survey::from_cmid(required_param('id', PARAM_INT));
$from = optional_param('from', 0, PARAM_INT);
$to = optional_param('to', 0, PARAM_INT);
require_login($survey->cm->get_course(), false, $survey->cm);
require_capability('mod/academicsurvey:viewreports', $survey->context);
$title = get_string('panel:title', 'mod_academicsurvey');
pages::start_survey($survey, 'panel.php', array_filter(['from' => $from, 'to' => $to]), $title);
report_viewed::create(['context' => $survey->context, 'objectid' => $survey->id()])->trigger();

// Two surveys with thousands of responses need more than a page usually does.
raise_memory_limit(MEMORY_EXTRA);
$page = new panel_page($survey, (new panel($survey))->surveys(), $from, $to);
echo $OUTPUT->header();
echo $OUTPUT->heading($title, 3);
echo $OUTPUT->render_from_template('mod_academicsurvey/panel', $page->export_for_template($OUTPUT));
echo $OUTPUT->footer();
