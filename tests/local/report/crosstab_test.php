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

#[CoversClass(crosstab::class)]
/**
 * Tests for comparisons.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\report\crosstab
 */
final class crosstab_test extends survey_testcase {
    /**
     * Compare.
     *
     * @param survey $survey The survey.
     * @param string $item Item.
     * @param string $split What makes the groups.
     * @param filter $filter Which responses to use.
     * @return array
     */
    private function compare(survey $survey, string $item, string $split, filter $filter = new filter()): array {
        return (new crosstab($survey))->get($item, $split, $filter);
    }

    /**
     * Answers of several people.
     *
     * @param int $count Number of people.
     * @param int $score Answer to the 0 to 10 scale.
     * @param string|null $room Answer to a row of the matrix, null for none.
     * @param int $content Answer to a slider.
     * @return array[]
     */
    private function people(int $count, int $score, ?string $room, int $content = 5): array {
        $improve = $score <= 6 ? ['q_improve' => ['pacing']] : [];
        $grid = $room ? ['q_grid' => ['room' => $room]] : [];
        return array_fill(0, $count, ['q_nps' => $score, 'q_content' => $content] + $improve + $grid);
    }

    /**
     * Groups are compared, and those who did not answer are a group as well.
     */
    public function test_numbers(): void {
        $survey = $this->create_survey(['anonymity_mode' => 'strict_anonymous', 'kanonymity_min' => 3]);
        $this->submit_all($survey, [
            ...$this->people(3, 9, 'good', 8), ...$this->people(4, 8, 'bad', 2), ...$this->people(3, 3, null, 5),
        ]);
        $report = $this->compare($survey, 'q_content', 'q_grid.room');
        $this->assertSame(['ready', 'number', 10, []], [$report['status'], $report['kind'], $report['answered'], $report['rows']]);
        $this->assertSame(4.7, $report['mean']);
        $this->assertSame(['Good' => 8.0, 'Bad' => 2.0, 'No answer' => 5.0], array_column($report['groups'], 'mean', 'label'));
        $this->assertSame([3, 4, 3], array_column($report['groups'], 'answered'));

        $report = $this->compare($survey, 'q_nps', 'q_grid.room');
        $this->assertSame([100.0, 0.0, -100.0], array_column($report['groups'], 'mean'));
        $cells = array_column($report['rows'], 'cells', 'key');
        $this->assertSame(['promoters' => [3, 0, 0], 'passives' => [0, 4, 0], 'detractors' => [0, 0, 3]], $cells);
        $rows = $this->compare($survey, 'q_grid.room', 'q_nps')['rows'];
        $this->assertSame(['good' => 3, 'bad' => 4], array_column($rows, 'answered', 'key'));
    }

    /**
     * Small groups are hidden on both sides, together with another one.
     */
    public function test_hidden(): void {
        $survey = $this->create_survey(['anonymity_mode' => 'strict_anonymous', 'kanonymity_min' => 3]);
        $this->submit_all($survey, [...$this->people(6, 9, 'good'), ...$this->people(4, 8, 'good'), ...$this->people(1, 3, 'bad')]);
        $report = $this->compare($survey, 'q_grid.room', 'q_nps');
        $this->assertSame([false, true, true], array_column($report['groups'], 'hidden'));
        $this->assertSame([6, null, null], array_column($report['groups'], 'answered'));
        // The one person who chose "Bad" cannot be found through the rows either.
        $this->assertSame([true, true], array_column($report['rows'], 'hidden'));
        $this->assertSame([[null, null, null], [null, null, null]], array_column($report['rows'], 'cells'));
        $report = $this->compare($survey, 'q_content', 'q_grid.room');
        $this->assertSame([null, null], array_column($report['groups'], 'mean'));
    }

    /**
     * People who chose several options are in several groups.
     */
    public function test_overlapping(): void {
        $survey = $this->create_survey(['kanonymity_min' => 2]);
        $answers = static fn(array $options): array => [
            'q_nps' => 3, 'q_improve' => $options, 'q_improve:other' => 'x', 'q_content' => 1,
        ];
        $this->submit_all($survey, [
            $answers(['pacing']), $answers(['pacing', 'grading']), $answers(['grading', 'other']), $answers(['pacing', 'grading']),
        ]);
        $groups = array_column($this->compare($survey, 'q_content', 'q_improve')['groups'], 'answered', 'key');
        // Three of four chose the first two, which leaves out only one.
        $this->assertSame(['pacing' => null, 'grading' => null, 'other' => null], $groups);
        $this->submit_all($survey, [$answers(['pacing']), $answers(['grading'])]);
        $groups = array_column($this->compare($survey, 'q_content', 'q_improve')['groups'], 'answered', 'key');
        $this->assertSame(['pacing' => 4, 'grading' => 4, 'other' => null], $groups);
    }

    /**
     * Groups and cohorts of the site, only if the survey stores names.
     */
    public function test_people(): void {
        $survey = $this->create_survey(['kanonymity_min' => 2]);
        $users = $this->submit_all($survey, [...$this->people(2, 9, 'good', 8), ...$this->people(2, 8, 'bad', 2)]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id, 'name' => 'Lab']);
        foreach ([0, 1] as $i) {
            $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $users[$i]]);
        }
        $report = $this->compare($survey, 'q_content', people::GROUP, new filter(filter::GOOD));
        $this->assertSame(['Lab' => 8.0, 'In none of them' => 2.0], array_column($report['groups'], 'mean', 'label'));
        $this->expectException(\invalid_parameter_exception::class);
        $this->compare($this->create_survey(['anonymity_mode' => 'pseudonymous']), 'q_content', people::GROUP);
    }

    /**
     * Too few people, and what cannot be compared.
     */
    public function test_limits(): void {
        $survey = $this->create_survey(['kanonymity_min' => 3]);
        $this->submit_all($survey, [...$this->people(2, 9, 'good'), ['q_nps' => 9]]);
        $this->assertSame('few', $this->compare($survey, 'q_content', 'q_nps')['status']);
        $this->assertSame('ready', $this->compare($survey, 'q_nps', 'source')['status']);
        $this->assertSame('empty', $this->compare($survey, 'q_support', 'q_nps')['status']);
        foreach ([['q_why', 'q_nps'], ['q_nps', 'q_content'], ['q_nps', 'q_nps'], ['x', 'q_nps'], ['q_nps', 'x']] as $wrong) {
            try {
                $this->compare($survey, ...$wrong);
                $this->fail(implode(' ', $wrong));
            } catch (\invalid_parameter_exception $e) {
                $this->assertNotEmpty($e->debuginfo);
            }
        }
    }
}
