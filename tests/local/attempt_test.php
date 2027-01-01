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

use PHPUnit\Framework\Attributes\CoversClass;
use mod_academicsurvey\event\response_submitted;
use mod_academicsurvey\event\response_updated;
use mod_academicsurvey\survey_testcase;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../survey_testcase.php');

#[CoversClass(attempt::class)]
#[CoversClass(answer_input::class)]
#[CoversClass(survey::class)]
#[CoversClass(responses::class)]
#[CoversClass(response_updated::class)]
/**
 * Tests for answering a survey.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\attempt
 * @covers     \mod_academicsurvey\local\answer_input
 * @covers     \mod_academicsurvey\local\survey
 * @covers     \mod_academicsurvey\local\responses
 * @covers     \mod_academicsurvey\event\response_updated
 */
final class attempt_test extends survey_testcase {
    /** Answers to all questions a critic sees. */
    private const ANSWERS = [
        'q_nps' => 3,
        'q_improve' => ['pacing', 'other'],
        'q_improve:other' => 'Rooms',
        'q_why' => 'Too fast',
        'q_content' => 8,
        'q_support' => 7.5,
        'q_grid' => ['room' => 'good', 'time' => 'bad'],
    ];

    /**
     * Do something as a student.
     *
     * @param survey $survey The survey.
     * @param string $method Method of the attempt: data, save or submit.
     * @param array $args Arguments.
     * @param bool $editing Whether to change the submitted response.
     * @return mixed
     */
    private function run_attempt(survey $survey, string $method, array $args, bool $editing = false): mixed {
        $action = static fn(attempt $attempt): mixed => $attempt->$method(...$args);
        return attempt::run($survey, (int) $this->students[0]->id, $editing, $action);
    }

    /**
     * Answers as the browser sends them.
     *
     * @param survey $survey The survey.
     * @param array $answers Answers by key.
     * @param int $duration Seconds.
     * @param string[] $params Parameters of the address.
     * @return answer_input
     */
    private function input(survey $survey, array $answers, int $duration = 100, array $params = []): answer_input {
        return new answer_input((int) $survey->record->active_version_id, json_encode($answers), $duration, $params);
    }

    /**
     * Submit answers and expect success.
     *
     * @param survey $survey The survey.
     * @param array $answers Answers by key.
     * @param int $duration Seconds.
     * @param bool $editing Whether to change the submitted response.
     */
    private function submit(survey $survey, array $answers = self::ANSWERS, int $duration = 100, bool $editing = false): void {
        $this->assertSame([], $this->run_attempt($survey, 'submit', [$this->input($survey, $answers, $duration)], $editing));
    }

    /**
     * Only response of a survey.
     *
     * @param survey $survey The survey.
     * @return \stdClass
     */
    private function response(survey $survey): \stdClass {
        global $DB;
        return $DB->get_record('academicsurvey_responses', ['academicsurveyid' => $survey->id()], '*', MUST_EXIST);
    }

    /**
     * What is stored about the person and the time depends on the privacy mode.
     */
    public function test_modes(): void {
        global $DB;
        $now = 10 * DAYSECS + 50;
        $this->mock_clock_with_frozen($now);
        $userid = (int) $this->students[0]->id;
        foreach (anonymity::cases() as $mode) {
            $survey = $this->create_survey(['anonymity_mode' => $mode->value]);
            $this->submit($survey);
            $response = $this->response($survey);
            $isstrict = $mode === anonymity::STRICT;
            $day = 10 * DAYSECS;
            $this->assertEquals($mode === anonymity::IDENTIFIED ? $userid : 0, $response->userid);
            $hash = $mode === anonymity::PSEUDONYMOUS ? respondent::hash($userid, $survey->id(), null) : null;
            $this->assertSame($hash, $response->respondent_hash);
            $this->assertEquals($isstrict ? 0 : 100, $response->duration_sec);
            // The answers took longer than the day is old, which may not show.
            $this->assertEquals($isstrict ? $day : $now - 100, $response->timecreated);
            $this->assertEquals($isstrict ? $day : $now, $response->timemodified);
            $this->assertEquals($isstrict ? $day : $now, $response->timesubmitted);
            $select = 'response_id = ?';
            $times = $DB->get_fieldset_select('academicsurvey_ans_items', 'DISTINCT submitted_at', $select, [$response->id]);
            $this->assertEquals([$isstrict ? $day : $now], $times);
            $this->assertSame(1, responses::submissions($survey->id(), $userid));
            $this->assertSame([responses::COMPLETED, 'none', null], [
                $response->status, $response->quality_flags, $response->current_page_id,
            ]);
        }
    }

    /**
     * The server decides which answers count, and stores calculated fields and hidden variables with them.
     */
    public function test_stored_answers(): void {
        $survey = $this->create_survey();
        // Whoever is happy does not see the questions about improvements.
        $answers = ['q_nps' => 9, 'satisfaction_index' => 99, 'nonsense' => 1] + self::ANSWERS;
        $input = $this->input($survey, $answers, 100, ['src' => 'mail', 'other' => 'x']);
        $this->assertSame([], $this->run_attempt($survey, 'submit', [$input]));
        $stored = json_decode($this->response($survey)->answers_json, true);
        $this->assertEquals([
            'q_nps' => 9, 'q_content' => 8, 'q_support' => 7.5, 'q_grid' => ['room' => 'good', 'time' => 'bad'],
            'source' => 'mail', 'satisfaction_index' => 15.5, 'level' => 'high',
        ], $stored);
    }

    /**
     * Wrong and missing answers are refused, and nothing is stored.
     */
    public function test_errors(): void {
        global $DB;
        $survey = $this->create_survey();
        $errors = $this->run_attempt($survey, 'submit', [$this->input($survey, ['q_nps' => 3, 'q_content' => 11])]);
        $codes = array_map(static fn(logic\answer_error $error): string => $error->code, $errors);
        $this->assertSame(['q_improve' => 'required', 'q_content' => 'invalid'], $codes);
        $this->assertFalse(responses::exist($survey->id()));
        $this->assertSame(0, $DB->count_records('academicsurvey_ans_items'));
    }

    /**
     * The second response is refused, unless the survey allows several.
     */
    public function test_repeated(): void {
        global $DB;
        $often = $this->create_survey(['allow_multiple' => 1]);
        $this->submit($often);
        $this->submit($often);
        $this->assertSame(2, responses::submissions($often->id(), (int) $this->students[0]->id));
        $this->assertSame(2, $DB->count_records('academicsurvey_responses', ['academicsurveyid' => $often->id()]));
        foreach (anonymity::cases() as $mode) {
            $once = $this->create_survey(['anonymity_mode' => $mode->value]);
            $this->submit($once);
            try {
                $this->submit($once);
                $this->fail('The second response was accepted.');
            } catch (\moodle_exception $exception) {
                $this->assertSame('state:submitted', $exception->errorcode);
            }
            $this->assertSame(1, $DB->count_records('academicsurvey_responses', ['academicsurveyid' => $once->id()]));
        }
    }

    /**
     * Nobody can submit after the survey has closed.
     */
    public function test_closed(): void {
        $this->mock_clock_with_frozen(2000);
        $survey = $this->create_survey(['timeclose' => 2000]);
        $this->expectExceptionMessage(get_string('state:closed', 'mod_academicsurvey', userdate(2000)));
        $this->submit($survey);
    }

    /**
     * A draft is saved, continued and becomes the response.
     */
    public function test_draft(): void {
        $clock = $this->mock_clock_with_frozen(5000);
        foreach (['identified', 'pseudonymous'] as $mode) {
            $survey = $this->create_survey(['anonymity_mode' => $mode]);
            $data = $this->run_attempt($survey, 'data', [[]]);
            $this->assertSame([[], '', 0, 'server'], [$data['answers'], $data['pageid'], $data['duration'], $data['drafts']]);
            $start = $clock->time();
            $input = $this->input($survey, ['q_nps' => 9, 'q_content' => 5], 30, ['src' => 'mail']);
            $this->run_attempt($survey, 'save', [$input, 'page_2']);
            $draft = $this->response($survey);
            $this->assertEquals(responses::IN_PROGRESS, $draft->status);
            $this->assertEquals([$start - 30, 0], [$draft->timecreated, $draft->timesubmitted]);
            $this->assertSame(0, responses::submissions($survey->id(), (int) $this->students[0]->id));

            // The value from the link is still there without the link.
            $data = $this->run_attempt($survey, 'data', [[]]);
            $this->assertEquals(['q_nps' => 9, 'q_content' => 5], $data['answers']);
            $this->assertSame(['page_2', 30, 'mail'], [$data['pageid'], $data['duration'], $data['hidden']['source']]);

            // The browser cannot claim more time than has passed.
            $clock->bump(10);
            $this->submit($survey, ['q_nps' => 9, 'q_content' => 6], 9999);
            $response = $this->response($survey);
            $this->assertSame([$draft->id, responses::COMPLETED], [$response->id, $response->status]);
            $this->assertEquals([40, $start - 30, $start + 10], [
                $response->duration_sec, $response->timecreated, $response->timesubmitted,
            ]);
            $this->assertSame(6, json_decode($response->answers_json, true)['q_content']);
        }
    }

    /**
     * Drafts of other people stay their own.
     */
    public function test_draft_owner(): void {
        $survey = $this->create_survey();
        $this->run_attempt($survey, 'save', [$this->input($survey, ['q_nps' => 9]), 'page_1']);
        $load = static fn(attempt $attempt): array => $attempt->data([]);
        $this->assertSame([], attempt::run($survey, (int) $this->students[1]->id, false, $load)['answers']);
    }

    /**
     * Anonymous surveys never keep a draft on the server, and neither do those without drafts.
     */
    public function test_no_draft(): void {
        $strict = $this->create_survey(['anonymity_mode' => 'strict_anonymous']);
        $this->assertSame('browser', $this->run_attempt($strict, 'data', [[]])['drafts']);
        $off = $this->create_survey([], false);
        $definition = json_decode(file_get_contents(__DIR__ . '/../fixtures/survey.json'), true);
        $definition['settings']['autoSaveDrafts'] = false;
        $this->generator->create_version($off->id(), 'published', $definition);
        $off = survey::from_cmid((int) $off->cm->id);
        $this->assertSame('none', $this->run_attempt($off, 'data', [[]])['drafts']);
        foreach ([$strict, $off] as $survey) {
            try {
                $this->run_attempt($survey, 'save', [$this->input($survey, ['q_nps' => 9]), 'page_1']);
                $this->fail('The draft was saved.');
            } catch (\invalid_parameter_exception $exception) {
                $this->assertFalse(responses::exist($survey->id()));
            }
        }
    }

    /**
     * People finish the version they have started. A draft continues with the current one.
     */
    public function test_versions(): void {
        $survey = $this->create_survey();
        $old = $this->input($survey, self::ANSWERS);
        $this->run_attempt($survey, 'save', [$old, 'page_1']);
        $draft = $this->generator->create_version($survey->id(), 'draft');
        $new = $this->generator->create_version($survey->id());
        $survey = survey::from_cmid((int) $survey->cm->id);
        $this->assertSame((int) $new->id, $this->run_attempt($survey, 'data', [[]])['versionid']);
        $other = $this->create_survey();
        foreach ([$draft->id, $other->record->active_version_id, 0] as $id) {
            try {
                $this->run_attempt($survey, 'submit', [new answer_input((int) $id, json_encode(self::ANSWERS))]);
                $this->fail('The version was accepted.');
            } catch (\invalid_parameter_exception $exception) {
                $this->assertStringContainsString('version', $exception->debuginfo);
            }
        }
        $this->assertSame([], $this->run_attempt($survey, 'submit', [$old]));
        $this->assertEquals($old->versionid, $this->response($survey)->version_id);
    }

    /**
     * A submitted response can be changed for a while. It keeps its version, and the time does not start again.
     */
    public function test_editing(): void {
        global $DB;
        $clock = $this->mock_clock_with_frozen(5000);
        $userid = (int) $this->students[0]->id;
        foreach (['identified', 'pseudonymous'] as $mode) {
            $survey = $this->create_survey(['anonymity_mode' => $mode, 'edit_window_sec' => 60]);
            $this->assertNull($survey->editable_response($userid));
            $this->submit($survey);
            $before = $this->response($survey);
            $this->generator->create_version($survey->id());
            $renewed = survey::from_cmid((int) $survey->cm->id);
            $data = $this->run_attempt($renewed, 'data', [[]], true);
            $this->assertEquals([$before->version_id, 'none'], [$data['versionid'], $data['drafts']]);
            $this->assertEquals(self::ANSWERS, array_replace(self::ANSWERS, $data['answers']));

            $clock->bump(40);
            $sink = $this->redirectEvents();
            $this->submit($survey, ['q_nps' => 10], 7, true);
            $events = array_filter($sink->get_events(), static fn($event): bool => $event->component === 'mod_academicsurvey');
            $this->assertSame([response_updated::class], array_map('get_class', array_values($events)));
            $event = reset($events);
            $this->assertSame('u', $event->crud);
            $this->assertStringContainsString("'$userid'", $event->get_description());
            $this->assertNotEmpty(response_updated::get_name());
            $this->assertSame($mode === 'identified', isset($event->other['responseid']));
            $sink->close();

            $after = $this->response($survey);
            $this->assertEquals([$before->timesubmitted, 100, $clock->time()], [
                $after->timesubmitted, $after->duration_sec, $after->timemodified,
            ]);
            $this->assertSame(1, responses::submissions($survey->id(), $userid));
            $conditions = ['response_id' => $after->id];
            $rows = $DB->get_records_menu('academicsurvey_ans_items', $conditions, '', 'question_key, numeric_val');
            $this->assertEquals(['q_nps' => 10, 'source' => null, 'level' => null], $rows);

            $clock->bump(20);
            $this->assertNull($survey->editable_response($userid));
            try {
                $this->submit($survey, ['q_nps' => 1], 7, true);
                $this->fail('The response was changed too late.');
            } catch (\moodle_exception $exception) {
                $this->assertSame('error:noedit', $exception->errorcode);
            }
        }
    }

    /**
     * Without a time to change answers, after the end and in anonymous surveys nothing can be changed.
     */
    public function test_no_editing(): void {
        global $DB;
        $clock = $this->mock_clock_with_frozen(5000);
        $userid = (int) $this->students[0]->id;
        $strict = $this->create_survey(['anonymity_mode' => 'strict_anonymous']);
        $this->submit($strict);
        $DB->set_field('academicsurvey', 'edit_window_sec', 60, ['id' => $strict->id()]);
        $this->assertNull(survey::from_cmid((int) $strict->cm->id)->editable_response($userid));
        $never = $this->create_survey();
        $this->submit($never);
        $this->assertNull($never->editable_response($userid));
        $short = $this->create_survey(['edit_window_sec' => 60, 'timeclose' => 5010]);
        $this->submit($short);
        $this->assertSame(5010, $short->editable_until($short->editable_response($userid)));
        $clock->bump(10);
        $this->assertNull($short->editable_response($userid));
    }

    /**
     * Submitting tells the log, completes the activity and gives the grade.
     */
    public function test_consequences(): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        require_once($CFG->libdir . '/gradelib.php');
        $userid = (int) $this->students[0]->id;
        $survey = $this->create_survey([
            'grade' => 20, 'completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionsubmit' => 1,
        ]);
        $sink = $this->redirectEvents();
        $this->submit($survey);
        $events = array_filter($sink->get_events(), static fn($event): bool => $event instanceof response_submitted);
        $sink->close();
        $this->assertCount(1, $events);
        $this->assertEquals([$userid, $this->response($survey)->id], [reset($events)->userid, reset($events)->other['responseid']]);
        $completion = (new \completion_info($this->course))->get_data($survey->cm, false, $userid);
        $this->assertEquals(COMPLETION_COMPLETE, $completion->completionstate);
        $grades = grade_get_grades($this->course->id, 'mod', 'academicsurvey', $survey->id(), $userid);
        $this->assertEquals(20, $grades->items[0]->grades[$userid]->grade);
    }

    /**
     * Guests cannot answer, even if their role allows it.
     */
    public function test_guest(): void {
        global $CFG;
        $survey = $this->create_survey();
        assign_capability('mod/academicsurvey:submit', CAP_ALLOW, $CFG->guestroleid, $survey->context->id);
        $this->assertSame(survey_state::NOT_ALLOWED, $survey->state_for((int) guest_user()->id));
    }

    /**
     * Something other than an object with answers is refused.
     */
    public function test_input(): void {
        foreach (['', 'null', '1', '"x"', '{', str_repeat(' ', 2000001)] as $json) {
            try {
                new answer_input(1, $json);
                $this->fail('The answers were accepted: ' . substr($json, 0, 9));
            } catch (\invalid_parameter_exception $exception) {
                $this->assertNotEmpty($exception->debuginfo);
            }
        }
    }

    /**
     * Nothing that an anonymous survey leaves behind leads from a person to the response: files, tasks, events and tables.
     */
    public function test_no_trace(): void {
        global $DB;
        $this->mock_clock_with_frozen(10 * DAYSECS + 50);
        $definition = json_decode(file_get_contents(__DIR__ . '/../fixtures/types.json'), true);
        $definition['settings']['sendReceipt'] = true;
        $definition['actions'] = [[
            'id' => 'm', 'type' => 'moodle_message', 'targetRole' => 'editingteacher', 'subject' => 'New', 'body' => 'Look',
        ]];
        $survey = $this->create_survey([
            'anonymity_mode' => 'strict_anonymous', 'completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionsubmit' => 1,
            'grade' => 10,
        ], false);
        $this->generator->read_questions($survey->id(), 'types');
        $this->generator->create_version($survey->id(), 'published', $definition);
        $survey = survey::from_cmid((int) $survey->cm->id);
        // The IDs of responses are far from all others, so they cannot appear by chance.
        $DB->insert_record_raw('academicsurvey_responses', [
            'id' => 7654321, 'academicsurveyid' => 0, 'version_id' => 0, 'status' => 'completed', 'answers_json' => '{}',
        ], false, false, true);
        $DB->get_manager()->reset_sequence('academicsurvey_responses');
        $entry = $this->upload($survey, 0);
        $sink = $this->redirectEvents();
        $answers = ['q_rank' => ['labs', 'talks'], 'q_jobs' => [['place' => 'Library']], 'q_files' => [$entry]];
        $this->assertSame([], $this->attempt($survey, 0, 'submit', [$this->answers($survey, $answers)]));
        $events = $sink->get_events();
        $sink->close();

        $id = (string) $this->response($survey)->id;
        $this->assertGreaterThan(7654321, (int) $id);
        $this->assertNotEmpty($events);
        foreach ($events as $event) {
            $this->assertStringNotContainsString($id, json_encode($event->get_data()), $event->eventname);
        }
        $tasks = $DB->get_records('task_adhoc', ['component' => 'mod_academicsurvey']);
        $this->assertCount(1, $tasks);
        $this->assertSame(['cmid'], array_keys(json_decode(reset($tasks)->customdata, true)));
        $files = $DB->get_records('files', ['component' => 'mod_academicsurvey', 'itemid' => $id]);
        $this->assertNotEmpty($files);
        foreach ($files as $file) {
            $this->assertNull($file->userid);
            $this->assertEquals([0, 0], [$file->timecreated % DAYSECS, $file->timemodified % DAYSECS], $file->filepath);
        }
        // Earlier versions kept the time of the folders. The daily task removes it.
        $DB->set_field('files', 'timecreated', 5 * DAYSECS + 17, ['component' => 'mod_academicsurvey', 'filename' => '.']);
        $this->assertGreaterThan(0, uploads::hide_old_times());
        $this->assertSame(0, uploads::hide_old_times());
        $times = $DB->get_fieldset_select('files', 'timecreated', "component = 'mod_academicsurvey' AND itemid = ?", [$id]);
        $this->assertContains((string) (5 * DAYSECS), array_map('strval', $times));
        $named = $this->create_survey_with_types();
        $this->upload($named, 0);
        $DB->set_field('files', 'timecreated', 5 * DAYSECS + 17, ['contextid' => $named->context->id, 'filename' => '.']);
        $this->assertSame(0, uploads::hide_old_times());
        $participant = $DB->get_record('academicsurvey_participants', ['academicsurveyid' => $survey->id()]);
        $this->assertSame(['id', 'academicsurveyid', 'userid', 'submissions'], array_keys((array) $participant));
    }

    /**
     * The survey closes, or somebody else takes the last place, while a person answers. What they have saved stays.
     */
    public function test_closed_while_answering(): void {
        global $DB;
        $clock = $this->mock_clock_with_frozen(5000);
        $limit = ['key' => 'all', 'label' => 'All', 'target' => 1, 'action' => 'close_survey'];
        $full = $this->create_automated_survey(['quotas' => [$limit]]);
        $late = $this->create_automated_survey([], ['timeclose' => 5010]);
        foreach ([$full, $late] as $survey) {
            $this->attempt($survey, 0, 'save', [$this->answers($survey, ['q_group' => 'a', 'q_more' => 'p<0.05']), 'p2']);
        }
        $this->assertSame([], $this->attempt($full, 1, 'submit', [$this->answers($full, ['q_group' => 'b'])]));
        $clock->bump(10);
        foreach (['full' => $full, 'closed' => $late] as $state => $survey) {
            foreach (['save' => ['p1'], 'submit' => []] as $method => $more) {
                try {
                    $this->attempt($survey, 0, $method, [$this->answers($survey, ['q_group' => 'b']), ...$more]);
                    $this->fail("$state $method");
                } catch (\moodle_exception $exception) {
                    $this->assertSame("state:$state", $exception->errorcode);
                }
            }
            $conditions = ['academicsurveyid' => $survey->id(), 'userid' => $this->students[0]->id];
            $draft = $DB->get_record('academicsurvey_responses', $conditions, '*', MUST_EXIST);
            $this->assertSame(responses::IN_PROGRESS, $draft->status);
            $this->assertEquals(['q_group' => 'a', 'q_more' => 'p<0.05'], json_decode($draft->answers_json, true));
            $this->assertSame(0, responses::submissions($survey->id(), (int) $this->students[0]->id));
        }
    }
}
