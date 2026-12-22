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
 * Compares the surveys of a template across courses.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_academicsurvey\event\template_report_viewed;
use mod_academicsurvey\local\report\benchmark;
use mod_academicsurvey\local\template_bank;
use mod_academicsurvey\output\pages;
use mod_academicsurvey\output\template_report;

require(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
$item = optional_param('item', '', PARAM_RAW);
require_login(null, false);
$context = context_system::instance();
require_capability('mod/academicsurvey:viewglobalreports', $context);
$template = template_bank::get(['id' => $id]);
$benchmark = new benchmark($template);
$item = isset($benchmark->items[$item]) ? $item : '';
$title = get_string('benchmark:title', 'mod_academicsurvey', $template->title);
pages::start_site('templatereport.php', ['id' => $id] + ($item === '' ? [] : ['item' => $item]), $title);
template_report_viewed::create(['context' => $context, 'objectid' => $id])->trigger();

echo $OUTPUT->header();
echo $OUTPUT->heading(s($title));
$report = new template_report($template, $benchmark, $item);
echo $OUTPUT->render_from_template('mod_academicsurvey/template_report', $report->export_for_template($OUTPUT));
echo $OUTPUT->footer();
