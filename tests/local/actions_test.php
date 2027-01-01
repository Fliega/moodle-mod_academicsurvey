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

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use mod_academicsurvey\survey_testcase;
use mod_academicsurvey\task\run_action;
use mod_academicsurvey\task\send_digests;
use mod_academicsurvey\task\send_receipt;
use mod_academicsurvey\task\survey_task;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../survey_testcase.php');

#[CoversClass(action_dispatcher::class)]
#[CoversClass(action_runner::class)]
#[CoversClass(action_recipients::class)]
#[CoversClass(notifier::class)]
#[CoversClass(webhook::class)]
#[CoversClass(run_action::class)]
#[CoversClass(send_digests::class)]
#[CoversClass(send_receipt::class)]
#[CoversClass(survey_task::class)]
/**
 * Tests for messages and webhooks after submitting.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\action_dispatcher
 * @covers     \mod_academicsurvey\local\action_runner
 * @covers     \mod_academicsurvey\local\action_recipients
 * @covers     \mod_academicsurvey\local\notifier
 * @covers     \mod_academicsurvey\local\webhook
 * @covers     \mod_academicsurvey\task\run_action
 * @covers     \mod_academicsurvey\task\send_digests
 * @covers     \mod_academicsurvey\task\send_receipt
 * @covers     \mod_academicsurvey\task\survey_task
 */
final class actions_test extends survey_testcase {
    /** Message about people who have chosen A. */
    private const MESSAGE = [
        'id' => 'm', 'type' => 'moodle_message', 'targetRole' => 'editingteacher',
        'triggerIf' => ['==' => [['var' => 'q_group'], 'a']],
        'subject' => 'News from {{course.shortname}}', 'body' => '{{user.fullname}} chose {{q_group}}: {{q_more}}',
    ];

    /** Webhook for all responses. */
    private const WEBHOOK = ['id' => 'w', 'type' => 'webhook', 'url' => 'https://hooks.example.com/x?key=secret'];

    /**
     * Submit answers as a student.
     *
     * @param survey $survey The survey.
     * @param int $student Index of the student.
     * @param string $group Answer to the first question.
     * @param bool $editing Whether to change the response.
     */
    private function submit(survey $survey, int $student, string $group = 'a', bool $editing = false): void {
        $answers = $this->answers($survey, ['q_group' => $group, 'q_more' => '<b>Hm</b>']);
        $this->assertSame([], $this->attempt($survey, $student, 'submit', [$answers], $editing));
    }

    /**
     * Run all tasks and collect the messages.
     *
     * @return \stdClass[]
     */
    private function messages(): array {
        $sink = $this->redirectMessages();
        $this->runAdhocTasks();
        $sink->close();
        return $sink->get_messages();
    }

    /**
     * Allow webhooks.
     */
    private function allow_webhooks(): void {
        set_config('webhooks', 1, 'mod_academicsurvey');
        set_config('webhookhosts', "Hooks.example.com\n*.example.org", 'mod_academicsurvey');
    }

    /**
     * Staff get a message about each response that fits, but not about changes.
     */
    public function test_message(): void {
        $survey = $this->create_automated_survey(['actions' => [self::MESSAGE]], ['edit_window_sec' => 1000]);
        $this->submit($survey, 0);
        $this->submit($survey, 1, 'b');
        $this->submit($survey, 0, 'a', true);
        $messages = $this->messages();
        $this->assertCount(1, $messages);
        $this->assertEquals($this->teacher->id, $messages[0]->useridto);
        $this->assertSame(\core_user::NOREPLY_USER, (int) $messages[0]->useridfrom);
        $this->assertSame("News from {$this->course->shortname}", $messages[0]->subject);
        $this->assertStringStartsWith(fullname($this->students[0]) . ' chose A: <b>Hm</b>', $messages[0]->fullmessage);
        $this->assertStringContainsString('&lt;b&gt;Hm', $messages[0]->fullmessagehtml);
        $this->assertStringContainsString('/report.php', $messages[0]->contexturl);
    }

    /**
     * Nothing is sent about a response that was deleted in the meantime.
     */
    public function test_deleted(): void {
        $survey = $this->create_automated_survey(['actions' => [self::MESSAGE]]);
        $this->submit($survey, 0);
        responses::delete_all($survey->id());
        $this->assertSame([], $this->messages());

        $this->submit($survey, 0);
        $this->delete_activity($survey);
        $this->assertSame([], $this->messages());
    }

    /**
     * Ways to set separate groups in a course.
     *
     * @return array[]
     */
    public static function group_modes(): array {
        return ['forced' => [true], 'not forced' => [false]];
    }

    /**
     * Only people who can see the response in the reports get a message about it.
     *
     * @param bool $isforced Whether the course forces separate groups on its activities.
     * @dataProvider group_modes
     */
    #[DataProvider('group_modes')]
    public function test_recipients(bool $isforced): void {
        $data = $this->getDataGenerator();
        $this->separate_groups($isforced);
        $survey = $this->create_automated_survey([]);
        $recipients = new action_recipients($survey);
        $roles = $recipients->roles();
        $this->assertArrayHasKey('editingteacher', $roles);
        $this->assertArrayNotHasKey('student', $roles);
        $ids = static fn(string $role, int $id): array => array_column($recipients->with_role($role, $id), 'id');
        $respondent = (int) $this->students[0]->id;
        $this->assertEquals([$this->teacher->id], $ids('editingteacher', $respondent));
        $this->assertSame([], $ids('student', $respondent));
        $this->assertSame([], $ids('unknown', $respondent));

        $tutor = $data->create_and_enrol($this->course, 'teacher');
        $this->assertSame([], $ids('teacher', $respondent));
        $this->assertEquals([$tutor->id], $ids('teacher', 0));
        $group = $data->create_group(['courseid' => $this->course->id]);
        $data->create_group_member(['groupid' => $group->id, 'userid' => $tutor->id]);
        $data->create_group_member(['groupid' => $group->id, 'userid' => $respondent]);
        $this->assertEquals([$tutor->id], $ids('teacher', $respondent));

        // Being in the same group for messages is not enough.
        $other = $data->create_and_enrol($this->course, 'teacher');
        $chat = $data->create_group(['courseid' => $this->course->id, 'participation' => 0]);
        $data->create_group_member(['groupid' => $chat->id, 'userid' => $other->id]);
        $data->create_group_member(['groupid' => $chat->id, 'userid' => $respondent]);
        $this->assertEquals([$tutor->id], $ids('teacher', $respondent));
    }

    /**
     * Without names, responses wait until they are enough. The message only has numbers, and only if these are safe.
     */
    public function test_digest(): void {
        global $DB;
        $message = ['body' => 'In {{course.shortname}} {{user.fullname}} {{q_group}}'] + self::MESSAGE;
        $settings = ['anonymity_mode' => 'strict_anonymous', 'kanonymity_min' => 3];
        $survey = $this->create_automated_survey(['actions' => [$message]], $settings);
        $digest = function (): array {
            ob_start();
            (new send_digests())->execute();
            ob_end_clean();
            return array_column($this->messages(), 'fullmessage');
        };
        $entry = static fn(string $group): array => ['q_group' => $group];
        $this->submit_all($survey, [$entry('a'), $entry('a')]);
        $this->assertSame([], $digest());
        $this->submit_all($survey, [$entry('b')]);
        [$text] = $digest();
        $numbers = ['matches' => 2, 'total' => 3, 'limit' => 3];
        $this->assertStringStartsWith("In {$this->course->shortname}", $text);
        $this->assertStringContainsString(get_string('message:digest_hidden', 'mod_academicsurvey', $numbers), $text);
        $this->assertFalse($DB->record_exists('academicsurvey_responses', ['awaits_digest' => 1]));
        $this->assertSame([], $digest());

        $this->submit_all($survey, array_fill(0, 3, $entry('a')));
        [$text] = $digest();
        $numbers['matches'] = 3;
        $this->assertStringContainsString(get_string('message:digest', 'mod_academicsurvey', $numbers), $text);
        $this->submit_all($survey, array_fill(0, 3, $entry('b')));
        $this->assertSame([], $digest());
    }

    /**
     * Another server gets the answers without the name.
     */
    public function test_webhook(): void {
        $this->allow_webhooks();
        $survey = $this->create_automated_survey(['actions' => [self::WEBHOOK]]);
        $history = [];
        ['mock' => $mock] = $this->get_mocked_http_client($history);
        $mock->append(new Response(204));
        $this->submit($survey, 0);
        $this->runAdhocTasks();
        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame(['POST', self::WEBHOOK['url']], [$request->getMethod(), (string) $request->getUri()]);
        $content = json_decode((string) $request->getBody(), true);
        $this->assertSame(['action', 'survey', 'response'], array_keys($content));
        $this->assertSame(['id', 'timesubmitted', 'answers'], array_keys($content['response']));
        $this->assertSame(['q_group' => 'a', 'q_more' => '<b>Hm</b>'], $content['response']['answers']);
    }

    /**
     * Another server gets neither the name of the person nor anything that is worked out from it.
     */
    public function test_webhook_names(): void {
        $this->allow_webhooks();
        $hidden = static fn(string $key, string $field): array => ['key' => $key, 'source' => 'moodle_context', 'field' => $field];
        $survey = $this->create_automated_survey([
            'actions' => [self::WEBHOOK],
            'hiddenVariables' => [
                $hidden('who', 'user.fullname'), $hidden('first', 'user.firstname'), $hidden('course_name', 'course.shortname'),
            ],
            'calculatedFields' => [
                ['key' => 'copy', 'formula' => ['var' => 'who']],
                ['key' => 'copy_of_copy', 'formula' => ['var' => 'copy']],
                ['key' => 'chosen', 'formula' => ['var' => 'q_group']],
            ],
        ]);
        $history = [];
        ['mock' => $mock] = $this->get_mocked_http_client($history);
        $mock->append(new Response(204));
        $this->submit($survey, 0);
        $responses = responses::of_user($survey->record, (int) $this->students[0]->id);
        $stored = json_decode(reset($responses)->answers_json, true);
        $this->runAdhocTasks();
        $answers = json_decode((string) $history[0]['request']->getBody(), true)['response']['answers'];
        $this->assertSame(fullname($this->students[0]), $stored['copy_of_copy']);
        $expected = ['q_group' => 'a', 'q_more' => '<b>Hm</b>', 'course_name' => $this->course->shortname, 'chosen' => 'a'];
        $this->assertEquals($expected, $answers);
    }

    /**
     * Without names, another server only gets numbers.
     */
    public function test_webhook_digest(): void {
        $this->allow_webhooks();
        $survey = $this->create_automated_survey(['actions' => [self::WEBHOOK]], ['anonymity_mode' => 'pseudonymous']);
        $this->submit_all($survey, array_fill(0, 5, ['q_group' => 'a']));
        $history = [];
        ['mock' => $mock] = $this->get_mocked_http_client($history);
        $mock->append(new Response(200));
        $this->assertSame(1, (new action_dispatcher($survey))->digest());
        $this->runAdhocTasks();
        $content = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame(['matches' => 5, 'total' => 5], $content['digest']);
        $this->assertArrayNotHasKey('response', $content);
    }

    /**
     * If the administrator does not allow the address any more, nothing is sent.
     */
    public function test_webhook_forbidden(): void {
        $survey = $this->create_automated_survey(['actions' => [self::WEBHOOK]]);
        $history = [];
        $this->get_mocked_http_client($history);
        $this->submit($survey, 0);
        $this->expectOutputRegex('/not allowed/');
        $this->runAdhocTasks();
        $this->assertSame([], $history);
    }

    /**
     * Only secure addresses on the list are possible.
     */
    public function test_allowed_hosts(): void {
        $this->assertFalse(webhook::is_allowed('https://hooks.example.com/'));
        $this->allow_webhooks();
        $this->assertTrue(webhook::is_enabled());
        foreach (['https://hooks.example.com/a', 'https://HOOKS.example.com:8443', 'https://a.b.example.org'] as $url) {
            $this->assertTrue(webhook::is_allowed($url), $url);
        }
        $others = [
            'http://hooks.example.com', 'https://example.com', 'https://example.org', 'https://badexample.org',
            'https://x@hooks.example.com', 'https://hooks.example.com.evil.net', 'hooks.example.com', 'https:///x', '',
        ];
        foreach ($others as $url) {
            $this->assertFalse(webhook::is_allowed($url), $url);
        }
        set_config('webhookhosts', ' ', 'mod_academicsurvey');
        $this->assertFalse(webhook::is_enabled());
    }

    /**
     * If the other server refuses, the task fails and is tried again. The address stays secret.
     */
    public function test_webhook_error(): void {
        ['mock' => $mock] = $this->get_mocked_http_client();
        $request = new \GuzzleHttp\Psr7\Request('POST', self::WEBHOOK['url']);
        $mock->append(
            new Response(500),
            new Response(302, ['Location' => 'https://internal.example.net']),
            new \GuzzleHttp\Exception\ConnectException('No answer from ' . self::WEBHOOK['url'], $request)
        );
        for ($i = 0; $i < 3; $i++) {
            try {
                webhook::send(self::WEBHOOK['url'], []);
                $this->fail('The server did not accept it.');
            } catch (\moodle_exception $exception) {
                $this->assertSame('error:webhook', $exception->errorcode);
                $this->assertStringContainsString('hooks.example.com', $exception->getMessage());
                $this->assertStringNotContainsString('secret', $exception->getMessage() . $exception->debuginfo);
            }
        }
        $this->assertSame(0, $mock->count());
    }

    /**
     * People get a confirmation without their answers, in all modes, in their language, and once.
     */
    public function test_receipt(): void {
        $data = ['settings' => ['sendReceipt' => true]];
        foreach (anonymity::cases() as $mode) {
            $settings = ['anonymity_mode' => $mode->value, 'edit_window_sec' => 1000];
            $survey = $this->create_automated_survey($data, $settings);
            $this->submit($survey, 0);
            if ($mode !== anonymity::STRICT) {
                $this->submit($survey, 0, 'b', true);
            }
            $messages = $this->messages();
            $this->assertCount(1, $messages);
            $this->assertEquals($this->students[0]->id, $messages[0]->useridto);
            $this->assertStringContainsString('My survey', $messages[0]->subject);
            $this->assertStringNotContainsString('Hm', $messages[0]->fullmessage);
        }
    }
}
