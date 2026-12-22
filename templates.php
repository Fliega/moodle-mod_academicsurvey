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
 * Lists the templates of the site.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_academicsurvey\local\template_bank;
use mod_academicsurvey\output\pages;
use mod_academicsurvey\output\template_list;

require(__DIR__ . '/../../config.php');

$id = optional_param('id', 0, PARAM_INT);
require_login(null, false);
$context = context_system::instance();
$canmanage = has_capability('mod/academicsurvey:managetemplates', $context);
$canreport = has_capability('mod/academicsurvey:viewglobalreports', $context);
if (!$canmanage && !$canreport) {
    require_capability('mod/academicsurvey:managetemplates', $context);
}

$url = new moodle_url('/mod/academicsurvey/templates.php');
pages::start_site('templates.php', [], get_string('templates:site', 'mod_academicsurvey'));

if ($id && optional_param('delete', false, PARAM_BOOL)) {
    require_capability('mod/academicsurvey:managetemplates', $context);
    $template = template_bank::get(['id' => $id]);
    if (optional_param('confirm', false, PARAM_BOOL)) {
        require_sesskey();
        template_bank::delete($template, (int) $USER->id);
        redirect($url, get_string('template:deleted', 'mod_academicsurvey'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('template:deleteconfirm', 'mod_academicsurvey', s($template->title)),
        new moodle_url($url, ['id' => $id, 'delete' => 1, 'confirm' => 1]),
        $url
    );
    echo $OUTPUT->footer();
    exit;
}

echo $OUTPUT->header();
echo html_writer::tag('p', get_string('templates:intro', 'mod_academicsurvey'));
$list = new template_list($canmanage, $canreport);
echo $OUTPUT->render_from_template('mod_academicsurvey/template_list', $list->export_for_template($OUTPUT));
echo $OUTPUT->footer();
