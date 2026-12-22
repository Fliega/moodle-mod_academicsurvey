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

namespace mod_academicsurvey\local\logic;

use mod_academicsurvey\local\logic_evaluator;
use mod_academicsurvey\local\schema\definition;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(answer_reader::class)]
#[CoversClass(evaluation::class)]
#[CoversClass(expression::class)]
#[CoversClass(logic_evaluator::class)]
#[CoversClass(pattern::class)]
#[CoversClass(piping::class)]
#[CoversClass(text_format::class)]
#[CoversClass(values::class)]
/**
 * Tests for the engine with the cases that frontend/tests/engine.test.ts uses too.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\logic\answer_reader
 * @covers     \mod_academicsurvey\local\logic\evaluation
 * @covers     \mod_academicsurvey\local\logic\expression
 * @covers     \mod_academicsurvey\local\logic\pattern
 * @covers     \mod_academicsurvey\local\logic\piping
 * @covers     \mod_academicsurvey\local\logic\text_format
 * @covers     \mod_academicsurvey\local\logic\values
 * @covers     \mod_academicsurvey\local\logic_evaluator
 */
final class engine_test extends \basic_testcase {
    /**
     * Read shared cases.
     *
     * @param string $name Name of the file.
     * @return array[]
     */
    private static function cases(string $name): array {
        $json = file_get_contents(__DIR__ . "/../../fixtures/engine/$name.json");
        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * Write an error like the shared cases do.
     *
     * @param answer_error|null $error Error.
     * @return array|null
     */
    private static function export(?answer_error $error): ?array {
        return $error ? array_filter((array) $error, static fn(mixed $value): bool => $value !== null) : null;
    }

    /**
     * Rules have the same results as in the browser.
     */
    public function test_rules(): void {
        foreach (self::cases('rules') as $case) {
            $lookup = static function (string $name) use ($case): mixed {
                [$key, $row] = explode('.', $name) + [1 => null];
                $value = $case['values'][$key] ?? null;
                return $row === null ? $value : $value[$row] ?? null;
            };
            $expected = $case['expected'];
            $expected = is_float($expected) ? values::tidy($expected) : $expected;
            $this->assertSame($expected, expression::evaluate($case['rule'], $lookup), json_encode($case['rule']));
        }
    }

    /**
     * Answers are read as in the browser.
     */
    public function test_answers(): void {
        foreach (self::cases('answers') as $case) {
            [$value, $error] = answer_reader::read($case['question'], $case['answer']);
            $message = json_encode([$case['question'], $case['answer']]);
            $this->assertSame([$case['value'], $case['error']], [$value, self::export($error)], $message);
        }
    }

    /**
     * Numbers look the same as in the browser.
     */
    public function test_numbers(): void {
        foreach (self::cases('numbers') as $case) {
            $this->assertSame($case['text'], values::format($case['number']));
        }
    }

    /**
     * Patterns that the browser would read differently, or that can take very long, are not allowed.
     */
    public function test_patterns(): void {
        foreach (self::cases('patterns') as $case) {
            $this->assertSame($case['allowed'], pattern::compile($case['pattern']) !== null, $case['pattern']);
            foreach ($case['fits'] as $text) {
                $this->assertTrue(pattern::matches($case['pattern'], $text), "{$case['pattern']} $text");
            }
            foreach ($case['misses'] as $text) {
                $this->assertFalse(pattern::matches($case['pattern'], $text), "{$case['pattern']} $text");
            }
        }
    }

    /**
     * A survey shows the same as in the browser.
     */
    public function test_evaluations(): void {
        foreach (self::cases('evaluations') as $case) {
            $name = $case['survey'] ?? 'survey';
            $definition = definition::from_json(file_get_contents(__DIR__ . "/../../fixtures/$name.json"));
            $result = logic_evaluator::evaluate($definition, $case['answers'], $case['hidden']);
            $actual = [
                'pages' => $result->pages,
                'questions' => $result->questions,
                'answers' => $result->answers,
                'calculated' => $result->calculated,
                'errors' => array_map(self::export(...), $result->errors),
            ];
            $this->assertSame($case['expected'], $actual, $case['name']);
            foreach ($case['fill'] as $fill) {
                $text = $result->fill($fill['text'], ['course.fullname' => 'Biology & more'], $fill['html']);
                $this->assertSame($fill['expected'], $text, $case['name']);
            }
        }
    }

    /**
     * Drafts may have formulas that use each other.
     */
    public function test_circular_formulas(): void {
        $definition = new definition(['pages' => [], 'calculatedFields' => [
            ['key' => 'a', 'formula' => ['+' => [['var' => ['b', 1]], 1]]],
            ['key' => 'b', 'formula' => ['var' => 'a']],
        ]]);
        $this->assertSame(['a' => 2, 'b' => null], logic_evaluator::evaluate($definition, [])->calculated);
    }

    /**
     * Only known operators with the right arguments are valid.
     */
    public function test_valid_rules(): void {
        $deep = $toodeep = ['var' => 'a'];
        for ($i = 0; $i < 20; $i++) {
            $deep = $i < 19 ? ['!' => $deep] : $deep;
            $toodeep = ['!' => $toodeep];
        }
        $valid = [null, 5, 'a', [1, 'a'], ['var' => 'a'], ['var' => ['a.b', 0]], ['var' => 'a:b'], ['!' => ['var' => 'a']], $deep];
        foreach ($valid as $rule) {
            $this->assertTrue(expression::is_valid($rule), json_encode($rule));
        }
        $invalid = [
            ['eval' => 'a'], ['===' => [1, 1]], ['var' => null], ['var' => 'A'], ['var' => 'a.b.c'], ['var' => ['a', [1]]],
            ['var' => ['a', 1, 2]], ['==' => [1]], ['==' => [1, 2, 3]], ['!' => 1, '!!' => 1], ['and' => []], [['var' => 'a']],
            ['if' => [1]], 1.0e16, str_repeat('a', 1001), ['+' => [1, ['bad' => 1]]], $toodeep,
        ];
        foreach ($invalid as $rule) {
            $this->assertFalse(expression::is_valid($rule), json_encode($rule));
        }
        $rule = ['and' => [['var' => 'a'], ['==' => [['var' => ['b', 1]], ['var' => 'a']]], 'c']];
        $this->assertSame(['a', 'b'], expression::names($rule));
    }
}
