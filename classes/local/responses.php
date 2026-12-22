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

/**
 * Stored responses of a survey.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class responses {
    /** The respondent has not submitted yet. */
    public const IN_PROGRESS = 'in_progress';

    /** The response was submitted. */
    public const COMPLETED = 'completed';

    /**
     * Whether anybody has answered or started to.
     *
     * @param int $surveyid ID of the survey.
     * @return bool
     */
    public static function exist(int $surveyid): bool {
        global $DB;
        return $DB->record_exists('academicsurvey_responses', ['academicsurveyid' => $surveyid])
            || $DB->record_exists('academicsurvey_participants', ['academicsurveyid' => $surveyid]);
    }

    /**
     * How often a person has submitted.
     *
     * @param int $surveyid ID of the survey.
     * @param int $userid User.
     * @return int
     */
    public static function submissions(int $surveyid, int $userid): int {
        global $DB;
        $conditions = ['academicsurveyid' => $surveyid, 'userid' => $userid];
        return (int) $DB->get_field('academicsurvey_participants', 'submissions', $conditions);
    }

    /**
     * Delete everything respondents have left in a survey. The questions stay.
     *
     * @param int $surveyid ID of the survey.
     */
    public static function delete_all(int $surveyid): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        foreach (['academicsurvey_ans_items', 'academicsurvey_responses', 'academicsurvey_participants'] as $table) {
            $DB->delete_records($table, ['academicsurveyid' => $surveyid]);
        }
        $DB->set_field('academicsurvey_quotas', 'current_count', 0, ['academicsurveyid' => $surveyid]);
        uploads::delete_files($surveyid);
        $transaction->allow_commit();
    }

    /**
     * Delete what a survey knows about one person. A response without a link to the person cannot be found and stays.
     *
     * @param \stdClass $survey Record of the survey.
     * @param int $userid User.
     */
    public static function delete_of_user(\stdClass $survey, int $userid): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        [$where, $params] = self::owned_by($survey, $userid);
        $counted = $DB->get_records_select_menu('academicsurvey_responses', $where, $params, 'id', 'id, counted_quotas');
        uploads::delete_files((int) $survey->id, array_keys($counted));
        array_map((new quotas($survey))->release(...), array_map(quotas::split(...), $counted));
        $DB->delete_records_subquery(
            'academicsurvey_ans_items',
            'response_id',
            'id',
            "SELECT id FROM {academicsurvey_responses} WHERE $where",
            $params
        );
        $DB->delete_records_select('academicsurvey_responses', $where, $params);
        $DB->delete_records('academicsurvey_participants', ['academicsurveyid' => $survey->id, 'userid' => $userid]);
        $transaction->allow_commit();
    }

    /**
     * Responses of a person that can be found.
     *
     * @param \stdClass $survey Record of the survey.
     * @param int $userid User.
     * @return \stdClass[] Records, oldest first.
     */
    public static function of_user(\stdClass $survey, int $userid): array {
        global $DB;
        [$where, $params] = self::owned_by($survey, $userid);
        return $DB->get_records_select('academicsurvey_responses', $where, $params, 'id');
    }

    /**
     * The last response of a person with a status.
     *
     * @param \stdClass $survey Record of the survey.
     * @param int $userid User.
     * @param string $status IN_PROGRESS or COMPLETED.
     * @return \stdClass|null Record. Always null in anonymous surveys.
     */
    public static function latest(\stdClass $survey, int $userid, string $status): ?\stdClass {
        global $DB;
        [$where, $params] = self::owned_by($survey, $userid);
        $params['status'] = $status;
        $found = $DB->get_records_select('academicsurvey_responses', "$where AND status = :status", $params, 'id DESC', '*', 0, 1);
        return $found ? reset($found) : null;
    }

    /**
     * Note that a person has submitted.
     *
     * @param int $surveyid ID of the survey.
     * @param int $userid User.
     */
    public static function count_submission(int $surveyid, int $userid): void {
        global $DB;
        $conditions = ['academicsurveyid' => $surveyid, 'userid' => $userid];
        $participant = $DB->get_record('academicsurvey_participants', $conditions);
        if ($participant) {
            $submissions = $participant->submissions + 1;
            $DB->set_field('academicsurvey_participants', 'submissions', $submissions, ['id' => $participant->id]);
        } else {
            $DB->insert_record('academicsurvey_participants', $conditions + ['submissions' => 1]);
        }
    }

    /**
     * Condition for the responses of a person.
     *
     * @param \stdClass $survey Record of the survey.
     * @param int $userid User.
     * @return array SQL and parameters.
     */
    private static function owned_by(\stdClass $survey, int $userid): array {
        $params = ['surveyid' => $survey->id, 'userid' => $userid];
        $where = 'academicsurveyid = :surveyid AND ';
        if ($survey->anonymity_mode !== anonymity::PSEUDONYMOUS->value) {
            return [$where . 'userid = :userid AND userid > 0', $params];
        }
        $params['hash'] = respondent::hash($userid, (int) $survey->id, $survey->panel_uuid);
        return [$where . '((userid = :userid AND userid > 0) OR respondent_hash = :hash)', $params];
    }
}
