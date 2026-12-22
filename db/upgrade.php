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
 * Upgrade steps of the Academic Survey activity.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin.
 *
 * @param int $oldversion Installed version.
 * @return bool True on success.
 */
function xmldb_academicsurvey_upgrade($oldversion): bool {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026122202) {
        $table = new xmldb_table('academicsurvey_responses');
        $field = new xmldb_field('timesubmitted', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timemodified');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
            $DB->execute("UPDATE {academicsurvey_responses} SET timesubmitted = timemodified WHERE status = 'completed'");
        }

        // Numbers can have up to 16 digits before the point.
        $table = new xmldb_table('academicsurvey_ans_items');
        $field = new xmldb_field('numeric_val', XMLDB_TYPE_NUMBER, '20, 4', null, null, null, null, 'option_key');
        $dbman->change_field_precision($table, $field);

        upgrade_mod_savepoint(true, 2026122202, 'academicsurvey');
    }

    return true;
}
