/**
 * What rules, formulas and placeholders can refer to at a certain place. Only what comes before it, see
 * classes/local/schema/references.php.
 */

import type {Option, Question, Rule, Survey} from '../types/schema';
import {namesInRule} from './edit';

/** What kind of answer it is: one option, several options, or a value. Any other is only answered or not. */
export type Kind = 'choice' | 'choices' | 'number' | 'date' | 'text' | 'any';

export interface Name {
    name: string;
    label: string;
    kind: Kind;
    options?: Option[];
}

/** A page, a question, or the end of the survey. */
export type Place = {page: string} | {question: string} | 'end';

export function namesBefore(survey: Survey, place: Place): Name[] {
    const hidden = (survey.hiddenVariables ?? []).map(({key}): Name => ({name: key, label: key, kind: 'text'}));
    return withCalculated(survey, [...hidden, ...questionsBefore(survey, place).flatMap(namesOf)]);
}

/** Names for the formula of a calculated field: everything but this field and those below it. */
export function namesForFormula(survey: Survey, index: number): Name[] {
    return namesBefore({...survey, calculatedFields: (survey.calculatedFields ?? []).slice(0, index)}, 'end');
}

function questionsBefore(survey: Survey, place: Place): Question[] {
    const result: Question[] = [];
    for (const page of survey.pages) {
        if (place !== 'end' && 'page' in place && page.id === place.page) {
            return result;
        }
        for (const question of page.questions) {
            if (place !== 'end' && 'question' in place && question.key === place.question) {
                return result;
            }
            result.push(question);
        }
    }
    return result;
}

function namesOf(question: Question): Name[] {
    const {key, options = []} = question;
    const label = question.label || key;
    const texts = options.filter(option => option.hasTextInput)
        .map((option): Name => ({name: `${key}:${option.key}`, label: `${label}: ${option.label}`, kind: 'text'}));
    switch (question.type) {
        case 'single_choice':
            return [{name: key, label, kind: 'choice', options}, ...texts];
        case 'multi_choice':
        case 'ranked_choice':
            return [{name: key, label, kind: 'choices', options}, ...texts];
        case 'likert_matrix':
            return (question.rows ?? []).map(row => ({
                name: `${key}.${row.key}`, label: `${label}: ${row.label}`,
                kind: question.config?.multiple ? 'choices' : 'choice', options,
            }));
        case 'nps':
        case 'slider':
            return [{name: key, label, kind: 'number'}];
        case 'short_text': {
            const format = question.validation?.format;
            return [{name: key, label, kind: format === 'number' || format === 'date' ? format : 'text'}];
        }
        case 'long_text':
            return [{name: key, label, kind: 'text'}];
        case 'repeating_table':
        case 'hotspot':
        case 'file_upload':
            return [{name: key, label, kind: 'any'}];
        default:
            return [];
    }
}

function withCalculated(survey: Survey, names: Name[]): Name[] {
    const result = [...names];
    for (const {key, formula} of survey.calculatedFields ?? []) {
        const uses = namesInRule(formula);
        if (uses.every(use => result.some(({name}) => name === use))) {
            result.push({name: key, label: key, kind: isNumeric(formula) ? 'number' : 'text'});
        }
    }
    return result;
}

function isNumeric(formula: Rule): boolean {
    const operator = formula !== null && typeof formula === 'object' ? Object.keys(formula)[0] ?? '' : '';
    return typeof formula === 'number' || ['+', '-', '*', '/', '%', 'min', 'max', 'var'].includes(operator);
}
