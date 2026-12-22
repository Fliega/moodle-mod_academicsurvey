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

use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(summary::class)]
/**
 * Tests for putting answers together.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\report\summary
 */
final class summary_test extends \basic_testcase {
    /**
     * Options are counted, also those that nobody chose or that look like numbers.
     */
    public function test_choice(): void {
        $item = new item('q', item_kind::CHOICE, 'Q', options: ['=1' => 'One', 'b' => 'B', 'c' => 'C'], exclusive: false);
        $result = summary::of($item, [7 => ['=1' => '=1', 'b' => 'b'], 8 => ['b' => 'b']]);
        $this->assertSame(['One' => 1, 'B' => 2, 'C' => 0], array_column($result['options'], 'count', 'label'));
    }

    /**
     * Net Promoter Score.
     */
    public function test_score(): void {
        $item = new item('q', item_kind::SCORE, 'Q');
        $result = summary::of($item, [[10.0], [9.0], [8.0], [7.0], [6.0]]);
        $this->assertSame([2, 2, 1], [$result['promoters'], $result['passives'], $result['detractors']]);
        $this->assertSame([20.0, 8.0], [$result['score'], $result['mean']]);
        $this->assertSame([0, 0, 0, 0, 0, 0, 1, 1, 1, 1, 1], $result['counts']);
    }

    /**
     * A few numbers are shown one by one, many in ranges.
     */
    public function test_numbers(): void {
        $item = new item('q', item_kind::NUMBER, 'Q');
        $result = summary::of($item, [[2.5], [1.0, 2.5], [4.0]]);
        $this->assertSame([2.5, 2.5, 1.0, 4.0], [$result['mean'], $result['median'], $result['min'], $result['max']]);
        $this->assertSame([1.0, 2.5, 4.0], array_column($result['bars'], 'from'));
        $this->assertSame([1, 2, 1], array_column($result['bars'], 'count'));

        $bars = summary::of($item, array_map(static fn(int $number): array => [(float) $number], range(0, 100)))['bars'];
        $this->assertCount(10, $bars);
        $this->assertSame([0.0, 10.0], [$bars[0]['from'], $bars[0]['to']]);
        $this->assertSame([10, 11, 101], [$bars[0]['count'], $bars[9]['count'], array_sum(array_column($bars, 'count'))]);
        $this->assertSame([3.0, null, null], [summary::median([4.0, 2.0]), summary::median([]), summary::mean([])]);
    }

    /**
     * The best option comes first, those that nobody ranked last.
     */
    public function test_ranking(): void {
        $item = new item('q', item_kind::RANKING, 'Q', options: ['a' => 'A', 'b' => 'B', 'c' => 'C']);
        $options = summary::of($item, [['b' => 1.0, 'a' => 2.0], ['b' => 1.0]])['options'];
        $this->assertSame(['b', 'a', 'c'], array_column($options, 'key'));
        $this->assertSame([1.0, 2.0, null], array_column($options, 'mean'));
        $this->assertSame([2, 0, 0], array_column($options, 'first'));
        $this->assertSame([2, 1, 0], array_column($options, 'count'));
    }

    /**
     * The order of points does not show who set them.
     */
    public function test_points(): void {
        $answers = [[1 => ['x' => 50.0, 'y' => 1.0]], [1 => ['x' => 10.0, 'y' => 2.0], 2 => ['x' => 60.0, 'y' => 3.0]]];
        $points = summary::of(new item('q', item_kind::POINTS, 'Q'), $answers)['points'];
        $this->assertSame([[10.0, 2.0], [50.0, 1.0], [60.0, 3.0]], $points);
    }
}
