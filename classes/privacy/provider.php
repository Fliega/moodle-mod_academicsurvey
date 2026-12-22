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

namespace mod_academicsurvey\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_academicsurvey\local\anonymity;
use mod_academicsurvey\local\quotas;
use mod_academicsurvey\local\respondent;
use mod_academicsurvey\local\responses;
use mod_academicsurvey\local\uploads;

/**
 * Privacy API of the Academic Survey activity.
 *
 * Responses of pseudonymous surveys are found by computing the key of the person again. Responses of strictly anonymous
 * surveys cannot be found; only the fact that the person took part is exported and deleted.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $tables = [
            'academicsurvey_responses' => [
                'userid', 'respondent_hash', 'answers_json', 'duration_sec', 'quality_flags', 'timecreated', 'timemodified',
                'timesubmitted', 'counted_quotas',
            ],
            'academicsurvey_ans_items' => ['question_key', 'option_key', 'numeric_val', 'text_val', 'tags_json', 'submitted_at'],
            'academicsurvey_participants' => ['userid', 'submissions'],
            'academicsurvey_versions' => ['created_by', 'timecreated'],
            'academicsurvey_templates' => ['owner_userid', 'title', 'timecreated', 'timemodified'],
        ];
        foreach ($tables as $table => $fields) {
            $prefix = "privacy:metadata:$table";
            $texts = array_map(fn(string $field): string => "$prefix:$field", $fields);
            $collection->add_database_table($table, array_combine($fields, $texts), $prefix);
        }
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:core_files');
        $collection->add_subsystem_link('core_grades', [], 'privacy:metadata:core_grades');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
        $collection->add_external_location_link('webhook', [
            'response' => 'privacy:metadata:webhook:response',
            'answers' => 'privacy:metadata:webhook:answers',
            'timesubmitted' => 'privacy:metadata:webhook:timesubmitted',
        ], 'privacy:metadata:webhook');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $list = new contextlist();
        $from = "SELECT ctx.id
                   FROM {context} ctx
                   JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :level
                   JOIN {modules} m ON m.id = cm.module AND m.name = 'academicsurvey'";
        $params = ['level' => CONTEXT_MODULE, 'userid' => $userid];
        $sources = [
            'academicsurvey_participants' => 'userid',
            'academicsurvey_responses' => 'userid',
            'academicsurvey_versions' => 'created_by',
        ];
        foreach ($sources as $table => $field) {
            $list->add_from_sql("$from JOIN {{$table}} t ON t.academicsurveyid = cm.instance WHERE t.$field = :userid", $params);
        }
        foreach (array_chunk(self::keys_of_user($userid), 1000) as $keys) {
            [$insql, $inparams] = $DB->get_in_or_equal($keys, SQL_PARAMS_NAMED);
            $list->add_from_sql(
                "$from JOIN {academicsurvey_responses} t ON t.academicsurveyid = cm.instance WHERE t.respondent_hash $insql",
                ['level' => CONTEXT_MODULE] + $inparams
            );
        }
        if ($DB->record_exists('academicsurvey_templates', ['owner_userid' => $userid])) {
            $list->add_system_context();
        }
        return $list;
    }

    /**
     * Keys a person has in pseudonymous surveys.
     *
     * @param int $userid User.
     * @return string[]
     */
    private static function keys_of_user(int $userid): array {
        global $DB;
        $keys = [];
        $conditions = ['anonymity_mode' => anonymity::PSEUDONYMOUS->value];
        $surveys = $DB->get_recordset('academicsurvey', $conditions, '', 'id, panel_uuid');
        foreach ($surveys as $survey) {
            $keys[] = respondent::hash($userid, (int) $survey->id, $survey->panel_uuid);
        }
        $surveys->close();
        return array_values(array_unique($keys));
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if ($context instanceof \context_system) {
            $userlist->add_from_sql('owner_userid', 'SELECT owner_userid FROM {academicsurvey_templates}', []);
            return;
        }
        $survey = self::survey_of($context);
        if (!$survey) {
            return;
        }
        $sources = [
            'academicsurvey_participants' => 'userid',
            'academicsurvey_responses' => 'userid',
            'academicsurvey_versions' => 'created_by',
        ];
        foreach ($sources as $table => $field) {
            $sql = "SELECT $field FROM {{$table}} WHERE academicsurveyid = ? AND $field > 0";
            $userlist->add_from_sql($field, $sql, [$survey->id]);
        }
        if ($survey->anonymity_mode === anonymity::PSEUDONYMOUS->value) {
            $userlist->add_users(self::users_with_keys($survey, $context));
        }
    }

    /**
     * People who can be found by their key. Whoever has only started a survey is not in the list of participants.
     *
     * @param \stdClass $survey Record of the survey.
     * @param \context $context Context of the survey.
     * @return int[]
     */
    private static function users_with_keys(\stdClass $survey, \context $context): array {
        global $DB;
        $select = 'academicsurveyid = ? AND respondent_hash IS NOT NULL';
        $keys = array_flip($DB->get_fieldset_select('academicsurvey_responses', 'respondent_hash', $select, [$survey->id]));
        if (!$keys) {
            return [];
        }
        $found = [];
        foreach (array_keys(get_enrolled_users($context, '', 0, 'u.id')) as $userid) {
            if (isset($keys[respondent::hash((int) $userid, (int) $survey->id, $survey->panel_uuid)])) {
                $found[] = (int) $userid;
            }
        }
        return $found;
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist) {
        $user = $contextlist->get_user();
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_system) {
                self::export_templates($context, (int) $user->id);
                continue;
            }
            $survey = self::survey_of($context);
            if (!$survey) {
                continue;
            }
            $data = helper::get_context_data($context, $user);
            $data->submissions = responses::submissions((int) $survey->id, (int) $user->id);
            $responses = responses::of_user($survey, (int) $user->id);
            $data->responses = array_values(array_map(self::describe(...), $responses));
            $data->versions = self::versions_by((int) $survey->id, (int) $user->id);
            writer::with_context($context)->export_data([], $data);
            helper::export_context_files($context, $user);
            foreach ($responses as $response) {
                writer::with_context($context)->export_area_files([], 'mod_academicsurvey', uploads::STORED, $response->id);
            }
        }
    }

    /**
     * Export the templates of a person.
     *
     * @param \context $context System context.
     * @param int $userid User.
     */
    private static function export_templates(\context $context, int $userid): void {
        global $DB;
        $templates = [];
        foreach ($DB->get_records('academicsurvey_templates', ['owner_userid' => $userid], 'id') as $template) {
            $templates[] = ['title' => $template->title, 'timecreated' => transform::datetime($template->timecreated)];
        }
        if ($templates) {
            $path = [get_string('modulenameplural', 'mod_academicsurvey'), get_string('templates', 'mod_academicsurvey')];
            writer::with_context($context)->export_data($path, (object) ['templates' => $templates]);
        }
    }

    /**
     * Versions a person has made.
     *
     * @param int $surveyid ID of the survey.
     * @param int $userid User.
     * @return array[]
     */
    private static function versions_by(int $surveyid, int $userid): array {
        global $DB;
        $conditions = ['academicsurveyid' => $surveyid, 'created_by' => $userid];
        return array_values(array_map(fn(\stdClass $version): array => [
            'version' => (int) $version->version_num,
            'timecreated' => transform::datetime($version->timecreated),
        ], $DB->get_records('academicsurvey_versions', $conditions, 'version_num')));
    }

    /**
     * A response as it appears in the export.
     *
     * @param \stdClass $response Record.
     * @return array
     */
    private static function describe(\stdClass $response): array {
        return [
            'status' => $response->status,
            'answers' => json_decode($response->answers_json, true),
            'duration' => (int) $response->duration_sec,
            'flags' => $response->quality_flags,
            'limits' => quotas::split($response->counted_quotas),
            'timecreated' => transform::datetime($response->timecreated),
            'timemodified' => transform::datetime($response->timemodified),
            'timesubmitted' => $response->timesubmitted ? transform::datetime($response->timesubmitted) : null,
        ];
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($context instanceof \context_system) {
            $DB->set_field('academicsurvey_templates', 'owner_userid', 0);
            return;
        }
        $survey = self::survey_of($context);
        if ($survey) {
            responses::delete_all((int) $survey->id);
            $DB->set_field('academicsurvey_versions', 'created_by', 0, ['academicsurveyid' => $survey->id]);
        }
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            self::delete_users($context, [(int) $contextlist->get_user()->id]);
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist) {
        self::delete_users($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Delete what is stored about some people. Questions and templates they made stay, without their name.
     *
     * @param \context $context Context.
     * @param int[] $userids Users.
     */
    private static function delete_users(\context $context, array $userids): void {
        global $DB;
        $system = $context instanceof \context_system;
        $survey = $system ? null : self::survey_of($context);
        foreach ($userids as $userid) {
            if ($system) {
                $DB->set_field('academicsurvey_templates', 'owner_userid', 0, ['owner_userid' => $userid]);
            } else if ($survey) {
                responses::delete_of_user($survey, (int) $userid);
                $conditions = ['academicsurveyid' => $survey->id, 'created_by' => $userid];
                $DB->set_field('academicsurvey_versions', 'created_by', 0, $conditions);
            }
        }
    }

    /**
     * Survey of a context.
     *
     * @param \context $context Context.
     * @return \stdClass|null Record, or null if the context is not a survey.
     */
    private static function survey_of(\context $context): ?\stdClass {
        global $DB;
        if (!$context instanceof \context_module) {
            return null;
        }
        $cm = get_coursemodule_from_id('academicsurvey', $context->instanceid);
        return $cm ? ($DB->get_record('academicsurvey', ['id' => $cm->instance]) ?: null) : null;
    }
}
