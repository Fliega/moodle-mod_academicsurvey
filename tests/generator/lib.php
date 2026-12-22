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
use mod_academicsurvey\local\answer_input;
use mod_academicsurvey\local\attempt;
use mod_academicsurvey\local\images;
use mod_academicsurvey\local\quotas;
use mod_academicsurvey\local\respondent;
use mod_academicsurvey\local\responses;
use mod_academicsurvey\local\schema\definition;
use mod_academicsurvey\local\survey;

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
     * @param array|null $definition Questions, or null for those in tests/fixtures/survey.json.
     * @return stdClass Record.
     */
    public function create_version(int $surveyid, string $status = 'published', ?array $definition = null): stdClass {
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
            'schema_json' => $definition
                ? json_encode($definition, JSON_THROW_ON_ERROR)
                : file_get_contents(__DIR__ . '/../fixtures/survey.json'),
            'created_by' => $USER->id,
            'timecreated' => time(),
        ]);
        if ($status === 'published') {
            $DB->set_field('academicsurvey', 'active_version_id', $id, ['id' => $surveyid]);
            $questions = definition::from_json($DB->get_field('academicsurvey_versions', 'schema_json', ['id' => $id]));
            (new quotas($DB->get_record('academicsurvey', ['id' => $surveyid], '*', MUST_EXIST)))->publish($questions);
        }
        return $DB->get_record('academicsurvey_versions', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Create a published version for Behat.
     *
     * @param array $data The ID of the survey as "surveyid", and as "questions" the name of a file in tests/fixtures.
     */
    public function create_published_version(array $data): void {
        $id = (int) $data['surveyid'];
        $this->create_version($id, 'published', $this->read_questions($id, $data['questions'] ?? 'survey'));
    }

    /**
     * Read questions from a file, and store an image for those that need one.
     *
     * @param int $surveyid ID of the survey.
     * @param string $name Name of the file in tests/fixtures.
     * @return array
     */
    public function read_questions(int $surveyid, string $name): array {
        global $CFG;
        $definition = json_decode(file_get_contents(__DIR__ . "/../fixtures/$name.json"), true, 512, JSON_THROW_ON_ERROR);
        $cm = get_coursemodule_from_instance('academicsurvey', $surveyid, 0, false, MUST_EXIST);
        $images = new images(survey::from_cmid((int) $cm->id));
        foreach ($definition['pages'] as &$page) {
            foreach ($page['questions'] as &$question) {
                if (isset($question['config']['image'])) {
                    $question['config']['image'] = $images->receive("$CFG->dirroot/lib/tests/fixtures/gd-logo.png");
                }
            }
        }
        return $definition;
    }

    /**
     * Submit a response, with all checks and everything that follows.
     *
     * @param survey $survey The survey.
     * @param int $userid Respondent.
     * @param array $answers Answers by key.
     * @param int $duration Seconds it took.
     */
    public function create_submission(survey $survey, int $userid, array $answers, int $duration = 100): void {
        $json = json_encode((object) $answers, JSON_THROW_ON_ERROR);
        $input = new answer_input((int) $survey->record->active_version_id, $json, $duration, []);
        $errors = attempt::run($survey, $userid, false, static fn(attempt $attempt): array => $attempt->submit($input));
        if ($errors) {
            throw new coding_exception('These answers cannot be submitted: ' . implode(', ', array_keys($errors)));
        }
    }

    /**
     * Submit a response for Behat.
     *
     * @param array $data IDs of the survey and the user as "surveyid" and "userid", and the answers as JSON.
     */
    public function create_survey_submission(array $data): void {
        $cm = get_coursemodule_from_instance('academicsurvey', $data['surveyid'], 0, false, MUST_EXIST);
        $answers = json_decode($data['answers'], true, 512, JSON_THROW_ON_ERROR);
        $this->create_submission(survey::from_cmid((int) $cm->id), (int) $data['userid'], $answers);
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
            'timesubmitted' => $status === responses::COMPLETED ? time() : 0,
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
            responses::count_submission($surveyid, $userid);
        }
        return $DB->get_record('academicsurvey_responses', ['id' => $id], '*', MUST_EXIST);
    }
}
