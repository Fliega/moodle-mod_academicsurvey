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

namespace mod_academicsurvey\local\export;

use PHPUnit\Framework\Attributes\CoversClass;
use mod_academicsurvey\local\report\item;
use mod_academicsurvey\local\report\item_kind;

#[CoversClass(rare_answers::class)]
/**
 * Tests for hiding rare answers.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\export\rare_answers
 */
final class rare_answers_test extends \advanced_testcase {
    /**
     * Create rare answers.
     *
     * @param array[] $answers Options of each person. Without options, the person has not answered.
     * @param bool $exclusive Whether everybody has at most one of the options.
     * @param item_kind $kind Kind of the item.
     * @return rare_answers
     */
    private function create(array $answers, bool $exclusive, item_kind $kind = item_kind::CHOICE): rare_answers {
        $item = new item('q', $kind, 'Q', options: ['a' => 'A', 'b' => 'B', 'c' => 'C', 'd' => 'D'], exclusive: $exclusive);
        return new rare_answers($item, array_filter($answers), $answers, 3);
    }

    /**
     * One hidden group could be worked out, so there are always two, and those without an answer count too.
     */
    public function test_exclusive(): void {
        $many = [...array_fill(0, 5, ['a']), ...array_fill(0, 4, ['b'])];
        $this->assertSame([], $this->create($many, true)->hidden);
        $this->assertSame(['c', 'd'], $this->create([...$many, ['c'], ['d'], ['d']], true)->hidden);
        $this->assertEqualsCanonicalizing(['b', 'c'], $this->create([...$many, ['c']], true)->hidden);
        $this->assertEqualsCanonicalizing(['b', ''], $this->create([...$many, []], true)->hidden);
        $scores = [...array_fill(0, 5, [9.0]), ...array_fill(0, 4, [2.0]), [7.0]];
        $this->assertEqualsCanonicalizing(['passives', 'detractors'], $this->create($scores, true, item_kind::SCORE)->hidden);
    }

    /**
     * Rare options are put together until they are of enough people.
     */
    public function test_together(): void {
        $many = [...array_fill(0, 5, ['a']), ...array_fill(0, 4, ['b'])];
        [$keys, $members] = $this->create([...$many, ['a', 'c'], ['c', 'd'], ['d']], false)->together();
        $this->assertEqualsCanonicalizing(['c', 'd'], $keys);
        $this->assertSame([9, 10, 11], array_keys($members));
        // With only one of them, the next smallest joins.
        [$keys, $members] = $this->create([...$many, ['c']], false)->together();
        $this->assertEqualsCanonicalizing(['b', 'c'], $keys);
        $this->assertCount(5, $members);
        // Nearly everybody has chosen the same, and the others would stand out.
        $this->assertNull($this->create([...array_fill(0, 9, ['a']), ['b']], false)->together());
    }
}
