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
 * Changes title, category and lock of a template.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_academicsurvey\form\template_form;
use mod_academicsurvey\local\template_bank;
use mod_academicsurvey\output\pages;

require(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
require_login(null, false);
require_capability('mod/academicsurvey:managetemplates', context_system::instance());
$template = template_bank::get(['id' => $id]);
$title = get_string('template:edit', 'mod_academicsurvey');
pages::start_site('edittemplate.php', ['id' => $id], $title);

$url = new moodle_url('/mod/academicsurvey/templates.php');
$frozen = !$template->is_locked && template_bank::is_used($template);
// Without the address, Moodle would come back to this page without its parameters when somebody had to log in again.
$form = new template_form($PAGE->url->out(false), ['frozen' => $frozen]);
$form->set_data($template);
if ($form->is_cancelled()) {
    redirect($url);
}
$data = $form->get_data();
if ($data) {
    template_bank::update($template, $data, (int) $USER->id);
    redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
$form->display();
echo $OUTPUT->footer();
