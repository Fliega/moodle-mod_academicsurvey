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

namespace mod_academicsurvey\local;

use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(respondent::class)]
/**
 * Tests for the keys of respondents.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\respondent
 */
final class respondent_test extends \advanced_testcase {
    /**
     * A key depends on the person and on the survey or panel.
     */
    public function test_hash(): void {
        $key = respondent::hash(5, 1, null);
        $this->assertMatchesRegularExpression('~^[0-9a-f]{64}$~', $key);
        $this->assertSame($key, respondent::hash(5, 1, ''));
        $this->assertNotSame($key, respondent::hash(6, 1, null));
        $this->assertNotSame($key, respondent::hash(5, 2, null));
        $this->assertSame(respondent::hash(5, 1, 'a'), respondent::hash(5, 2, 'a'));
        $this->assertNotSame(respondent::hash(5, 1, 'a'), respondent::hash(5, 1, 'b'));
    }

    /**
     * The installation creates a secret that is never replaced.
     */
    public function test_secret(): void {
        $this->resetAfterTest();
        $secret = get_config('mod_academicsurvey', 'respondentsecret');
        $this->assertSame(64, strlen($secret));
        respondent::create_secret();
        $this->assertSame($secret, get_config('mod_academicsurvey', 'respondentsecret'));

        $key = respondent::hash(5, 1, null);
        unset_config('respondentsecret', 'mod_academicsurvey');
        respondent::create_secret();
        $this->assertNotSame($key, respondent::hash(5, 1, null));
    }

    /**
     * Without a secret there are no keys, instead of keys that anybody could compute.
     */
    public function test_missing_secret(): void {
        $this->resetAfterTest();
        unset_config('respondentsecret', 'mod_academicsurvey');
        $this->expectException(\coding_exception::class);
        respondent::hash(5, 1, null);
    }
}
