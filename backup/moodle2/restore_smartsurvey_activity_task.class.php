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
 * Restore task of the SmartSurvey activity.
 *
 * @package    mod_smartsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/smartsurvey/backup/moodle2/restore_smartsurvey_stepslib.php');

/**
 * Restores one survey.
 *
 * @package    mod_smartsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_smartsurvey_activity_task extends restore_activity_task {
    /**
     * There are no settings of its own.
     */
    protected function define_my_settings() {
    }

    /**
     * One file holds everything.
     */
    protected function define_my_steps() {
        $this->add_step(new restore_smartsurvey_activity_structure_step('smartsurvey_structure', 'smartsurvey.xml'));
    }

    /**
     * Texts that can contain links.
     *
     * @return restore_decode_content[]
     */
    public static function define_decode_contents() {
        return [new restore_decode_content('smartsurvey', ['intro'], 'smartsurvey')];
    }

    /**
     * How links are adapted.
     *
     * @return restore_decode_rule[]
     */
    public static function define_decode_rules() {
        return [
            new restore_decode_rule('SMARTSURVEYVIEWBYID', '/mod/smartsurvey/view.php?id=$1', 'course_module'),
            new restore_decode_rule('SMARTSURVEYINDEX', '/mod/smartsurvey/index.php?id=$1', 'course'),
        ];
    }

    /**
     * There are no entries in the old log table.
     *
     * @return restore_log_rule[]
     */
    public static function define_restore_log_rules() {
        return [];
    }
}
