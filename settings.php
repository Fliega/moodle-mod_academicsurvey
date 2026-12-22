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
 * Settings of the site for the Academic Survey activity.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$ADMIN->add('courses', new admin_externalpage(
    'mod_academicsurvey_templates',
    new lang_string('templates:site', 'mod_academicsurvey'),
    new moodle_url('/mod/academicsurvey/templates.php'),
    'mod/academicsurvey:managetemplates'
));

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_configcheckbox(
        'mod_academicsurvey/webhooks',
        new lang_string('webhooks', 'mod_academicsurvey'),
        new lang_string('webhooks_desc', 'mod_academicsurvey'),
        0
    ));
    $settings->add(new admin_setting_configtextarea(
        'mod_academicsurvey/webhookhosts',
        new lang_string('webhookhosts', 'mod_academicsurvey'),
        new lang_string('webhookhosts_desc', 'mod_academicsurvey'),
        '',
        PARAM_RAW_TRIMMED,
        60,
        4
    ));
    $settings->hide_if('mod_academicsurvey/webhookhosts', 'mod_academicsurvey/webhooks');
}
