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
 * Makes surveys from a template in many courses.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_academicsurvey\form\deploy_form;
use mod_academicsurvey\local\deployer;
use mod_academicsurvey\local\deployment;
use mod_academicsurvey\local\template_bank;
use mod_academicsurvey\output\pages;

require(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
require_login(null, false);
require_capability('mod/academicsurvey:managetemplates', context_system::instance());
$template = template_bank::get(['id' => $id]);
$title = get_string('deploy:title', 'mod_academicsurvey', $template->title);
pages::start_site('deploy.php', ['id' => $id], $title);

$url = new moodle_url('/mod/academicsurvey/templates.php');
// Without the address, Moodle would come back to this page without its parameters when somebody had to log in again.
$form = new deploy_form($PAGE->url->out(false), ['template' => $template]);
if ($form->is_cancelled()) {
    redirect($url);
}
$data = $form->get_data();
if ($data) {
    $deployment = new deployment(
        $id,
        trim($data->name),
        $data->mode,
        (int) $data->smallest,
        (int) $data->timeopen,
        (int) $data->timeclose,
        (bool) $data->visible,
        (bool) $data->publish,
        !empty($data->linked),
        (bool) $data->again
    );
    $result = array_count_values(deployer::queue($deployment, deploy_form::courses($data), (int) $USER->id));
    foreach ([deployer::EXISTS, deployer::FORBIDDEN] as $status) {
        if (isset($result[$status])) {
            $text = get_string("deploy:$status", 'mod_academicsurvey', $result[$status]);
            \core\notification::add($text, \core\output\notification::NOTIFY_INFO);
        }
    }
    $queued = $result[deployer::QUEUED] ?? 0;
    $type = $queued ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_WARNING;
    redirect($url, get_string('deploy:queued', 'mod_academicsurvey', $queued), null, $type);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(s($title));
echo html_writer::tag('p', get_string('deploy:intro', 'mod_academicsurvey'));
$form->display();
echo $OUTPUT->footer();
