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

    if ($oldversion < 2026122207) {
        $fields = [
            'academicsurvey' => [
                new xmldb_field('remindbefore', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timeclose'),
                new xmldb_field('timereminded', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'remindbefore'),
            ],
            'academicsurvey_quotas' => [
                new xmldb_field('page_id', XMLDB_TYPE_CHAR, '64', null, null, null, null, 'action_on_full'),
            ],
            'academicsurvey_responses' => [
                new xmldb_field('counted_quotas', XMLDB_TYPE_TEXT, null, null, null, null, null, 'timesubmitted'),
                new xmldb_field('awaits_digest', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'counted_quotas'),
            ],
        ];
        foreach ($fields as $name => $list) {
            $table = new xmldb_table($name);
            foreach ($list as $field) {
                if (!$dbman->field_exists($table, $field)) {
                    $dbman->add_field($table, $field);
                }
            }
        }
        $table = new xmldb_table('academicsurvey_responses');
        $index = new xmldb_index('awaits_digest', XMLDB_INDEX_NOTUNIQUE, ['awaits_digest']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Dates of existing surveys appear in the calendar.
        $task = new \core\task\refresh_mod_calendar_events_task();
        $task->set_custom_data(['plugins' => ['academicsurvey']]);
        \core\task\manager::queue_adhoc_task($task, true);

        upgrade_mod_savepoint(true, 2026122207, 'academicsurvey');
    }

    if ($oldversion < 2026122208) {
        $table = new xmldb_table('academicsurvey_templates');
        $field = new xmldb_field('translations_json', XMLDB_TYPE_TEXT, null, null, null, null, null, 'schema_json');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026122208, 'academicsurvey');
    }

    return true;
}
