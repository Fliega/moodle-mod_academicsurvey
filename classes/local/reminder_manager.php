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

namespace mod_academicsurvey\local;

use mod_academicsurvey\task\send_reminder;

/**
 * Reminds people who have not answered before a survey closes.
 *
 * Everybody gets one reminder. Moving the end of the survey starts it again.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class reminder_manager {
    /**
     * Start the reminders of all surveys that close soon.
     *
     * @return int Number of people.
     */
    public static function queue_due(): int {
        global $DB;
        $select = 'remindbefore > 0 AND timereminded = 0 AND active_version_id > 0
            AND timeopen <= :now1 AND timeclose > :now2 AND timeclose - remindbefore <= :now3';
        $now = \core\di::get(\core\clock::class)->time();
        $count = 0;
        $due = $DB->get_fieldset_select('academicsurvey', 'id', $select, ['now1' => $now, 'now2' => $now, 'now3' => $now]);
        foreach ($due as $id) {
            $cm = get_coursemodule_from_instance('academicsurvey', $id);
            // A hidden survey gets its reminder once it is visible.
            if (!$cm || !$cm->visible || !$DB->get_field('course', 'visible', ['id' => $cm->course])) {
                continue;
            }
            $transaction = $DB->start_delegated_transaction();
            $DB->set_field('academicsurvey', 'timereminded', $now, ['id' => $id]);
            foreach (self::recipients(survey::from_cmid((int) $cm->id)) as $userid) {
                $task = new send_reminder();
                $task->set_component('mod_academicsurvey');
                $task->set_userid($userid);
                $task->set_custom_data(['cmid' => (int) $cm->id]);
                \core\task\manager::queue_adhoc_task($task);
                $count++;
            }
            $transaction->allow_commit();
        }
        return $count;
    }

    /**
     * People who should answer and have not.
     *
     * @param survey $survey The survey.
     * @return int[]
     */
    public static function recipients(survey $survey): array {
        global $DB;
        if ((new quotas($survey->record))->has_closed()) {
            return [];
        }
        $users = get_enrolled_users($survey->context, 'mod/academicsurvey:submit', 0, 'u.id', 'u.id', 0, 0, true);
        // Staff can often answer as well, but the survey is not meant for them.
        $staff = get_enrolled_users($survey->context, 'mod/academicsurvey:viewreports', 0, 'u.id', 'u.id');
        $conditions = ['academicsurveyid' => $survey->id()];
        $done = $DB->get_records_menu('academicsurvey_participants', $conditions, '', 'userid, submissions');
        $users = array_diff_key($users, $staff, array_filter($done));
        return array_map(intval(...), array_keys((new \core_availability\info_module($survey->cm))->filter_user_list($users)));
    }

    /**
     * Remind a person, unless there is no reason any more.
     *
     * @param survey $survey The survey.
     * @param \stdClass $user Record of the user.
     */
    public static function remind(survey $survey, \stdClass $user): void {
        $userid = (int) $user->id;
        if ($survey->state_for($userid) !== survey_state::READY || responses::submissions($survey->id(), $userid) > 0) {
            return;
        }
        // Since the task was made, the survey can have been hidden, or the person can have left the course.
        $cm = get_fast_modinfo($survey->cm->get_course(), $userid)->get_cm($survey->cm->id);
        if (!$cm->uservisible || !is_enrolled($survey->context, $userid, '', true)) {
            return;
        }
        notifier::send($survey, 'reminder', $user, static function () use ($survey, $user): array {
            $end = userdate((int) $survey->record->timeclose, '', \core_date::get_user_timezone($user));
            $a = notifier::names($survey) + ['end' => $end];
            return [
                get_string('message:reminder_subject', 'mod_academicsurvey', $a),
                get_string('message:reminder', 'mod_academicsurvey', $a),
            ];
        });
    }
}
