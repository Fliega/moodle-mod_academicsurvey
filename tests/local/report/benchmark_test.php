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

namespace mod_academicsurvey\local\report;

use mod_academicsurvey\local\builder;
use mod_academicsurvey\local\survey;
use mod_academicsurvey\local\template_bank;
use mod_academicsurvey\survey_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../../survey_testcase.php');

#[CoversClass(\mod_academicsurvey\local\report\benchmark::class)]
/**
 * Tests for comparing courses.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\report\benchmark
 */
final class benchmark_test extends survey_testcase {
    /** @var \stdClass Template. */
    private \stdClass $template;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->template = $this->create_template();
    }

    /**
     * Create a survey from the template with answers.
     *
     * @param array[] $entries Answers by key, for each person.
     * @param int $smallest Smallest group.
     * @param string[] $changes Changes of the questions, as text to replace.
     * @return survey
     */
    private function create_from_template(array $entries, int $smallest = 1, array $changes = []): survey {
        $survey = $this->create_survey(['kanonymity_min' => $smallest], false);
        template_bank::apply($this->template, $survey, (int) $this->teacher->id);
        return $this->publish($survey, $entries, $changes);
    }

    /**
     * Publish changed questions and answer them.
     *
     * @param survey $survey The survey.
     * @param array[] $entries Answers by key, for each person.
     * @param string[] $changes Changes of the questions, as text to replace.
     * @return survey
     */
    private function publish(survey $survey, array $entries, array $changes = []): survey {
        $builder = new builder($survey);
        $json = strtr($builder->version()->schema_json, $changes);
        $result = $builder->save($json, $builder->load()['revision'], true, (int) $this->teacher->id);
        $this->assertTrue($result['published'], json_encode($result));
        $survey = survey::from_cmid((int) $survey->cm->id);
        $this->submit_all($survey, $entries);
        return $survey;
    }

    /**
     * Compare a question.
     *
     * @param string $id ID of the item.
     * @return array
     */
    private function compare(string $id): array {
        $benchmark = new benchmark($this->template);
        return $benchmark->compare($benchmark->items[$id]);
    }

    /**
     * Texts are not compared, and placeholders have no value.
     */
    public function test_items(): void {
        $items = (new benchmark($this->template))->items;
        $labels = array_map(static fn(item $item): string => $item->label, array_values($items));
        $this->assertSame([
            'How likely are you to recommend [course.fullname]?', 'What should we improve first?', 'Content', 'Support',
            'Rate Room', 'Rate Time',
        ], $labels);
        $this->assertSame(['total' => null, 'surveys' => [], 'leftout' => 0], $this->compare('q_nps'));
    }

    /**
     * Results are the same as in the reports of the surveys.
     */
    public function test_results(): void {
        $first = $this->create_from_template([
            ['q_nps' => 10, 'q_content' => 4, 'q_grid' => ['room' => 'good', 'time' => 'bad']],
            ['q_nps' => 2, 'q_content' => 6, 'q_improve' => ['pacing', 'grading'], 'q_grid' => ['room' => 'bad']],
        ]);
        $second = $this->create_from_template([['q_nps' => 9, 'q_content' => 8, 'q_grid' => ['room' => 'good']]]);
        $this->create_from_template([]);
        // Surveys without the template do not matter.
        $this->submit_all($this->create_survey(), [['q_nps' => 0, 'q_improve' => ['pacing']]]);

        $score = $this->compare('q_nps');
        $this->assertSame([3, 7.0], [$score['total']['answered'], $score['total']['mean']]);
        $this->assertEqualsWithDelta(100 / 3, $score['total']['score'], 0.001);
        $this->assertSame([$first->id(), $second->id()], array_keys($score['surveys']));
        $this->assertEquals([0, 100], array_column($score['surveys'], 'score'));
        $this->assertSame([5.0, 8.0], array_column($this->compare('q_content')['surveys'], 'mean'));

        $choice = $this->compare('q_improve');
        $this->assertEquals(['pacing' => 100, 'grading' => 100, 'other' => 0], $choice['total']['shares']);
        $this->assertNull($choice['total']['mean']);
        $items = (new benchmark($this->template))->items;
        $rooms = array_filter($items, static fn(item $item): bool => $item->label === 'Rate Room');
        $room = $this->compare(array_key_first($rooms));
        $this->assertEqualsWithDelta(200 / 3, $room['total']['shares']['good'], 0.001);
        $this->assertSame(3, $room['total']['answered']);
    }

    /**
     * Every survey keeps its own smallest group, and nobody can work out what is hidden.
     */
    public function test_small_groups(): void {
        $answer = static fn(int $value): array => ['q_nps' => 9, 'q_content' => $value];
        $small = $this->create_from_template([$answer(1)], 3);
        $middle = $this->create_from_template([$answer(2), $answer(3)]);
        $result = $this->compare('q_content');
        $this->assertSame([$small->id() => null, $middle->id() => null], $result['surveys']);
        $this->assertSame(3, $result['total']['answered']);

        $large = $this->create_from_template([$answer(4), $answer(4), $answer(4)]);
        $result = $this->compare('q_content');
        $this->assertNull($result['surveys'][$small->id()]);
        $this->assertNull($result['surveys'][$middle->id()]);
        $this->assertSame(3, $result['surveys'][$large->id()]['answered']);
        $this->assertSame(6, $result['total']['answered']);
    }

    /**
     * One small survey alone has no total either.
     */
    public function test_hidden_total(): void {
        $survey = $this->create_from_template([['q_nps' => 9, 'q_content' => 1]], 3);
        $result = $this->compare('q_content');
        $this->assertSame([null, [$survey->id() => null]], [$result['total'], $result['surveys']]);
    }

    /**
     * Changed questions do not count.
     */
    public function test_changed(): void {
        $entries = array_fill(0, 3, ['q_nps' => 9, 'q_content' => 5]);
        $changes = ['"label": "Content"' => '"label": "Topics"'];
        $changed = $this->create_from_template($entries, 1, $changes);
        $this->assertSame([], $this->compare('q_content')['surveys']);
        $this->assertSame(1, $this->compare('q_content')['leftout']);
        $this->assertSame(3, $this->compare('q_nps')['total']['answered']);

        // Changed later: the answers before count, as long as the others are enough people.
        $later = $this->create_from_template($entries, 3);
        $this->publish($later, array_slice($entries, 0, 2), $changes);
        $this->assertSame(2, $this->compare('q_content')['leftout']);
        $this->submit_all(survey::from_cmid((int) $later->cm->id), [$entries[0]]);
        $result = $this->compare('q_content');
        $this->assertSame([1, [$later->id()]], [$result['leftout'], array_keys($result['surveys'])]);
        $this->assertSame(3, $result['surveys'][$later->id()]['answered']);
        $this->assertArrayHasKey($changed->id(), (new benchmark($this->template))->surveys);
    }
}
