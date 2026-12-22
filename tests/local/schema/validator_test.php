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

namespace mod_academicsurvey\local\schema;

use mod_academicsurvey\local\anonymity;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(content::class)]
#[CoversClass(context_field::class)]
#[CoversClass(definition::class)]
#[CoversClass(field::class)]
#[CoversClass(question_type::class)]
#[CoversClass(references::class)]
#[CoversClass(validator::class)]
/**
 * Tests for the check of questions before they are saved.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\schema\content
 * @covers     \mod_academicsurvey\local\schema\context_field
 * @covers     \mod_academicsurvey\local\schema\definition
 * @covers     \mod_academicsurvey\local\schema\field
 * @covers     \mod_academicsurvey\local\schema\question_type
 * @covers     \mod_academicsurvey\local\schema\references
 * @covers     \mod_academicsurvey\local\schema\validator
 */
final class validator_test extends \basic_testcase {
    /**
     * Find problems.
     *
     * @param array $data Survey.
     * @param anonymity $mode Privacy mode.
     * @return string[] Codes by path. Those that block drafts too start with "!".
     */
    private function problems(array $data, anonymity $mode = anonymity::IDENTIFIED): array {
        $codes = [];
        foreach (validator::check(json_encode($data), $mode) as $problem) {
            $codes[$problem->path] = ($problem->blocksdraft ? '!' : '') . $problem->code;
        }
        return $codes;
    }

    /**
     * Survey with some questions on one page.
     *
     * @param array[] $questions Questions. Key and label are added.
     * @param array $more Other parts of the survey.
     * @return array
     */
    private function survey(array $questions, array $more = []): array {
        foreach ($questions as $i => $question) {
            $questions[$i] = $question + ['key' => "q$i", 'type' => 'short_text', 'label' => 'Question'];
        }
        return $more + ['schemaVersion' => 1, 'pages' => [['id' => 'p1', 'questions' => $questions]]];
    }

    /**
     * Find problems of a single question.
     *
     * @param array $question Question.
     * @return string[] Codes by path in the question.
     */
    private function question_problems(array $question): array {
        $problems = [];
        foreach ($this->problems($this->survey([$question])) as $path => $code) {
            $problems[str_replace('pages.0.questions.0.', '', $path)] = $code;
        }
        return $problems;
    }

    /**
     * Two options.
     *
     * @return array[]
     */
    private function options(): array {
        return [['key' => 'a', 'label' => 'A'], ['key' => 'b', 'label' => 'B', 'code' => 2]];
    }

    /**
     * The example has no problems. Anonymous surveys cannot store or show anything about the person.
     */
    public function test_example(): void {
        $data = json_decode(file_get_contents(__DIR__ . '/../../fixtures/survey.json'), true);
        $this->assertSame([], $this->problems($data));
        // A message about several people cannot have the answer of one of them.
        $expected = ['actions.0.body' => 'anonymity'];
        $this->assertSame($expected, $this->problems($data, anonymity::PSEUDONYMOUS));
        $expected = ['hiddenVariables.0.param' => 'anonymity', 'hiddenVariables.1.field' => 'anonymity'] + $expected;
        $this->assertSame($expected, $this->problems($data, anonymity::STRICT));

        $named = $this->survey([['label' => 'Hello {{user.firstname}}']]);
        $this->assertSame([], $this->problems($named));
        $this->assertSame(['pages.0.questions.0.label' => 'anonymity'], $this->problems($named, anonymity::PSEUDONYMOUS));
    }

    /**
     * Every type has a form without problems.
     */
    public function test_types(): void {
        $options = ['options' => $this->options()];
        $row = [['key' => 'r', 'label' => 'R']];
        $more = [
            'single_choice' => $options + ['config' => ['display' => 'dropdown']],
            'multi_choice' => $options + ['validation' => ['minSelected' => 1, 'maxSelected' => 2]],
            'likert_matrix' => $options + ['rows' => $row, 'config' => ['multiple' => true]],
            'slider' => ['config' => ['min' => -1, 'max' => 1, 'step' => 0.5, 'lowLabel' => 'Low']],
            'short_text' => ['validation' => ['format' => 'date', 'min' => '2026-01-01', 'max' => '2026-01-01']],
            'long_text' => ['validation' => ['minWords' => 3]],
            'repeating_table' => ['columns' => [
                $row[0] + ['type' => 'text'],
                ['key' => 'c', 'label' => 'C', 'type' => 'choice'] + $options,
            ]],
            'ranked_choice' => $options,
            'hotspot' => ['config' => ['image' => 'map.png', 'imageAlt' => 'Map']],
            'file_upload' => ['config' => ['maxFiles' => 2, 'types' => ['.pdf']]],
        ];
        $questions = array_map(
            static fn(question_type $type): array => ['type' => $type->value] + ($more[$type->value] ?? []),
            question_type::cases()
        );
        $this->assertSame([], $this->problems($this->survey($questions)));
    }

    /**
     * Content with a wrong structure cannot even be a draft.
     */
    public function test_structure(): void {
        foreach (['', 'null', '5', '[1]', '{'] as $json) {
            $problems = validator::check($json, anonymity::IDENTIFIED);
            $this->assertCount(1, $problems, $json);
            $this->assertTrue($problems[0]->blocksdraft);
        }
        $this->assertSame('toolarge', validator::check(str_repeat(' ', 1000001), anonymity::IDENTIFIED)[0]->code);
        $this->assertSame(['schemaVersion' => '!missing', 'pages' => '!missing'], $this->problems([]));
        $this->assertSame(['schemaVersion' => '!invalid'], $this->problems(['schemaVersion' => 2, 'pages' => []]));
        $this->assertSame(['extra' => '!unknown'], $this->problems($this->survey([[]], ['extra' => 1])));

        $this->assertSame(['type' => '!invalid'], $this->question_problems(['type' => 'x']));
        $this->assertSame(['key' => '!invalid'], $this->question_problems(['key' => '1a']));
        $this->assertSame(['options' => '!unknown'], $this->question_problems(['options' => []]));
        $this->assertSame(['label' => '!invalid'], $this->question_problems(['label' => 5]));
        $this->assertSame(['config' => '!missing'], $this->question_problems(['type' => 'slider']));
        $this->assertSame(['logic.visibleIf' => '!invalid'], $this->question_problems(['logic' => ['visibleIf' => ['x' => 1]]]));
        $scale = ['type' => 'nps', 'config' => ['max' => 5]];
        $this->assertSame(['config.max' => '!invalid'], $this->question_problems($scale));
        $matrix = ['type' => 'likert_matrix', 'options' => [['key' => 'a', 'label' => 'A', 'hasTextInput' => true]]];
        $this->assertSame(['options.0.hasTextInput' => '!unknown'], $this->question_problems($matrix));
    }

    /**
     * Keys are unique, also across questions, hidden variables and calculated fields.
     */
    public function test_keys(): void {
        $data = $this->survey([['key' => 'a'], ['key' => 'a'], ['key' => 'b'], ['key' => 'user']], [
            'hiddenVariables' => [['key' => 'b', 'source' => 'url_param', 'param' => 'x']],
            'calculatedFields' => [['key' => 'c', 'formula' => 1], ['key' => 'c', 'formula' => 1]],
        ]);
        $this->assertSame([
            'pages.0.questions.1.key' => '!duplicate',
            'hiddenVariables.0.key' => '!duplicate',
            'calculatedFields.1.key' => '!duplicate',
            'pages.0.questions.3.key' => '!reserved',
        ], $this->problems($data));
        $options = [...$this->options(), ['key' => 'a', 'label' => 'C']];
        $problems = $this->question_problems(['type' => 'single_choice', 'options' => $options]);
        $this->assertSame(['options.2.key' => '!duplicate'], $problems);
    }

    /**
     * Drafts may be incomplete or contradict themselves.
     */
    public function test_incomplete(): void {
        $this->assertSame(['pages' => 'toofew'], $this->problems(['schemaVersion' => 1, 'pages' => []]));
        $this->assertSame(['pages' => 'toofew'], $this->problems($this->survey([['type' => 'section_info']])));
        $this->assertSame(['label' => 'blank'], $this->question_problems(['label' => ' ']));
        $this->assertSame(['options' => 'toofew'], $this->question_problems(['type' => 'single_choice']));
        $blank = ['config.image' => 'blank', 'config.imageAlt' => 'blank'];
        $this->assertSame($blank, $this->question_problems(['type' => 'hotspot']));
        $this->assertSame(['columns' => 'toofew'], $this->question_problems(['type' => 'repeating_table']));
        $types = ['.pdf', 'document', '.unknown', 'documnt', 'pdf'];
        $this->assertSame(
            ['config.types.3' => 'invalid', 'config.types.4' => 'invalid'],
            $this->question_problems(['type' => 'file_upload', 'config' => ['types' => $types]])
        );
        $this->assertSame(
            ['anchorLastOptions.0' => 'reference', 'validation.minSelected' => 'range'],
            $this->question_problems([
                'type' => 'multi_choice',
                'options' => $this->options(),
                'anchorLastOptions' => ['x'],
                'validation' => ['minSelected' => 3],
            ])
        );
        $slider = ['type' => 'slider', 'config' => ['min' => 5, 'max' => 5, 'step' => 0]];
        $this->assertSame(['config.max' => 'range', 'config.step' => 'range'], $this->question_problems($slider));
        $cases = [
            [['minLength' => 5, 'maxLength' => 4], ['validation.minLength' => 'range']],
            [['min' => '5'], ['validation.min' => 'invalid']],
            [['format' => 'number', 'min' => '5', 'max' => '4'], ['validation.min' => 'range']],
            [['format' => 'date', 'max' => '2026-02-30'], ['validation.max' => 'invalid']],
            [['pattern' => '(a+)+'], ['validation.pattern' => 'pattern']],
        ];
        foreach ($cases as [$settings, $expected]) {
            $this->assertSame($expected, $this->question_problems(['validation' => $settings]));
        }
    }

    /**
     * Limits need a name, and what they do has to make sense.
     */
    public function test_quotas(): void {
        $rule = static fn(string $name): array => ['rule' => ['var' => $name]];
        $problems = function (array $quotas, anonymity $mode = anonymity::IDENTIFIED): array {
            foreach ($quotas as $i => $quota) {
                $quotas[$i] = $quota + ['key' => "l$i", 'label' => 'Limit', 'target' => 2, 'action' => 'close_survey'];
            }
            $data = $this->survey([[]], ['quotas' => $quotas]);
            $data['pages'][] = ['id' => 'p2', 'questions' => [['key' => 'late', 'type' => 'nps', 'label' => 'Late']]];
            return $this->problems($data, $mode);
        };
        $hide = ['action' => 'hide_branch', 'page' => 'p2'];
        $skip = ['action' => 'skip_to_end'];
        $this->assertSame([], $problems([[], $rule('late'), $hide, $hide + $rule('q0'), $skip + $rule('late')]));
        $this->assertSame([
            'quotas.4.key' => '!duplicate',
            'quotas.0.label' => 'blank',
            'quotas.1.rule' => 'blank',
            'quotas.2.rule' => 'order',
            'quotas.3.page' => 'reference',
            'quotas.4.rule' => 'reference',
        ], $problems([
            ['label' => ' '], $skip, $hide + $rule('late'), ['page' => 'p9'] + $hide, ['key' => 'l3'] + $rule('nothing'),
        ]));
        $this->assertSame(['quotas.1.target' => 'range'], $problems([[], $rule('q0')], anonymity::PSEUDONYMOUS));
        $this->assertSame(['quotas.0.target' => '!invalid'], $problems([['target' => 0]]));
        $this->assertSame(['quotas.0.action' => '!invalid'], $problems([['action' => 'explode']]));
    }

    /**
     * Rules and placeholders only use what exists and comes before.
     */
    public function test_references(): void {
        $if = static fn(string $name): array => ['logic' => ['visibleIf' => ['var' => $name]]];
        $other = ['key' => 'c', 'label' => 'C', 'hasTextInput' => true];
        $choice = ['type' => 'single_choice', 'options' => [...$this->options(), $other]];
        $questions = [
            $choice,
            $if('q0:c'),
            $if('q0:a'),
            $if('q3'),
            $if('q5'),
            ['label' => '{{early}} {{late}}', 'helpText' => '{{nothing}}'],
            ['type' => 'section_info', 'label' => '{{q5}}'],
            $if('q6'),
        ];
        $problems = $this->problems($this->survey($questions, ['calculatedFields' => [
            ['key' => 'early', 'formula' => ['var' => 'q0']],
            ['key' => 'late', 'formula' => ['+' => [['var' => 'early'], ['var' => 'q7']]]],
            ['key' => 'self', 'formula' => ['var' => 'self']],
        ]]));
        $this->assertSame([
            'calculatedFields.2.formula' => 'reference',
            'pages.0.questions.2.logic.visibleIf' => 'reference',
            'pages.0.questions.3.logic.visibleIf' => 'order',
            'pages.0.questions.4.logic.visibleIf' => 'order',
            'pages.0.questions.5.label' => 'order',
            'pages.0.questions.5.helpText' => 'reference',
            'pages.0.questions.7.logic.visibleIf' => 'reference',
        ], $problems);

        $data = $this->survey([[]]);
        $data['pages'][0]['visibleIf'] = ['var' => 'q0'];
        $this->assertSame(['pages.0.visibleIf' => 'order'], $this->problems($data));
    }

    /**
     * Hidden variables need a source, actions need content and a safe address.
     */
    public function test_variables_and_actions(): void {
        $message = ['type' => 'moodle_message', 'targetRole' => 'teacher', 'subject' => ' ', 'body' => '{{q0}} {{q9}}'];
        $data = $this->survey([[]], [
            'hiddenVariables' => [['key' => 'a', 'source' => 'url_param'], ['key' => 'b', 'source' => 'moodle_context']],
            'actions' => [
                ['id' => 'a'] + $message,
                ['id' => 'b', 'type' => 'webhook', 'url' => 'http://example.com/'],
                ['id' => 'c', 'type' => 'webhook', 'url' => 'https://example.com/hook'],
            ],
        ]);
        $this->assertSame([
            'actions.0.subject' => 'blank',
            'actions.1.url' => 'invalid',
            'hiddenVariables.0.param' => 'blank',
            'hiddenVariables.1.field' => 'blank',
            'actions.0.body' => 'reference',
        ], $this->problems($data));
    }
}
