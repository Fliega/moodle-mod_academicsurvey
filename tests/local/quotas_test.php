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
use mod_academicsurvey\local\logic\answer_values;
use mod_academicsurvey\survey_testcase;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../survey_testcase.php');

#[CoversClass(quotas::class)]
#[CoversClass(answer_values::class)]
#[CoversClass(attempt::class)]
/**
 * Tests for limits for the number of responses.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\quotas
 * @covers     \mod_academicsurvey\local\logic\answer_values
 * @covers     \mod_academicsurvey\local\attempt
 */
final class quotas_test extends survey_testcase {
    /** Rule for people who have chosen A. */
    private const CHOSE_A = ['==' => [['var' => 'q_group'], 'a']];

    /**
     * Counters of a survey.
     *
     * @param survey $survey The survey.
     * @return int[] By key.
     */
    private function counts(survey $survey): array {
        global $DB;
        $conditions = ['academicsurveyid' => $survey->id()];
        $counts = $DB->get_records_menu('academicsurvey_quotas', $conditions, 'id', 'quota_key, current_count');
        return array_map(intval(...), $counts);
    }

    /**
     * Submit answers as a student.
     *
     * @param survey $survey The survey.
     * @param int $student Index of the student.
     * @param string $group Answer to the first question.
     * @param bool $editing Whether to change the response.
     */
    private function submit(survey $survey, int $student, string $group, bool $editing = false): void {
        $answers = $this->answers($survey, ['q_group' => $group, 'q_more' => 'More']);
        $this->assertSame([], $this->attempt($survey, $student, 'submit', [$answers], $editing));
    }

    /**
     * Stored answers of a student.
     *
     * @param survey $survey The survey.
     * @param int $student Index of the student.
     * @return array
     */
    private function stored(survey $survey, int $student): array {
        $responses = responses::of_user($survey->record, (int) $this->students[$student]->id);
        return json_decode(reset($responses)->answers_json, true);
    }

    /**
     * A limit for everybody closes the survey. Nobody gets in who has started before.
     */
    public function test_close(): void {
        $this->preventResetByRollback();
        $quota = ['key' => 'all', 'label' => 'All', 'target' => 1, 'action' => 'close_survey'];
        $survey = $this->create_automated_survey(['quotas' => [$quota]]);
        $late = fn(attempt $attempt): array => [
            $this->submit($survey, 0, 'a'),
            $attempt->submit($this->answers($survey, ['q_group' => 'a', 'q_more' => 'Late'])),
        ];
        try {
            attempt::run($survey, (int) $this->students[1]->id, false, $late);
            $this->fail('The survey is full.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('state:full', $exception->errorcode);
        }
        $this->assertSame(['all' => 1], $this->counts($survey));
        $this->assertSame([], responses::of_user($survey->record, (int) $this->students[1]->id));
        $this->assertSame(0, responses::submissions($survey->id(), (int) $this->students[1]->id));
        $this->assertSame(survey_state::SUBMITTED, $survey->state_for((int) $this->students[0]->id));
        $this->assertSame(survey_state::FULL, $survey->state_for((int) $this->students[2]->id));
        $this->expectExceptionMessage(get_string('state:full', 'mod_academicsurvey'));
        $this->submit($survey, 2, 'b');
    }

    /**
     * People for whom there are enough responses skip the rest. Their response is stored, but does not count.
     */
    public function test_skip(): void {
        $quota = ['key' => 'a', 'label' => 'A', 'rule' => self::CHOSE_A, 'target' => 1, 'action' => 'skip_to_end'];
        $survey = $this->create_automated_survey(['quotas' => [$quota]]);
        $data = $this->attempt($survey, 1, 'data', [[]]);
        $this->assertArrayNotHasKey('quotas', $data['survey']);
        $this->assertArrayNotHasKey('logic', $data['survey']['pages'][1]['questions'][0]);
        $this->submit($survey, 0, 'a');
        $data = $this->attempt($survey, 1, 'data', [[]]);
        $this->assertSame(['!' => [self::CHOSE_A]], $data['survey']['pages'][1]['questions'][0]['logic']['visibleIf']);

        $this->submit($survey, 1, 'a');
        $this->submit($survey, 2, 'b');
        $this->assertSame(['a' => 1], $this->counts($survey));
        $this->assertSame('More', $this->stored($survey, 0)['q_more']);
        $this->assertArrayNotHasKey('q_more', $this->stored($survey, 1));
        $this->assertSame('More', $this->stored($survey, 2)['q_more']);
    }

    /**
     * Whoever loses the last place to somebody else takes none at all, also not in other limits.
     */
    public function test_take(): void {
        $survey = $this->create_automated_survey(['quotas' => [
            ['key' => 'all', 'label' => 'All', 'target' => 5, 'action' => 'close_survey'],
            ['key' => 'a', 'label' => 'A', 'rule' => self::CHOSE_A, 'target' => 1, 'action' => 'skip_to_end'],
        ]]);
        $quotas = new quotas($survey->record);
        $values = new answer_values(['q_group' => 'a']);
        $this->assertSame([['all', 'a'], []], $quotas->take($values, [], []));
        [$counted, $missed] = $quotas->take($values, [], []);
        $this->assertSame([[], ['a']], [$counted, array_keys($missed)]);
        $this->assertSame(['all' => 1, 'a' => 1], $this->counts($survey));
        $this->assertSame([['all'], []], $quotas->take($values, $missed, []));
        $this->assertSame(['all' => 2, 'a' => 1], $this->counts($survey));
    }

    /**
     * Changing the answers moves the response to another limit. It keeps its places in those that are full by now.
     */
    public function test_editing(): void {
        $quota = static fn(string $key): array => [
            'key' => $key, 'label' => $key, 'rule' => ['==' => [['var' => 'q_group'], $key]], 'target' => 1,
            'action' => 'skip_to_end',
        ];
        $survey = $this->create_automated_survey(['quotas' => [$quota('a'), $quota('b')]], ['edit_window_sec' => 1000]);
        $this->submit($survey, 0, 'a');
        $this->submit($survey, 0, 'a', true);
        $this->assertSame('More', $this->stored($survey, 0)['q_more']);
        $this->assertSame(['a' => 1, 'b' => 0], $this->counts($survey));
        $this->submit($survey, 0, 'b', true);
        $this->assertSame(['a' => 0, 'b' => 1], $this->counts($survey));

        responses::delete_of_user($survey->record, (int) $this->students[0]->id);
        $this->assertSame(['a' => 0, 'b' => 0], $this->counts($survey));
    }

    /**
     * Publishing counts the responses there are, if a limit is new or counts others than before.
     */
    public function test_publish(): void {
        global $DB;
        $survey = $this->create_automated_survey([], ['anonymity_mode' => 'pseudonymous']);
        $this->submit($survey, 0, 'a');
        $this->submit($survey, 1, 'b');
        $all = ['key' => 'x', 'label' => 'All', 'target' => 9, 'action' => 'close_survey'];
        $survey = $this->publish_automation($survey, ['quotas' => [$all]]);
        $this->assertSame(['x' => 2], $this->counts($survey));
        $some = ['rule' => self::CHOSE_A] + $all;
        $survey = $this->publish_automation($survey, ['quotas' => [$some, ['key' => 'y'] + $all]]);
        $this->assertSame(['x' => 1, 'y' => 2], $this->counts($survey));
        $counted = $DB->get_fieldset_sql('SELECT counted_quotas FROM {academicsurvey_responses} ORDER BY id');
        $this->assertSame(['x,y', 'y'], $counted);
        $survey = $this->publish_automation($survey, []);
        $this->assertSame([], $this->counts($survey));
    }

    /**
     * Publish other limits in the way teachers do it.
     *
     * @param survey $survey The survey.
     * @param array[] $quotas Limits.
     * @return string[] Codes of the problems by path. None if the limits are published.
     */
    private function publish(survey $survey, array $quotas): array {
        $builder = new builder($survey);
        ['survey' => $json, 'revision' => $revision] = $builder->load();
        $json = json_encode(['quotas' => $quotas] + json_decode($json, true));
        $result = $builder->save($json, $revision, true, (int) $this->teacher->id);
        $this->assertSame(!$result['problems'], $result['published']);
        return array_column($result['problems'], 'code', 'path');
    }

    /**
     * Without names, limits with a condition cannot be used to find out what people have answered.
     */
    public function test_check(): void {
        $some = ['key' => 'a', 'label' => 'A', 'rule' => self::CHOSE_A, 'target' => 4, 'action' => 'close_survey'];
        $all = ['key' => 'all', 'label' => 'All', 'target' => 9, 'action' => 'close_survey'];
        $chosenb = ['rule' => ['==' => [['var' => 'q_group'], 'b']]];
        foreach (['pseudonymous', 'strict_anonymous'] as $mode) {
            $survey = $this->create_automated_survey([], ['anonymity_mode' => $mode, 'kanonymity_min' => 4]);
            $this->assertSame(['quotas.0.target' => 'range'], $this->publish($survey, [['target' => 2] + $some]), $mode);
            $this->assertSame(['quotas.0.target' => 'range'], $this->publish($survey, [['target' => 3] + $some]), $mode);
            $this->assertSame([], $this->publish($survey, [$some]), $mode);
            $survey = survey::from_cmid((int) $survey->cm->id);
            $this->submit($survey, 0, 'a');

            $locked = ['quotas.0.rule' => 'locked'];
            $this->assertSame($locked, $this->publish($survey, [$chosenb + $some]), $mode);
            $this->assertSame($locked, $this->publish($survey, [['target' => 5] + $some]), $mode);
            $this->assertSame(['quotas.1.rule' => 'locked'], $this->publish($survey, [$some, ['key' => 'b'] + $some]), $mode);
            $this->assertSame(['a' => 1], $this->counts($survey), $mode);

            // Limits for everybody say nothing about answers, and those that are there already can stay or go.
            $this->assertSame([], $this->publish($survey, [['label' => 'Other'] + $some, $all]), $mode);
            $this->assertSame(['a' => 1, 'all' => 1], $this->counts($survey), $mode);
            $this->assertSame([], $this->publish($survey, [['target' => 5] + $all]), $mode);
            $this->assertSame($locked, $this->publish($survey, [$some]), $mode);
        }
    }

    /**
     * With names, teachers can change limits at any time.
     */
    public function test_check_named(): void {
        $some = ['key' => 'a', 'label' => 'A', 'rule' => self::CHOSE_A, 'target' => 1, 'action' => 'skip_to_end'];
        $survey = $this->create_automated_survey([]);
        $this->submit($survey, 0, 'a');
        $this->assertSame([], $this->publish($survey, [$some]));
        $this->assertSame(['a' => 1], $this->counts($survey));
    }

    /**
     * An anonymous response does not say for which limits it counts.
     */
    public function test_strict(): void {
        global $DB;
        $quota = ['key' => 'a', 'label' => 'A', 'rule' => self::CHOSE_A, 'target' => 3, 'action' => 'close_survey'];
        $survey = $this->create_automated_survey(['quotas' => [$quota]], ['anonymity_mode' => 'strict_anonymous']);
        $this->submit($survey, 0, 'a');
        (new quotas($survey->record))->count_all();
        $this->assertSame(['a' => 1], $this->counts($survey));
        $this->assertNull($DB->get_field('academicsurvey_responses', 'counted_quotas', ['academicsurveyid' => $survey->id()]));
    }

    /**
     * How many people have given an answer is only shown where reports would show it.
     */
    public function test_progress(): void {
        $quotas = [
            ['key' => 'all', 'label' => 'All', 'target' => 1, 'action' => 'hide_branch', 'page' => 'p2'],
            ['key' => 'a', 'label' => 'A', 'rule' => self::CHOSE_A, 'target' => 3, 'action' => 'close_survey'],
        ];
        $expected = static fn(?int $taken): array => [
            ['key' => 'all', 'isfull' => true, 'taken' => 1],
            ['key' => 'a', 'isfull' => false, 'taken' => $taken],
        ];
        foreach ([['identified', 2, 1], ['identified', 3, null], ['pseudonymous', 3, null]] as [$mode, $smallest, $taken]) {
            $settings = ['anonymity_mode' => $mode, 'kanonymity_min' => $smallest];
            $survey = $this->create_automated_survey(['quotas' => $quotas], $settings);
            $this->submit($survey, 0, 'a');
            $this->submit($survey, 1, 'b');
            $this->assertSame($expected($taken), quotas::progress($survey), "$mode $smallest");
        }
    }
}
