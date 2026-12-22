import {describe, expect, it} from 'vitest';
import answers from '../../tests/fixtures/engine/answers.json';
import evaluations from '../../tests/fixtures/engine/evaluations.json';
import numbers from '../../tests/fixtures/engine/numbers.json';
import patterns from '../../tests/fixtures/engine/patterns.json';
import rules from '../../tests/fixtures/engine/rules.json';
import survey from '../../tests/fixtures/survey.json';
import types from '../../tests/fixtures/types.json';
import {readAnswer} from '../src/engine/answers';
import {evaluate} from '../src/engine/evaluate';
import {evaluate as evaluateRule} from '../src/engine/expression';
import {matches} from '../src/engine/text';
import {format, own, type Value} from '../src/engine/values';
import type {CalculatedField, Question, Rule, Survey} from '../src/types/schema';

// The same cases run in PHP, see tests/local/logic/engine_test.php.
describe('shared cases', () => {
    it.each(rules)('rule $rule', ({rule, values, expected}) => {
        const lookup = (name: string): Value => {
            const [key, row] = name.split('.') as [string, string?];
            const value = own(values as {[key: string]: Value}, key) ?? null;
            return row === undefined ? value : own(value as {[key: string]: Value}, row) ?? null;
        };
        expect(evaluateRule(rule as Rule, lookup)).toStrictEqual(expected);
    });

    it.each(answers)('answer $answer to $question.type', ({question, answer, value, error}) => {
        expect(readAnswer(question as Question, answer)).toStrictEqual([value, error]);
    });

    it.each(numbers)('number $number', ({number, text}) => {
        expect(format(number)).toBe(text);
    });

    it.each(patterns.filter(({allowed}) => allowed))('pattern $pattern', ({pattern, fits, misses}) => {
        expect(() => new RegExp(pattern, 'u')).not.toThrow();
        expect(fits.filter(text => !matches(pattern, text))).toEqual([]);
        expect(misses.filter(text => matches(pattern, text))).toEqual([]);
    });

    it.each(evaluations)('$name', ({survey: name, answers: given, hidden, expected, fill}) => {
        const {fill: fillText, ...result} = evaluate((name === 'types' ? types : survey) as unknown as Survey, given, hidden as {[key: string]: string});
        expect(result).toStrictEqual(expected);
        for (const {text, html, expected: filled} of fill) {
            expect(fillText(text, {'course.fullname': 'Biology & more'}, html)).toBe(filled);
        }
    });
});

describe('names that every object has', () => {
    it('are ordinary keys', () => {
        const question: Question = {key: 'constructor', type: 'short_text', label: 'Q'};
        const result = evaluate({schemaVersion: 1, pages: [{id: 'p', questions: [question]}]}, {});
        expect(result.answers).toEqual({});
        expect(result.fill('[{{constructor}}]')).toBe('[]');
    });
});

describe('drafts', () => {
    it('may have formulas that use each other', () => {
        const calculatedFields: CalculatedField[] = [{key: 'a', formula: {'+': [{var: ['b', 1]}, 1]}}, {key: 'b', formula: {var: 'a'}}];
        expect(evaluate({schemaVersion: 1, pages: [], calculatedFields}, {}).calculated).toEqual({a: 2, b: null});
    });
});
