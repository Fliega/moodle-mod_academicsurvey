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
 * Backup task of the Academic Survey activity.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/academicsurvey/backup/moodle2/backup_academicsurvey_stepslib.php');

/**
 * Backs up one survey.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_academicsurvey_activity_task extends backup_activity_task {
    /**
     * There are no settings of its own.
     */
    protected function define_my_settings() {
    }

    /**
     * One file holds everything.
     */
    protected function define_my_steps() {
        $this->add_step(new backup_academicsurvey_activity_structure_step('academicsurvey_structure', 'academicsurvey.xml'));
    }

    /**
     * Replace links to surveys, so they can be adapted when they are restored.
     *
     * @param string $content HTML.
     * @return string
     */
    public static function encode_content_links($content) {
        global $CFG;
        $base = preg_quote($CFG->wwwroot . '/mod/academicsurvey/', '~');
        $content = preg_replace('~' . $base . 'index\.php\?id=([0-9]+)~', '$@ACADEMICSURVEYINDEX*$1@$', $content);
        return preg_replace('~' . $base . 'view\.php\?id=([0-9]+)~', '$@ACADEMICSURVEYVIEWBYID*$1@$', $content);
    }
}
