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

#[CoversClass(sample::class)]
#[CoversClass(filter::class)]
#[CoversClass(people::class)]
/**
 * Tests for the responses a report uses.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\report\sample
 * @covers     \mod_academicsurvey\local\report\filter
 * @covers     \mod_academicsurvey\local\report\people
 */
final class sample_test extends survey_testcase {
    /**
     * Submit responses on several days.
     *
     * @param survey $survey The survey.
     * @param int[] $days Number of responses by day.
     * @return int Start of day 0.
     */
    private function submit_on_days(survey $survey, array $days): int {
        $start = 1767225600;
        foreach ($days as $day => $count) {
            $this->mock_clock_with_frozen($start + $day * DAYSECS + 5000);
            $this->submit_all($survey, array_fill(0, $count, ['q_nps' => 9]));
        }
        return $start;
    }

    /**
     * Periods have enough responses, and no days are left over that could be worked out.
     */
    public function test_periods(): void {
        $survey = $this->create_survey(['anonymity_mode' => 'strict_anonymous', 'kanonymity_min' => 3]);
        $start = $this->submit_on_days($survey, [0 => 2, 2 => 1, 3 => 4, 5 => 1]);
        $sample = new sample($survey, new filter());
        $periods = [[$start, $start + 2 * DAYSECS], [$start + 3 * DAYSECS, $start + 5 * DAYSECS]];
        $this->assertSame($periods, $sample->periods());
        $this->assertSame([8, 8], [$sample->total(), count($sample->responses)]);

        $sample = new sample($survey, new filter(from: $periods[1][0], until: $periods[1][1]));
        $this->assertCount(5, $sample->responses);
        $this->assertTrue($sample->is_large_enough());
        $this->expectException(\invalid_parameter_exception::class);
        new sample($survey, new filter(from: $periods[0][0], until: $periods[0][0]));
    }

    /**
     * Surveys with names can use any days and several filters.
     */
    public function test_days(): void {
        $survey = $this->create_survey(['kanonymity_min' => 2]);
        $start = $this->submit_on_days($survey, [0 => 2, 2 => 1, 3 => 4]);
        $sample = new sample($survey, new filter(quality: filter::GOOD, from: $start + 2 * DAYSECS), true);
        $this->assertCount(5, $sample->responses);
        $this->assertTrue($sample->is_large_enough());
        // One person would be left out, so the difference to all responses would show their answers.
        $sample = new sample($survey, new filter(from: $start + 2 * DAYSECS, until: $start + 2 * DAYSECS));
        $this->assertFalse($sample->is_large_enough());
        $this->assertTrue((new sample($survey, new filter(from: $start + 9 * DAYSECS)))->is_large_enough());
    }

    /**
     * Without names, only one property of the responses can be used, and never who wrote them.
     */
    public function test_one_property(): void {
        $group = (int) $this->getDataGenerator()->create_group(['courseid' => $this->course->id])->id;
        $wrong = [
            [new filter(group: $group), false],
            [new filter(cohort: 1), false],
            [new filter(quality: filter::GOOD), true],
            [new filter(quality: filter::GOOD, from: DAYSECS), false],
        ];
        foreach (['pseudonymous', 'strict_anonymous'] as $mode) {
            $survey = $this->create_survey(['anonymity_mode' => $mode]);
            foreach ($wrong as $i => [$filter, $splits]) {
                try {
                    new sample($survey, $filter, $splits);
                    $this->fail("$mode $i");
                } catch (\invalid_parameter_exception $e) {
                    $this->assertStringContainsString('only one filter', $e->debuginfo);
                }
            }
            $this->assertSame(0, (new sample($survey, new filter(quality: filter::GOOD)))->total());
            $this->assertSame([], (new people($survey))->names(people::GROUP));
        }
    }

    /**
     * Filter by quality, group and cohort.
     */
    public function test_people(): void {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        $this->setAdminUser();
        $data = $this->getDataGenerator();
        $survey = $this->create_survey(['kanonymity_min' => 1]);
        $users = $this->submit_all($survey, array_fill(0, 3, ['q_nps' => 9]));
        $this->generator->create_submission($survey, (int) $this->students[0]->id, ['q_nps' => 2, 'q_improve' => ['pacing']], 1);
        $group = $data->create_group(['courseid' => $this->course->id, 'name' => 'Lab & more']);
        $data->create_group_member(['groupid' => $group->id, 'userid' => $users[0]]);
        $data->create_group_member(['groupid' => $group->id, 'userid' => $users[1]]);
        $cohort = $data->create_cohort(['name' => 'Year 1']);
        cohort_add_member($cohort->id, $users[1]);

        $count = static fn(filter $filter): int => count((new sample($survey, $filter))->responses);
        $this->assertSame([3, 1], [$count(new filter(filter::GOOD)), $count(new filter(filter::FLAGGED))]);
        $this->assertSame(2, $count(new filter(group: (int) $group->id)));
        $this->assertSame(1, $count(new filter(group: (int) $group->id, cohort: (int) $cohort->id)));
        $people = new people($survey);
        $this->assertSame([(int) $group->id => 'Lab & more'], $people->names(people::GROUP));
        $this->assertSame([(int) $cohort->id => 'Year 1'], $people->names(people::COHORT));
        $this->assertSame([], $people->members(people::GROUP, []));

        $other = $data->create_group(['courseid' => $data->create_course()->id]);
        $this->expectException(\invalid_parameter_exception::class);
        new sample($survey, new filter(group: (int) $other->id));
    }

    /**
     * Only filters that make sense.
     */
    public function test_wrong_filters(): void {
        foreach ([['quality' => 'x'], ['from' => 5], ['until' => 5]] as $args) {
            try {
                new filter(...$args);
                $this->fail(json_encode($args));
            } catch (\invalid_parameter_exception $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
    }
}
