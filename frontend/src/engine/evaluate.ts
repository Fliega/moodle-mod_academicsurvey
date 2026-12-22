/**
 * Works out what a survey shows, and which answers count.
 *
 * Questions are read in order. Answers to hidden questions are dropped at once, so they have no effect on anything later.
 * The server repeats all of this with classes/local/logic_evaluator.php when a response is submitted. The cases in
 * tests/fixtures/engine check both.
 */

import type {Question, Rule, Survey} from '../types/schema';
import {readAnswer, readOptionText, type AnswerError} from './answers';
import {evaluate as evaluateRule} from './expression';
import {fill} from './piping';
import {format, own, truthy, type Value} from './values';

export type Answers = {[key: string]: unknown};

export interface Evaluation {
    /** IDs of the pages with something to show. */
    pages: string[];
    /** Keys of the questions that are shown. */
    questions: string[];
    /** Answers to these questions by key. Texts of options have the key question:option. */
    answers: {[key: string]: Value};
    /** Values of the calculated fields by key, null where there is no result. */
    calculated: {[key: string]: Value};
    /** Why the answers cannot be submitted, by key of the question. */
    errors: {[key: string]: AnswerError};
    /** Fill in the placeholders of a text. The context has the texts for names such as course.fullname. */
    fill: (text: string, context?: {[name: string]: string}, html?: boolean) => string;
}

export function evaluate(survey: Survey, given: Answers, hidden: {[key: string]: string} = {}): Evaluation {
    const formulas = new Map((survey.calculatedFields ?? []).map(({key, formula}) => [key, formula]));
    const answers: {[key: string]: Value} = {};
    const errors: {[key: string]: AnswerError} = {};
    const pages: string[] = [];
    const questions: string[] = [];
    let results = new Map<string, Value>();

    const lookup = (name: string): Value => {
        const formula = formulas.get(name);
        if (formula !== undefined) {
            if (!results.has(name)) {
                // A draft may have a formula that uses itself. It finds nothing then.
                results.set(name, null);
                results.set(name, evaluateRule(formula, lookup));
            }
            return results.get(name) ?? null;
        }
        const [key, row] = name.split('.', 2) as [string, string?];
        if (row !== undefined) {
            return rowOf(own(answers, key), row);
        }
        return own(answers, name) ?? own(hidden, name) ?? null;
    };
    const isVisible = (rule: Rule | undefined): boolean =>
        rule === undefined || rule === null || truthy(evaluateRule(rule, lookup));
    const keep = (question: string, name: string, [value, error]: [Value, AnswerError | null]): void => {
        if (value !== null) {
            answers[name] = value;
        }
        if (error && !own(errors, question)) {
            errors[question] = error;
        }
    };
    const read = (question: Question): void => {
        const {key} = question;
        const result = readAnswer(question, own(given, key));
        keep(key, key, result);
        const chosen = Array.isArray(result[0]) ? result[0] : [result[0]];
        for (const option of question.options ?? []) {
            if (option.hasTextInput && chosen.includes(option.key)) {
                const name = `${key}:${option.key}`;
                keep(key, name, readOptionText(own(given, name)));
            }
        }
    };

    for (const page of survey.pages) {
        if (!isVisible(page.visibleIf)) {
            continue;
        }
        const before = questions.length;
        for (const question of page.questions) {
            if (isVisible(question.logic?.visibleIf)) {
                questions.push(question.key);
                read(question);
            }
        }
        if (questions.length > before) {
            pages.push(page.id);
        }
    }
    results = new Map();
    const calculated = Object.fromEntries([...formulas.keys()].map(key => [key, lookup(key)]));

    const all = new Map(survey.pages.flatMap(page => page.questions).map(question => [question.key, question]));
    const describe = (name: string): string => {
        const [key, row] = name.split('.', 2) as [string, string?];
        const value = row === undefined
            ? own(answers, name) ?? own(calculated, name) ?? own(hidden, name) ?? null
            : rowOf(own(answers, key), row);
        const labels = new Map((all.get(key)?.options ?? []).map(option => [option.key, option.label]));
        return (Array.isArray(value) ? value : [value]).map(item => {
            if (typeof item === 'string') {
                return labels.get(item) ?? (all.get(key)?.type === 'file_upload' ? fileName(item) : item);
            }
            return typeof item === 'number' ? format(item) : '';
        }).filter(text => text !== '').join(', ');
    };

    return {
        pages, questions, answers, calculated, errors,
        fill: (text, context = {}, html = false) => fill(text, name => own(context, name) ?? describe(name), html),
    };
}

/** Name of an uploaded file, without the token in front of it. */
export function fileName(entry: string): string {
    return entry.replace(/^[0-9a-f]{32}\//, '');
}

function rowOf(value: Value | undefined, row: string): Value {
    const isMap = typeof value === 'object' && value !== null && !Array.isArray(value);
    return isMap ? own(value, row) ?? null : null;
}
