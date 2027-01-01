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

namespace mod_academicsurvey\external;

use PHPUnit\Framework\Attributes\CoversClass;
use core_external\external_api;
use mod_academicsurvey\local\responses;
use mod_academicsurvey\local\survey;
use mod_academicsurvey\survey_testcase;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../survey_testcase.php');

#[CoversClass(get_bootstrap_data::class)]
#[CoversClass(save_draft::class)]
#[CoversClass(submit_response::class)]
#[CoversClass(respondent_parameters::class)]
/**
 * Tests for the services of the page for answering.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\external\get_bootstrap_data
 * @covers     \mod_academicsurvey\external\save_draft
 * @covers     \mod_academicsurvey\external\submit_response
 * @covers     \mod_academicsurvey\external\respondent_parameters
 */
final class respondent_services_test extends survey_testcase {
    /**
     * Call a service like the browser does.
     *
     * @param string $name Name without the prefix.
     * @param array $args Arguments.
     * @return array Result with error, exception and data.
     */
    private function call(string $name, array $args): array {
        global $PAGE, $USER;
        // The page of the last call has its context already.
        $PAGE = new \moodle_page();
        $_POST['sesskey'] = sesskey();
        return external_api::call_external_function("mod_academicsurvey_$name", $args, true);
    }

    /**
     * Arguments with answers.
     *
     * @param survey $survey The survey.
     * @param array $answers Answers.
     * @return array
     */
    private function args(survey $survey, array $answers): array {
        return [
            'cmid' => (int) $survey->cm->id,
            'versionid' => (int) $survey->record->active_version_id,
            'answers' => json_encode($answers),
            'duration' => 60,
            'params' => [['name' => 'src', 'value' => 'mail']],
        ];
    }

    /**
     * Load, save, load again, make a mistake, submit.
     */
    public function test_journey(): void {
        $survey = $this->create_survey();
        $this->setUser($this->students[0]);
        $load = ['cmid' => (int) $survey->cm->id, 'editing' => false];
        $result = $this->call('get_bootstrap_data', $load);
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertSame(['{}', '{"source":"moodle"}'], [$result['data']['answers'], $result['data']['hidden']]);
        $this->assertSame(['course.fullname' => $this->course->fullname], json_decode($result['data']['context'], true));

        $result = $this->call('save_draft', $this->args($survey, ['q_nps' => 9]) + ['pageid' => 'page_2']);
        $this->assertTrue($result['data']['saved']);
        $data = $this->call('get_bootstrap_data', $load)['data'];
        $this->assertSame(['{"q_nps":9}', 'page_2', '{"source":"mail"}'], [$data['answers'], $data['pageid'], $data['hidden']]);

        $result = $this->call('submit_response', $this->args($survey, ['q_nps' => 5]) + ['editing' => false]);
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertEquals([
            'submitted' => false,
            'errors' => [['question' => 'q_improve', 'code' => 'required', 'limit' => null, 'at' => null]],
        ], $result['data']);
        $result = $this->call('submit_response', $this->args($survey, ['q_nps' => 9]) + ['editing' => false]);
        $this->assertEquals(['submitted' => true, 'errors' => []], $result['data']);
        $this->assertSame(1, responses::submissions($survey->id(), (int) $this->students[0]->id));
        $this->assertSame('state:submitted', $this->call('get_bootstrap_data', $load)['exception']->errorcode);
    }

    /**
     * Respondents get no actions, and HTML without scripts, also if a value from the link is part of it.
     */
    public function test_questions(): void {
        $survey = $this->create_survey([], false);
        $content = '<p onclick="x()">Hi <b>{{source}}</b></p><script>x()</script><a href="{{source}}">Link</a>';
        $definition = json_decode(file_get_contents(__DIR__ . '/../fixtures/survey.json'), true);
        $definition['pages'][2]['questions'][0]['content'] = $content;
        $this->generator->create_version($survey->id(), 'published', $definition);
        $this->setUser($this->students[0]);
        $result = $this->call('get_bootstrap_data', ['cmid' => (int) $survey->cm->id, 'editing' => false]);
        $data = json_decode($result['data']['survey'], true);
        $this->assertArrayNotHasKey('actions', $data);
        $this->assertSame($definition['pages'][0]['questions'], $data['pages'][0]['questions']);
        $html = $data['pages'][2]['questions'][0]['content'];
        $this->assertStringContainsString('Hi <b>{{source}}</b>', $html);
        $this->assertStringNotContainsString('x()', $html);
        $this->assertStringNotContainsString('href="{{', $html);
    }

    /**
     * Only people who can open the survey and may answer it get anything.
     */
    public function test_access(): void {
        $survey = $this->create_survey();
        $args = $this->args($survey, ['q_nps' => 9]);
        $calls = [
            'get_bootstrap_data' => ['cmid' => $args['cmid'], 'editing' => false],
            'save_draft' => $args + ['pageid' => ''],
            'submit_response' => $args + ['editing' => false],
        ];
        $outsider = $this->getDataGenerator()->create_user();
        $reader = $this->students[1];
        $role = $this->getDataGenerator()->create_role();
        assign_capability('mod/academicsurvey:submit', CAP_PROHIBIT, $role, $survey->context->id);
        role_assign($role, $reader->id, $survey->context->id);
        foreach ($calls as $name => $callargs) {
            $this->setUser($outsider);
            $this->assertSame('requireloginerror', $this->call($name, $callargs)['exception']->errorcode, $name);
            $this->setUser($reader);
            $this->assertSame('nopermissions', $this->call($name, $callargs)['exception']->errorcode, $name);
        }
        $this->assertFalse(responses::exist($survey->id()));
    }

    /**
     * Every text the apps ask for exists, and they ask for all.
     */
    public function test_strings(): void {
        $script = file_get_contents(__DIR__ . '/../../amd/src/boot.js');
        $existing = array_keys(get_string_manager()->load_component_strings('mod_academicsurvey', 'en'));
        foreach (['STRINGS' => 'player:', 'BUILDER_STRINGS' => 'builder:', 'REPORT_STRINGS' => 'report:'] as $list => $prefix) {
            $this->assertSame(1, preg_match("/const $list = \\[(.*?)\\];/s", $script, $match));
            preg_match_all("/'([a-z_]+)'/", $match[1], $names);
            $texts = array_filter($existing, static fn(string $name): bool => str_starts_with($name, $prefix));
            $expected = array_map(static fn(string $name): string => substr($name, strlen($prefix)), $texts);
            $this->assertEqualsCanonicalizing(array_values($expected), $names[1]);
        }
    }

    /**
     * A survey that is hidden while somebody answers takes nothing more, and gives nothing away.
     */
    public function test_hidden_while_answering(): void {
        $survey = $this->create_survey();
        $args = $this->args($survey, ['q_nps' => 9]);
        $this->setUser($this->students[0]);
        $this->assertTrue($this->call('save_draft', $args + ['pageid' => ''])['data']['saved']);
        set_coursemodule_visible($survey->cm->id, 0);
        get_fast_modinfo(0, 0, true);
        $calls = [
            'get_bootstrap_data' => ['cmid' => $args['cmid'], 'editing' => false],
            'save_draft' => $args + ['pageid' => ''],
            'submit_response' => $args + ['editing' => false],
        ];
        foreach ($calls as $name => $callargs) {
            $this->assertSame('requireloginerror', $this->call($name, $callargs)['exception']->errorcode, $name);
        }
        $this->assertSame(0, responses::submissions($survey->id(), (int) $this->students[0]->id));
        set_coursemodule_visible($survey->cm->id, 1);
        get_fast_modinfo(0, 0, true);
        $this->assertTrue($this->call('submit_response', $calls['submit_response'])['data']['submitted']);
    }

    /**
     * The first tab still knows the survey after the second has submitted it. It can neither submit nor save again.
     */
    public function test_two_tabs(): void {
        global $DB;
        foreach (['identified', 'pseudonymous', 'strict_anonymous'] as $mode) {
            $survey = $this->create_survey(['anonymity_mode' => $mode]);
            $args = $this->args($survey, ['q_nps' => 9]);
            $this->setUser($this->students[0]);
            $this->assertTrue($this->call('submit_response', $args + ['editing' => false])['data']['submitted']);
            $late = $this->args($survey, ['q_nps' => 10]);
            foreach (['submit_response' => ['editing' => false], 'save_draft' => ['pageid' => '']] as $name => $more) {
                $this->assertSame('state:submitted', $this->call($name, $late + $more)['exception']->errorcode, "$mode $name");
            }
            $stored = $DB->get_records('academicsurvey_responses', ['academicsurveyid' => $survey->id()]);
            $this->assertCount(1, $stored);
            $this->assertSame(9, json_decode(reset($stored)->answers_json, true)['q_nps']);
        }
    }
}
