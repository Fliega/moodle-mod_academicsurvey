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

use core_external\external_api;
use mod_academicsurvey\survey_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(get_analytics::class)]
#[CoversClass(get_crosstab::class)]
#[CoversClass(get_comments::class)]
#[CoversClass(tag_text_response::class)]
#[CoversClass(report_service::class)]
/**
 * Tests for the services of the reports.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\external\get_analytics
 * @covers     \mod_academicsurvey\external\get_crosstab
 * @covers     \mod_academicsurvey\external\get_comments
 * @covers     \mod_academicsurvey\external\tag_text_response
 * @covers     \mod_academicsurvey\external\report_service
 */
final class report_services_test extends survey_testcase {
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
     * Call a service that has to work.
     *
     * @param string $name Name without the prefix.
     * @param array $args Arguments.
     * @return array Report.
     */
    private function report(string $name, array $args): array {
        $result = $this->call($name, $args);
        $this->assertFalse($result['error'], json_encode($result));
        return json_decode($result['data']['report'], true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * Look at the results and tag a text.
     */
    public function test_journey(): void {
        $survey = $this->create_survey(['kanonymity_min' => 2]);
        $answers = ['q_nps' => 3, 'q_improve' => ['pacing'], 'q_why' => 'It is "fast" & <b>'];
        $this->submit_all($survey, [$answers, $answers]);
        $cmid = ['cmid' => (int) $survey->cm->id];
        $this->assertSame(2, $this->report('get_analytics', $cmid)['responses']);
        $filter = ['filter' => ['quality' => 'good', 'from' => 0]];
        $this->assertSame(2, $this->report('get_analytics', $cmid + $filter)['responses']);
        $report = $this->report('get_crosstab', $cmid + $filter + ['item' => 'q_nps', 'split' => 'q_improve']);
        $this->assertSame(2, $report['groups'][0]['answered']);
        $item = ['item' => 'q_why'];
        $comment = $this->report('get_comments', $cmid + $filter + $item)['comments'][0];
        $this->assertSame($answers['q_why'], $comment['text']);
        $args = $cmid + $item + ['reference' => $comment['reference'], 'tags' => ['Pace', 'n<30 & more']];
        $this->assertSame(['tags' => ['Pace', 'n<30 & more']], $this->report('tag_text_response', $args));
        $this->assertSame(1, $this->report('get_comments', $cmid + $filter + $item + ['tag' => 'Pace', 'page' => 0])['count']);
        $wrong = $this->call('get_analytics', $cmid + ['filter' => ['quality' => 'best']]);
        $this->assertSame('invalidparameter', $wrong['exception']->errorcode);
    }

    /**
     * Only people who may see reports get anything.
     */
    public function test_access(): void {
        $survey = $this->create_survey();
        $common = ['cmid' => (int) $survey->cm->id, 'filter' => []];
        $calls = [
            'get_analytics' => $common,
            'get_crosstab' => $common + ['item' => 'q_nps', 'split' => 'q_improve'],
            'get_comments' => $common + ['item' => 'q_why'],
            'tag_text_response' => ['cmid' => $common['cmid'], 'item' => 'q_why', 'reference' => 'a', 'tags' => []],
        ];
        foreach ($calls as $name => $args) {
            $this->setUser($this->students[0]);
            $this->assertSame('nopermissions', $this->call($name, $args)['exception']->errorcode, $name);
            $this->setUser($this->getDataGenerator()->create_user());
            $this->assertSame('requireloginerror', $this->call($name, $args)['exception']->errorcode, $name);
        }
    }

    /**
     * A tutor can choose the own group, but no other one: not that of a colleague, not one for messages, not one of another course.
     */
    public function test_groups_of_others(): void {
        $data = $this->getDataGenerator();
        $this->separate_groups(true);
        $survey = $this->create_survey(['kanonymity_min' => 1]);
        $people = $this->submit_all($survey, [['q_nps' => 9], ['q_nps' => 9], ['q_nps' => 2, 'q_improve' => ['pacing']]]);
        $tutor = $data->create_and_enrol($this->course, 'teacher');
        $create = function (array $more, array $members) use ($data): int {
            $group = $data->create_group($more + ['courseid' => $this->course->id]);
            foreach ($members as $id) {
                $data->create_group_member(['groupid' => $group->id, 'userid' => $id]);
            }
            return (int) $group->id;
        };
        $own = $create(['name' => 'Own'], [$tutor->id, $people[0]]);
        $colleague = $create(['name' => 'Colleague'], [$people[2]]);
        $chat = $create(['name' => 'Chat', 'participation' => 0], [$tutor->id, $people[1], $people[2]]);
        $foreign = $create(['name' => 'Foreign', 'courseid' => $data->create_course()->id], []);

        $this->setUser($tutor);
        $cmid = ['cmid' => (int) $survey->cm->id];
        $this->assertSame(1, $this->report('get_analytics', $cmid + ['filter' => ['group' => $own]])['responses']);
        $menu = array_column($this->report('get_analytics', $cmid)['menus']['groups'], 'name');
        $this->assertSame(['Own'], $menu);
        foreach ([$colleague, $chat, $foreign] as $group) {
            $calls = [
                'get_analytics' => [],
                'get_comments' => ['item' => 'q_why'],
                'get_crosstab' => ['item' => 'q_nps', 'split' => 'q_improve'],
            ];
            foreach ($calls as $name => $more) {
                $result = $this->call($name, $cmid + ['filter' => ['group' => $group]] + $more);
                $this->assertSame('invalidparameter', $result['exception']->errorcode ?? null, "$name $group");
            }
        }
    }
}
