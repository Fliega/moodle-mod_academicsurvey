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

#[CoversClass(quota_gate::class)]
/**
 * Tests for leaving out questions because of limits.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\quota_gate
 */
final class quota_gate_test extends \basic_testcase {
    /**
     * Questions that are shown while a limit is reached.
     *
     * @param array $quota Action, rule and page.
     * @param array $answers Answers by key.
     * @return string Keys.
     */
    private function shown(array $quota, array $answers = []): string {
        $question = static fn(string $key): array => ['key' => $key, 'type' => 'nps', 'label' => $key];
        $last = $question('q4') + ['logic' => ['visibleIf' => ['>' => [['var' => 'q1'], 3]]]];
        $definition = new definition([
            'schemaVersion' => 1,
            'hiddenVariables' => [['key' => 'src', 'source' => 'url_param', 'param' => 'src']],
            'calculatedFields' => [
                ['key' => 'sum', 'formula' => ['+' => [['var' => 'q1'], ['var' => 'q2']]]],
                ['key' => 'half', 'formula' => ['/' => [['var' => 'sum'], 2]]],
            ],
            'pages' => [
                ['id' => 'p1', 'questions' => [$question('q1'), $question('q2')]],
                ['id' => 'p2', 'questions' => [$question('q3'), $last]],
            ],
        ]);
        [$action, $rule, $page] = $quota + [2 => null];
        $record = (object) ['action_on_full' => $action, 'rule_json' => json_encode($rule), 'page_id' => $page];
        $gated = quota_gate::apply($definition, [$record]);
        return implode(' ', logic_evaluator::evaluate($gated, $answers, ['src' => 'mail'])->questions);
    }

    /**
     * The questions the limit depends on stay, so changing an answer brings the others back.
     */
    public function test_skip(): void {
        $rule = static fn(string $name, int $value): array => ['skip_to_end', ['>=' => [['var' => $name], $value]]];
        $this->assertSame('q1 q2 q3 q4', $this->shown($rule('q1', 5), ['q1' => 4]));
        $this->assertSame('q1', $this->shown($rule('q1', 5), ['q1' => 5]));
        $this->assertSame('q1 q2', $this->shown($rule('half', 3), ['q1' => 5, 'q2' => 5]));
        $this->assertSame('q1 q2 q3 q4', $this->shown($rule('half', 3), ['q1' => 5]));
        $this->assertSame('', $this->shown(['skip_to_end', ['==' => [['var' => 'src'], 'mail']]]));
    }

    /**
     * A page is hidden from the people the limit is for, or from everybody. Its own conditions still count.
     */
    public function test_hide(): void {
        $rule = ['>=' => [['var' => 'q1'], 5]];
        $this->assertSame('q1 q2', $this->shown(['hide_branch', $rule, 'p2'], ['q1' => 5]));
        $this->assertSame('q1 q2 q3', $this->shown(['hide_branch', $rule, 'p2'], ['q1' => 2]));
        $this->assertSame('q1 q2', $this->shown(['hide_branch', null, 'p2'], ['q1' => 4]));
        $this->assertSame('q1 q2 q3 q4', $this->shown(['hide_branch', null, 'gone'], ['q1' => 4]));
        $this->assertSame('q1 q2 q3 q4', $this->shown(['close_survey', null], ['q1' => 4]));
    }
}
