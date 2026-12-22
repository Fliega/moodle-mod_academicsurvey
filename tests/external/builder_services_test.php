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

declare(strict_types=1);

namespace mod_academicsurvey\external;

use PHPUnit\Framework\Attributes\CoversClass;
use core_external\external_api;
use mod_academicsurvey\local\browser_definition;
use mod_academicsurvey\local\persona;
use mod_academicsurvey\local\responses;
use mod_academicsurvey\local\survey;
use mod_academicsurvey\survey_testcase;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../survey_testcase.php');

#[CoversClass(builder_service::class)]
#[CoversClass(get_builder_data::class)]
#[CoversClass(save_version::class)]
#[CoversClass(preview_version::class)]
#[CoversClass(persona::class)]
#[CoversClass(browser_definition::class)]
/**
 * Tests for the services of the page for editing questions.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\external\builder_service
 * @covers     \mod_academicsurvey\external\get_builder_data
 * @covers     \mod_academicsurvey\external\save_version
 * @covers     \mod_academicsurvey\external\preview_version
 * @covers     \mod_academicsurvey\local\persona
 * @covers     \mod_academicsurvey\local\browser_definition
 */
final class builder_services_test extends survey_testcase {
    /**
     * Call a service like the browser does.
     *
     * @param string $name Name without the prefix.
     * @param array $args Arguments.
     * @return array Result with error, exception and data.
     */
    private function call(string $name, array $args): array {
        global $PAGE;
        // The page of the last call has its context already.
        $PAGE = new \moodle_page();
        $_POST['sesskey'] = sesskey();
        return external_api::call_external_function("mod_academicsurvey_$name", $args, true);
    }

    /**
     * Questions that show what the site knows about the person.
     *
     * @return string JSON.
     */
    private function questions(): string {
        return json_encode([
            'schemaVersion' => 1,
            'hiddenVariables' => [
                ['key' => 'role', 'source' => 'moodle_context', 'field' => 'user.role'],
                ['key' => 'source', 'source' => 'url_param', 'param' => 'src'],
            ],
            'pages' => [['id' => 'page_1', 'questions' => [
                [
                    'key' => 'info', 'type' => 'section_info', 'label' => '',
                    'content' => '<p onclick="x()">Hi</p><script>x()</script>',
                ],
                ['key' => 'q_1', 'type' => 'nps', 'label' => 'How was {{user.group}}?'],
            ]]],
            'actions' => [[
                'id' => 'a', 'type' => 'moodle_message', 'targetRole' => 'editingteacher', 'subject' => 'S', 'body' => 'B',
            ]],
        ]);
    }

    /**
     * The page knows whom messages can go to and how full the limits are. Actions that cannot work are problems.
     */
    public function test_automation(): void {
        $survey = $this->create_survey([], false);
        $cmid = (int) $survey->cm->id;
        $data = $this->call('get_builder_data', ['cmid' => $cmid])['data'];
        $this->assertContains('editingteacher', array_column($data['recipients'], 'id'));
        $this->assertNotContains('student', array_column($data['recipients'], 'id'));
        $this->assertSame([false, true, []], [$data['webhooks'], $data['named'], $data['limits']]);

        $questions = json_decode($this->questions(), true);
        $questions['quotas'] = [['key' => 'all', 'label' => 'All', 'target' => 5, 'action' => 'close_survey']];
        $wrong = $questions;
        $wrong['actions'][0]['targetRole'] = 'student';
        $wrong['actions'][] = ['id' => 'b', 'type' => 'webhook', 'url' => 'https://hooks.example.com'];
        $args = ['cmid' => $cmid, 'survey' => json_encode($wrong), 'revision' => $data['revision'], 'publish' => true];
        $data = $this->call('save_version', $args)['data'];
        $this->assertSame([true, false], [$data['saved'], $data['published']]);
        $codes = array_column($data['problems'], 'code', 'path');
        $this->assertSame(['actions.0.targetRole' => 'norole', 'actions.1.url' => 'nowebhook'], $codes);

        set_config('webhooks', 1, 'mod_academicsurvey');
        set_config('webhookhosts', 'hooks.example.com', 'mod_academicsurvey');
        $questions['actions'][] = $wrong['actions'][1];
        $args = ['survey' => json_encode($questions), 'revision' => $data['revision']] + $args;
        $data = $this->call('save_version', $args)['data'];
        $this->assertSame([true, []], [$data['published'], $data['problems']]);
        $this->assertSame([['key' => 'all', 'isfull' => false, 'taken' => 0]], $data['limits']);
    }

    /**
     * Load, save, publish.
     */
    public function test_journey(): void {
        $survey = $this->create_survey([], false);
        $cmid = (int) $survey->cm->id;
        $result = $this->call('get_builder_data', ['cmid' => $cmid]);
        $this->assertFalse($result['error'], json_encode($result));
        $data = $result['data'];
        $this->assertSame(['{}', [], 0, true], [$data['used'], $data['locked'], $data['version'], $data['urlparams']]);
        $this->assertContains('user.fullname', array_column($data['fields'], 'id'));
        $this->assertContains('Student', array_column($data['roles'], 'name'));

        $args = ['cmid' => $cmid, 'survey' => $this->questions(), 'revision' => $data['revision'], 'publish' => true];
        $result = $this->call('save_version', $args);
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertSame([true, true, 1, []], [
            $result['data']['saved'], $result['data']['published'], $result['data']['version'], $result['data']['problems'],
        ]);
        $args['survey'] = '{}';
        $this->assertSame('error:conflict', $this->call('save_version', $args)['exception']->errorcode);
        $args['revision'] = $result['data']['revision'];
        $data = $this->call('save_version', $args)['data'];
        $this->assertFalse($data['saved']);
        $this->assertSame(['schemaVersion', 'missing', true], array_values(array_intersect_key(
            $data['problems'][0],
            ['path' => 1, 'code' => 1, 'blocksdraft' => 1]
        )));
        $used = json_decode($this->call('get_builder_data', ['cmid' => $cmid])['data']['used'], true);
        $this->assertSame('nps', $used['q_1']['type']);
    }

    /**
     * The privacy mode limits what can be chosen.
     */
    public function test_fields_of_anonymous_surveys(): void {
        $survey = $this->create_survey(['anonymity_mode' => 'strict_anonymous'], false);
        $data = $this->call('get_builder_data', ['cmid' => (int) $survey->cm->id])['data'];
        $this->assertFalse($data['urlparams']);
        $this->assertSame(['course.shortname', 'course.fullname'], array_column($data['fields'], 'id'));
    }

    /**
     * A test uses the chosen role, group and link, cleans the HTML and stores nothing.
     */
    public function test_preview(): void {
        global $DB;
        $survey = $this->create_survey([], false);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id, 'name' => 'Lab & more']);
        $args = [
            'cmid' => (int) $survey->cm->id,
            'survey' => $this->questions(),
            'roleid' => (int) $DB->get_field('role', 'id', ['shortname' => 'student']),
            'groupid' => (int) $group->id,
            'params' => [['name' => 'src', 'value' => 'mail']],
        ];
        $result = $this->call('preview_version', $args);
        $this->assertFalse($result['error'], json_encode($result));
        $data = $result['data'];
        $this->assertSame(['none', '{}', 0], [$data['drafts'], $data['answers'], $data['versionid']]);
        $this->assertSame(['role' => 'Student', 'source' => 'mail'], json_decode($data['hidden'], true));
        $this->assertSame(['user.group' => 'Lab & more'], json_decode($data['context'], true));
        $questions = json_decode($data['survey'], true);
        $this->assertArrayNotHasKey('actions', $questions);
        $this->assertStringNotContainsString('x()', $questions['pages'][0]['questions'][0]['content']);
        $this->assertSame(0, $DB->count_records('academicsurvey_versions', ['academicsurveyid' => $survey->id()]));
        $this->assertFalse(responses::exist($survey->id()));

        $other = $this->getDataGenerator()->create_group(['courseid' => $this->getDataGenerator()->create_course()->id]);
        $wrong = [['groupid' => (int) $other->id], ['roleid' => -1]];
        foreach ($wrong as $change) {
            $this->assertSame('invalidparameter', $this->call('preview_version', $change + $args)['exception']->errorcode);
        }
        $broken = $this->call('preview_version', ['survey' => '{}'] + $args);
        $this->assertSame('error:previewproblems', $broken['exception']->errorcode);
    }

    /**
     * With separate groups, teachers without access to all of them only find their own.
     */
    public function test_groups(): void {
        global $DB;
        $data = $this->getDataGenerator();
        $DB->set_field('course', 'groupmode', SEPARATEGROUPS, ['id' => $this->course->id]);
        rebuild_course_cache((int) $this->course->id, true);
        $own = $data->create_group(['courseid' => $this->course->id, 'name' => 'Own']);
        $data->create_group(['courseid' => $this->course->id, 'name' => 'Other']);
        $data->create_group_member(['groupid' => $own->id, 'userid' => $this->teacher->id]);
        $survey = $this->create_survey([], false);
        $this->assertEqualsCanonicalizing(['Own', 'Other'], array_values(persona::groups($survey)));
        $role = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $role, $survey->context->id, true);
        $this->assertSame(['Own'], array_values(persona::groups($survey)));
    }

    /**
     * Only people who may edit the questions get anything.
     */
    public function test_access(): void {
        $survey = $this->create_survey();
        $cmid = (int) $survey->cm->id;
        $calls = [
            'get_builder_data' => ['cmid' => $cmid],
            'save_version' => ['cmid' => $cmid, 'survey' => '{}', 'revision' => '', 'publish' => true],
            'preview_version' => ['cmid' => $cmid, 'survey' => '{}', 'roleid' => 0, 'groupid' => 0],
        ];
        foreach ($calls as $name => $args) {
            $this->setUser($this->students[0]);
            $this->assertSame('nopermissions', $this->call($name, $args)['exception']->errorcode, $name);
            $this->setUser($this->getDataGenerator()->create_user());
            $this->assertSame('requireloginerror', $this->call($name, $args)['exception']->errorcode, $name);
        }
    }
}
