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
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(small_groups::class)]
/**
 * Tests for hiding small groups.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\report\small_groups
 */
final class small_groups_test extends \basic_testcase {
    /**
     * Sizes of groups, and those that can be shown with at least five people.
     *
     * @return array[]
     */
    public static function sizes(): array {
        return [
            'all large' => [['a' => 5, 'b' => 9], ['a', 'b']],
            'empty groups say nothing' => [['a' => 5, 'b' => 0], ['a', 'b']],
            'one small group takes the next one with it' => [['a' => 9, 'b' => 4, 'c' => 7, 'd' => 8], ['a', 'd']],
            'two tiny groups are still too small' => [['a' => 9, 'b' => 1, 'c' => 1, 'd' => 8], ['a']],
            'two small groups are enough' => [['a' => 9, 'b' => 3, 'c' => 2], ['a']],
            'nothing is left' => [['a' => 9, 'b' => 1], []],
            'an empty group does not protect a small one' => [['a' => 9, 'b' => 1, 'c' => 0], ['c']],
            'too few people' => [['a' => 4], []],
            'nobody' => [[], []],
        ];
    }

    /**
     * Everybody is in one group.
     *
     * @param int[] $sizes Number of people by group.
     * @param string[] $expected Groups that can be shown.
     * @dataProvider sizes
     */
    #[DataProvider('sizes')]
    public function test_visible(array $sizes, array $expected): void {
        $visible = small_groups::visible($sizes, 5);
        $this->assertSame(array_keys($sizes), array_keys($visible));
        $this->assertSame($expected, array_keys(array_filter($visible)));
    }

    /**
     * Groups can have limits of their own. The total stays hidden if it shows a small group.
     */
    public function test_limits(): void {
        $sizes = ['a' => 3, 'b' => 9, 'c' => 4];
        $visible = small_groups::visible($sizes, ['a' => 5, 'b' => 2, 'c' => 2]);
        $this->assertSame(['a' => false, 'b' => true, 'c' => false], $visible);
        $this->assertTrue(small_groups::is_total_visible($sizes, ['a' => 5, 'b' => 2, 'c' => 2]));
        $this->assertFalse(small_groups::is_total_visible(['a' => 3], ['a' => 5]));
        $this->assertFalse(small_groups::is_total_visible(['a' => 1, 'b' => 2], ['a' => 5, 'b' => 1]));
        $this->assertTrue(small_groups::is_total_visible(['a' => 6], ['a' => 5]));
    }

    /**
     * Whatever is hidden together is always large enough, so subtracting never leads to fewer people.
     */
    public function test_differences(): void {
        for ($i = 0; $i < 3 ** 6; $i++) {
            $sizes = [];
            for ($digit = 0, $rest = $i; $digit < 6; $digit++, $rest = intdiv($rest, 3)) {
                $sizes[] = [0, 2, 6][$rest % 3];
            }
            $hidden = array_filter($sizes, fn(int $key): bool => !small_groups::visible($sizes, 5)[$key], ARRAY_FILTER_USE_KEY);
            if ($hidden && array_sum($sizes) >= 5) {
                $this->assertGreaterThanOrEqual(5, array_sum($hidden), json_encode($sizes));
                $this->assertGreaterThan(1, count(array_filter($hidden)) + (int) (count(array_filter($sizes)) === 1));
            }
        }
    }

    /**
     * If people can be in several groups, those outside of a group count too.
     */
    public function test_overlapping(): void {
        $visible = small_groups::visible_overlapping(['a' => 10, 'b' => 9, 'c' => 5, 'd' => 1, 'e' => 0], 10, 5);
        $this->assertSame(['a' => true, 'b' => false, 'c' => true, 'd' => false, 'e' => true], $visible);
    }
}
