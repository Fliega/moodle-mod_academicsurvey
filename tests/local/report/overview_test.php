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

namespace mod_academicsurvey\local\report;

use mod_academicsurvey\local\survey;
use mod_academicsurvey\survey_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(overview::class)]
#[CoversClass(catalog::class)]
#[CoversClass(answers::class)]
#[CoversClass(item::class)]
#[CoversClass(item_kind::class)]
/**
 * Tests for the results of all questions.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\report\overview
 * @covers     \mod_academicsurvey\local\report\catalog
 * @covers     \mod_academicsurvey\local\report\answers
 * @covers     \mod_academicsurvey\local\report\item
 * @covers     \mod_academicsurvey\local\report\item_kind
 */
final class overview_test extends survey_testcase {
    /**
     * Results by ID of the item.
     *
     * @param survey $survey The survey.
     * @param filter $filter Which responses to use.
     * @return array[]
     */
    private function items(survey $survey, filter $filter = new filter()): array {
        $questions = (new overview($survey))->get($filter)['questions'];
        return array_column(array_merge(...array_column($questions, 'items')), null, 'id');
    }

    /**
     * A question that few people were asked stays hidden, although many have answered the survey.
     */
    public function test_results(): void {
        $survey = $this->create_survey(['kanonymity_min' => 3]);
        $full = ['q_nps' => 9, 'q_content' => 8, 'q_support' => 7.5, 'q_grid' => ['room' => 'good', 'time' => 'bad']];
        $low = ['q_nps' => 3, 'q_improve' => ['pacing', 'other'], 'q_improve:other' => 'Food', 'q_why' => 'Too fast'];
        $this->submit_all($survey, [$full, $full, $full, $low, $low]);
        $report = (new overview($survey))->get(new filter());
        $this->assertSame(['ready', 3, true, 5, 5], [
            $report['status'], $report['limit'], $report['named'], $report['total'], $report['responses'],
        ]);
        $this->assertSame(['invited' => 8, 'answered' => 5], $report['turnout']);
        $this->assertSame(100.0, $report['duration']);
        $this->assertSame(['speeder' => 0, 'straightliner' => 0], $report['flags']);
        $this->assertSame('How likely are you to recommend ' . $this->course->fullname . '?', $report['questions'][0]['label']);
        $this->assertSame('You chose [q_improve]. Why?', $report['questions'][2]['label']);

        $items = $this->items($survey);
        $this->assertSame([
            'q_nps', 'q_improve', 'q_improve:other', 'q_why', 'q_content', 'q_support', 'q_grid.room', 'q_grid.time', 'source',
            'satisfaction_index', 'level',
        ], array_keys($items));
        $this->assertSame(20.0, $items['q_nps']['score']);
        foreach (['q_improve', 'q_improve:other', 'q_why'] as $id) {
            $this->assertTrue($items[$id]['hidden'], $id);
            $this->assertArrayNotHasKey('answered', $items[$id]);
            $this->assertArrayNotHasKey('options', $items[$id]);
        }
        $this->assertSame([3, 7.5], [$items['q_support']['answered'], $items['q_support']['mean']]);
        $this->assertSame(['good' => 0, 'bad' => 3], array_column($items['q_grid.time']['options'], 'count', 'key'));
        $this->assertSame(['number', 15.5], [$items['satisfaction_index']['kind'], $items['satisfaction_index']['mean']]);
        $this->assertSame(['moodle' => 5], array_column($items['source']['options'], 'count', 'label'));
        $this->assertStringNotContainsString('Too fast', json_encode($report));
    }

    /**
     * Rankings, tables, points and files.
     */
    public function test_types(): void {
        $survey = $this->create_survey_with_types(['kanonymity_min' => 1]);
        $file = $this->upload($survey, 0);
        $answers = [
            'q_rank' => ['labs', 'other'],
            'q_rank:other' => 'Naps',
            'q_jobs' => [
                ['place' => 'Library', 'hours' => '7.5', 'start' => '2026-02-01', 'kind' => 'paid'],
                ['place' => 'Lab', 'hours' => '2', 'kind' => 'paid'],
            ],
            'q_spot' => [['x' => 25, 'y' => 50]],
            'q_files' => [$file],
        ];
        $this->assertSame([], $this->attempt($survey, 0, 'submit', [$this->answers($survey, $answers)]));
        $items = $this->items($survey);
        $this->assertSame(['labs', 'other'], array_slice(array_column($items['q_rank']['options'], 'key'), 0, 2));
        $this->assertSame([1, 'text'], [$items['q_rank:other']['answered'], $items['q_rank:other']['kind']]);
        $this->assertSame([1, 4.75], [$items['q_jobs.hours']['answered'], $items['q_jobs.hours']['mean']]);
        $this->assertSame(['paid' => 1, 'unpaid' => 0], array_column($items['q_jobs.kind']['options'], 'count', 'key'));
        $this->assertSame([[25.0, 50.0]], $items['q_spot']['points']);
        $this->assertSame([1, 'files'], [$items['q_files']['answered'], $items['q_files']['kind']]);
        $questions = array_column((new overview($survey))->get(new filter())['questions'], null, 'key');
        $this->assertStringContainsString('/pluginfile.php/', $questions['q_spot']['image']);
        $this->assertSame('Plan of the campus', $questions['q_spot']['imagealt']);
    }

    /**
     * Answers to all versions count together, even if rows have moved. What is no longer asked comes last.
     */
    public function test_versions(): void {
        $option = static fn(string $key, string $label): array => ['key' => $key, 'label' => $label];
        $grid = static fn(array $rows, array $options): array => [
            'key' => 'q_grid', 'type' => 'likert_matrix', 'label' => 'Grid', 'rows' => $rows, 'options' => $options,
        ];
        $survey = $this->create_survey(['kanonymity_min' => 1, 'allow_multiple' => 1], false);
        $definition = static fn(array $questions): array => [
            'schemaVersion' => 1, 'pages' => [['id' => 'page_1', 'questions' => $questions]],
        ];
        $this->generator->create_version($survey->id(), 'published', $definition([
            ['key' => 'q_old', 'type' => 'nps', 'label' => 'Old'],
            $grid([$option('a', 'A'), $option('b', 'B')], [$option('yes', 'Yes'), $option('no', 'No')]),
        ]));
        $survey = survey::from_cmid((int) $survey->cm->id);
        $this->submit_all($survey, [['q_old' => 5, 'q_grid' => ['a' => 'yes', 'b' => 'no']]]);
        $this->generator->create_version($survey->id(), 'published', $definition([
            $grid([$option('b', 'New B'), $option('c', 'C')], [$option('yes', 'Yes'), $option('maybe', 'Maybe')]),
        ]));
        $survey = survey::from_cmid((int) $survey->cm->id);
        $this->submit_all($survey, [['q_grid' => ['b' => 'maybe', 'c' => 'yes']]]);
        // Nobody sees drafts.
        $draft = $definition([['key' => 'q_new', 'type' => 'nps', 'label' => 'New']]);
        $this->generator->create_version($survey->id(), 'draft', $draft);

        $questions = (new overview($survey))->get(new filter())['questions'];
        $this->assertSame(['q_grid' => false, 'q_old' => true], array_column($questions, 'removed', 'key'));
        $items = $this->items($survey);
        $this->assertSame(['q_grid.b', 'q_grid.c', 'q_grid.a', 'q_old'], array_keys($items));
        $this->assertSame('New B', $items['q_grid.b']['label']);
        $counts = static fn(string $id): array => array_column($items[$id]['options'], 'count', 'key');
        $this->assertSame(['yes' => 0, 'maybe' => 1, 'no' => 1], $counts('q_grid.b'));
        $this->assertSame(['yes' => 1, 'maybe' => 0, 'no' => 0], $counts('q_grid.a'));
    }

    /**
     * Values from links that only few people have are not shown, because a link can be made for one person.
     */
    public function test_rare_values(): void {
        global $DB;
        $survey = $this->create_survey(['anonymity_mode' => 'pseudonymous', 'kanonymity_min' => 3]);
        $this->submit_all($survey, array_fill(0, 5, ['q_nps' => 9]));
        $ids = $DB->get_fieldset('academicsurvey_ans_items', 'id', ['question_key' => 'source']);
        $DB->set_field('academicsurvey_ans_items', 'text_val', 'person77', ['id' => $ids[0]]);
        $DB->set_field('academicsurvey_ans_items', 'text_val', '2026', ['id' => $ids[1]]);
        $report = (new overview($survey))->get(new filter());
        $this->assertStringNotContainsString('person77', json_encode($report));
        $this->assertStringNotContainsString('"2026"', json_encode($report));
        $options = $this->items($survey)['source']['options'];
        $this->assertSame(['moodle' => 3, 'Other values' => 2], array_column($options, 'count', 'label'));
    }

    /**
     * Too few responses, or none.
     */
    public function test_few(): void {
        $survey = $this->create_survey(['anonymity_mode' => 'strict_anonymous', 'kanonymity_min' => 3]);
        $this->assertSame('empty', (new overview($survey))->get(new filter())['status']);
        $this->submit_all($survey, array_fill(0, 2, ['q_nps' => 9]));
        $report = (new overview($survey))->get(new filter());
        $this->assertSame(['few', 2, null, null], [$report['status'], $report['total'], $report['responses'], $report['flags']]);
        $this->assertSame(['id', 'label', 'kind', 'scope', 'exclusive'], array_keys($report['questions'][0]['items'][0]));
        $this->submit_all($survey, [['q_nps' => 9]]);
        $report = (new overview($survey))->get(new filter());
        $this->assertSame(['ready', null, false], [$report['status'], $report['duration'], $report['named']]);
    }

    /**
     * With a filter, a question also needs enough people whom the filter leaves out.
     */
    public function test_filtered_question(): void {
        $survey = $this->create_survey(['anonymity_mode' => 'strict_anonymous', 'kanonymity_min' => 3]);
        $this->submit_all($survey, array_fill(0, 4, ['q_nps' => 9, 'q_content' => 5]));
        foreach ([['q_nps' => 8], ['q_nps' => 8], ['q_nps' => 8, 'q_content' => 1]] as $i => $answers) {
            $this->generator->create_submission($survey, (int) $this->students[$i]->id, $answers, 0);
        }
        $items = $this->items($survey, new filter(filter::GOOD));
        $this->assertSame([4, 9.0], [$items['q_nps']['answered'], $items['q_nps']['mean']]);
        $this->assertTrue($items['q_content']['hidden']);
        $this->assertSame(5, $this->items($survey)['q_content']['answered']);
    }
}
