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

use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(problem_text::class)]
/**
 * Tests for the explanations of problems.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\schema\problem_text
 */
final class problem_text_test extends \advanced_testcase {
    /**
     * The path decides which text fits, and entries are counted from 1.
     */
    public function test_texts(): void {
        $question = 'pages.0.questions.2';
        $cases = [
            ['pages', 'toofew', 'noquestions'],
            ["$question.options", 'toofew', 'fewoptions'],
            ["$question.columns.0.options", 'toofew', 'fewoptions'],
            ["$question.rows", 'toofew', 'fewrows'],
            ["$question.label", 'blank', 'blankquestion'],
            ["$question.options.1.label", 'blank', 'blankoption', 2],
            ["$question.rows.0.label", 'blank', 'blankrow', 1],
            ["$question.columns", 'toofew', 'fewcolumns'],
            ["$question.columns.0.label", 'blank', 'blankcolumn', 1],
            ["$question.columns.0.options.1.label", 'blank', 'blankoption', 2],
            ["$question.config.image", 'blank', 'blankimage'],
            ["$question.config.imageAlt", 'blank', 'blankimagealt'],
            ["$question.config.image", 'noimage', 'noimage'],
            ["$question.config.types.0", 'invalid', 'filetype'],
            ['hiddenVariables.1.field', 'blank', 'blanksource', 2],
            ['actions.0.body', 'blank', 'blankmessage', 1],
            ['actions.1.subject', 'anonymity', 'anonymousmessage', 2],
            ['actions.0.targetRole', 'norole', 'norole', 1],
            ['actions.0.url', 'nowebhook', 'nowebhook', 1],
            ['actions.0.url', 'invalid', 'url', 1],
            ['quotas.0.label', 'blank', 'limitname', 1],
            ['quotas.1.rule', 'blank', 'limitrule', 2],
            ['quotas.0.rule', 'order', 'limitorder', 1],
            ['quotas.0.rule', 'reference', 'referencerule'],
            ['quotas.0.page', 'reference', 'limitpage', 1],
            ['quotas.0.target', 'range', 'limitsize', 1],
            ['quotas.0.target', 'invalid', 'limittarget', 1],
            ['quotas.1.rule', 'locked', 'limitlocked', 2],
            ['quotas.0.key', 'duplicate', 'duplicate'],
            ["$question.key", 'duplicate', 'duplicate'],
            ["$question.key", 'reserved', 'reserved'],
            ["$question.key", 'invalid', 'key'],
            ["$question.config.max", 'range', 'scale'],
            ["$question.config.step", 'range', 'step'],
            ["$question.validation.minSelected", 'range', 'range'],
            ["$question.validation.min", 'invalid', 'limit'],
            ["$question.validation.pattern", 'pattern', 'pattern'],
            ["$question.logic.visibleIf", 'order', 'orderrule'],
            ["$question.label", 'order', 'ordertext'],
            ['calculatedFields.0.formula', 'reference', 'referencerule'],
            ["$question.helpText", 'reference', 'referencetext'],
            ['pages.1.visibleIf', 'invalid', 'rule'],
            ["$question.label", 'anonymity', 'anonymity'],
            ['', 'toolarge', 'toolarge'],
            ["$question.key", 'typechanged', 'typechanged'],
            [$question, 'locked', 'locked'],
            ['pages', 'lockedmissing', 'lockedmissing'],
            ['pages.0.extra', 'unknown', 'other', 'pages.0.extra'],
        ];
        foreach ($cases as $case) {
            [$path, $code, $name] = $case;
            $expected = get_string("problem:$name", 'mod_academicsurvey', $case[3] ?? 0);
            $this->assertSame($expected, problem_text::get(new problem($path, $code)), "$code $path");
        }
    }
}
