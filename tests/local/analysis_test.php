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
use mod_academicsurvey\local\schema\definition;
use mod_academicsurvey\survey_testcase;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../survey_testcase.php');

#[CoversClass(quality_checker::class)]
#[CoversClass(answer_index::class)]
/**
 * Tests for what is worked out from a response: quality flags and the rows for reports.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\quality_checker
 * @covers     \mod_academicsurvey\local\answer_index
 */
final class analysis_test extends survey_testcase {
    /**
     * Definition with one page.
     *
     * @param array[] $questions Questions.
     * @param array[] $calculated Calculated fields.
     * @return definition
     */
    private function definition(array $questions, array $calculated = []): definition {
        foreach ($questions as &$question) {
            $question += ['label' => 'Question'];
        }
        return new definition(['pages' => [['id' => 'p1', 'questions' => $questions]], 'calculatedFields' => $calculated]);
    }

    /**
     * Two seconds for each question that is shown are enough. Texts without an answer take no time.
     */
    public function test_speeder(): void {
        $definition = $this->definition([
            ['key' => 'a', 'type' => 'nps'],
            ['key' => 'b', 'type' => 'nps'],
            ['key' => 'c', 'type' => 'nps', 'logic' => ['visibleIf' => ['==' => [['var' => 'a'], 1]]]],
            ['key' => 'd', 'type' => 'section_info'],
        ]);
        $evaluation = logic_evaluator::evaluate($definition, ['a' => 2]);
        $this->assertSame('speeder', quality_checker::analyze($definition, $evaluation, 3));
        $this->assertSame('none', quality_checker::analyze($definition, $evaluation, 4));
    }

    /**
     * The same answer in five rows is suspicious, less or different answers are not.
     */
    public function test_straightliner(): void {
        $entry = static fn(string $key): array => ['key' => $key, 'label' => $key];
        $keys = static fn(array $names): array => array_map($entry, $names);
        $rows = ['r1', 'r2', 'r3', 'r4', 'r5'];
        foreach ([false, true] as $multiple) {
            $definition = $this->definition([[
                'key' => 'm', 'type' => 'likert_matrix', 'rows' => $keys($rows), 'options' => $keys(['x', 'y']),
                'config' => ['multiple' => $multiple],
            ]]);
            $same = array_fill_keys($rows, $multiple ? ['x', 'y'] : 'x');
            $cases = [
                'straightliner' => $same,
                'none' => ['r5' => $multiple ? ['x'] : 'y'] + $same,
            ];
            foreach ($cases as $expected => $answer) {
                $evaluation = logic_evaluator::evaluate($definition, ['m' => $answer]);
                $this->assertSame($expected, quality_checker::analyze($definition, $evaluation, 60));
            }
            $evaluation = logic_evaluator::evaluate($definition, ['m' => array_slice($same, 0, 4)]);
            $this->assertSame('none', quality_checker::analyze($definition, $evaluation, 60));
            $evaluation = logic_evaluator::evaluate($definition, ['m' => $same]);
            $this->assertSame('speeder,straightliner', quality_checker::analyze($definition, $evaluation, 0));
        }
    }

    /**
     * Each type has its own rows, and large numbers fit into the table.
     */
    public function test_rows(): void {
        global $DB;
        $options = [
            ['key' => 'x', 'label' => 'X', 'code' => 1.5],
            ['key' => 'y', 'label' => 'Y', 'hasTextInput' => true],
        ];
        $rows = [['key' => 'r1', 'label' => 'R1'], ['key' => 'r2', 'label' => 'R2'], ['key' => 'r3', 'label' => 'R3']];
        $big = 123456789012345;
        $definition = $this->definition([
            ['key' => 'one', 'type' => 'single_choice', 'options' => $options],
            ['key' => 'many', 'type' => 'multi_choice', 'options' => $options],
            ['key' => 'grid', 'type' => 'likert_matrix', 'rows' => $rows, 'options' => $options, 'config' => ['multiple' => true]],
            ['key' => 'scale', 'type' => 'slider', 'config' => ['min' => 0, 'max' => $big]],
            ['key' => 'word', 'type' => 'short_text'],
            ['key' => 'number', 'type' => 'short_text', 'validation' => ['format' => 'number']],
            ['key' => 'text', 'type' => 'long_text'],
            ['key' => 'info', 'type' => 'section_info'],
            ['key' => 'open', 'type' => 'nps'],
        ], [
            ['key' => 'twice', 'formula' => ['*' => [['var' => 'number'], 2]]],
        ]);
        $evaluation = logic_evaluator::evaluate($definition, [
            'one' => 'x', 'many' => ['y', 'x'], 'many:y' => 'Extra', 'grid' => ['r1' => ['x'], 'r3' => ['x', 'y']],
            'scale' => $big, 'word' => '12', 'number' => '2.123456', 'text' => "a\nb",
        ]);
        $this->assertSame([], $evaluation->errors);
        $rows = answer_index::rows($definition, $evaluation, ['source' => 'mail']);
        $this->assertEquals([
            ['one', 0, 'x', 1.5, null],
            ['many', 0, 'x', 1.5, null],
            ['many', 0, 'y', null, 'Extra'],
            ['grid', 1, 'x', 1.5, null],
            ['grid', 3, 'x', 1.5, null],
            ['grid', 3, 'y', null, null],
            ['scale', 0, null, $big, null],
            ['word', 0, null, null, '12'],
            ['number', 0, null, 2.1235, '2.123456'],
            ['text', 0, null, null, "a\nb"],
            ['source', 0, null, null, 'mail'],
            ['twice', 0, null, 4.2469, null],
        ], array_map('array_values', $rows));
        $common = ['response_id' => 1, 'academicsurveyid' => 1, 'course_id' => 1, 'submitted_at' => 1];
        $DB->insert_records('academicsurvey_ans_items', array_map(static fn(array $row): array => $row + $common, $rows));
        $this->assertEquals($big, $DB->get_field('academicsurvey_ans_items', 'numeric_val', ['question_key' => 'scale']));
        $empty = logic_evaluator::evaluate($definition, []);
        $this->assertSame([], answer_index::rows($definition, $empty, []));
    }

    /**
     * Rankings, tables, points and files have several rows.
     */
    public function test_rows_of_lists(): void {
        $definition = definition::from_json(file_get_contents(__DIR__ . '/../fixtures/types.json'));
        $file = str_repeat('a', 32) . '/notes.txt';
        $evaluation = logic_evaluator::evaluate($definition, [
            'q_rank' => ['other', 'labs'], 'q_rank:other' => 'Friends',
            'q_jobs' => [['hours' => '7.5', 'place' => 'Lab', 'kind' => 'unpaid'], [], ['place' => 'Bar', 'start' => '2026-01-31']],
            'q_spot' => [['x' => 12.5, 'y' => 0], ['x' => 1, 'y' => 2]],
            'q_files' => [$file],
        ]);
        $this->assertSame([], $evaluation->errors);
        $this->assertEquals([
            ['q_rank', 0, 'other', 1, 'Friends'],
            ['q_rank', 0, 'labs', 2, null],
            ['q_jobs', 1, 'place', null, 'Lab'],
            ['q_jobs', 1, 'hours', 7.5, '7.5'],
            ['q_jobs', 1, 'kind', 2, 'unpaid'],
            ['q_jobs', 2, 'place', null, 'Bar'],
            ['q_jobs', 2, 'start', null, '2026-01-31'],
            ['q_spot', 1, 'x', 12.5, null],
            ['q_spot', 1, 'y', 0, null],
            ['q_spot', 2, 'x', 1, null],
            ['q_spot', 2, 'y', 2, null],
            ['q_files', 1, null, null, $file],
        ], array_map('array_values', answer_index::rows($definition, $evaluation, [])));
    }
}
