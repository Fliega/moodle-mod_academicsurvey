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
 * Test data generator of the Academic Survey activity.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_academicsurvey\local\anonymity;
use mod_academicsurvey\local\respondent;
use mod_academicsurvey\local\responses;

/**
 * Test data generator of the Academic Survey activity.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_academicsurvey_generator extends testing_module_generator {
    #[\Override]
    public function create_instance($record = null, ?array $options = null) {
        $record = (object) (array) $record;
        $record->grade ??= 0;
        return parent::create_instance($record, $options);
    }

    /**
     * Create a version. Publishing it archives the one before.
     *
     * @param int $surveyid ID of the survey.
     * @param string $status Status: draft, published or archived.
     * @return stdClass Record.
     */
    public function create_version(int $surveyid, string $status = 'published'): stdClass {
        global $DB, $USER;
        $number = 1 + (int) $DB->get_field('academicsurvey_versions', 'MAX(version_num)', ['academicsurveyid' => $surveyid]);
        if ($status === 'published') {
            $conditions = ['academicsurveyid' => $surveyid, 'status' => 'published'];
            $DB->set_field('academicsurvey_versions', 'status', 'archived', $conditions);
        }
        $id = $DB->insert_record('academicsurvey_versions', [
            'academicsurveyid' => $surveyid,
            'version_num' => $number,
            'status' => $status,
            'schema_json' => file_get_contents(__DIR__ . '/../fixtures/survey.json'),
            'created_by' => $USER->id,
            'timecreated' => time(),
        ]);
        if ($status === 'published') {
            $DB->set_field('academicsurvey', 'active_version_id', $id, ['id' => $surveyid]);
        }
        return $DB->get_record('academicsurvey_versions', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Create a published version for Behat.
     *
     * @param array $data The ID of the survey as "surveyid".
     */
    public function create_published_version(array $data): void {
        $this->create_version((int) $data['surveyid']);
    }

    /**
     * Create a response with one answer, in the way the privacy mode of the survey demands.
     *
     * @param int $surveyid ID of the survey.
     * @param int $userid Respondent.
     * @param string $text Answer.
     * @param string $status Status, see {@see responses}.
     * @return stdClass Record.
     */
    public function create_response(
        int $surveyid,
        int $userid,
        string $text = 'Fine',
        string $status = responses::COMPLETED
    ): stdClass {
        global $DB;
        $survey = $DB->get_record('academicsurvey', ['id' => $surveyid], '*', MUST_EXIST);
        $mode = anonymity::from($survey->anonymity_mode);
        $hash = $mode === anonymity::PSEUDONYMOUS ? respondent::hash($userid, $surveyid, $survey->panel_uuid) : null;
        $id = $DB->insert_record('academicsurvey_responses', [
            'academicsurveyid' => $surveyid,
            'version_id' => $survey->active_version_id,
            'userid' => $mode === anonymity::IDENTIFIED ? $userid : 0,
            'respondent_hash' => $hash,
            'status' => $status,
            'answers_json' => json_encode(['q1' => $text]),
            'quality_flags' => 'none',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        if ($status === responses::COMPLETED) {
            $DB->insert_record('academicsurvey_ans_items', [
                'response_id' => $id,
                'academicsurveyid' => $surveyid,
                'course_id' => $survey->course,
                'question_key' => 'q1',
                'text_val' => $text,
                'submitted_at' => time(),
            ]);
            $conditions = ['academicsurveyid' => $surveyid, 'userid' => $userid];
            $old = $DB->get_record('academicsurvey_participants', $conditions);
            if ($old) {
                $DB->set_field('academicsurvey_participants', 'submissions', $old->submissions + 1, ['id' => $old->id]);
            } else {
                $DB->insert_record('academicsurvey_participants', $conditions + ['submissions' => 1]);
            }
        }
        return $DB->get_record('academicsurvey_responses', ['id' => $id], '*', MUST_EXIST);
    }
}
