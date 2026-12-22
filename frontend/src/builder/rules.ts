/**
 * Conditions as people edit them: a list of comparisons, of which all or at least one have to be true.
 *
 * They are stored in the JSON Logic format. A rule that does not have this form is left alone and shown as JSON.
 */

import type {Rule} from '../types/schema';
import type {Kind, Name} from './names';

export type Operator =
    | 'is' | 'isnot' | 'less' | 'atmost' | 'more' | 'atleast' | 'contains' | 'containsnot' | 'answered' | 'unanswered';

export interface Condition {
    name: string;
    operator: Operator;
    value: string | number;
}

export interface Conditions {
    match: 'and' | 'or';
    list: Condition[];
}

const ORDER: Operator[] = ['is', 'isnot', 'less', 'atmost', 'more', 'atleast', 'answered', 'unanswered'];
const TEXT: Operator[] = ['is', 'isnot', 'contains', 'containsnot', 'answered', 'unanswered'];

/** Comparisons that make sense for an answer. */
export const OPERATORS: {[kind in Kind]: Operator[]} = {
    choice: ['is', 'isnot', 'answered', 'unanswered'],
    choices: ['contains', 'containsnot', 'answered', 'unanswered'],
    number: ORDER,
    date: ORDER,
    text: TEXT,
    any: ['answered', 'unanswered'],
};

const SYMBOLS: {[symbol: string]: Operator} = {
    '==': 'is', '!=': 'isnot', '<': 'less', '<=': 'atmost', '>': 'more', '>=': 'atleast',
};
const COMPARE = Object.fromEntries(Object.entries(SYMBOLS).map(([symbol, operator]) => [operator, symbol]));

export function needsValue(operator: Operator): boolean {
    return operator !== 'answered' && operator !== 'unanswered';
}

/** A first condition for a value. */
export function createCondition({name, kind, options}: Name): Condition {
    const first = kind === 'number' ? 0 : options?.[0]?.key ?? '';
    return {name, operator: OPERATORS[kind][0]!, value: first};
}

/** Write conditions as a rule. Without any there is no rule. */
export function toRule({match, list}: Conditions): Rule | undefined {
    const rules = list.map(writeCondition);
    return rules.length > 1 ? {[match]: rules} : rules[0];
}

/** Read a rule, null if it has another form. */
export function toConditions(rule: Rule | undefined): Conditions | null {
    if (rule === undefined || rule === null) {
        return {match: 'and', list: []};
    }
    const [operator, content] = split(rule);
    const isGroup = operator === 'and' || operator === 'or';
    const list = (isGroup ? content : [rule]).map(readCondition);
    return list.every(condition => condition !== null) ? {match: isGroup ? operator : 'and', list} : null;
}

function writeCondition({name, operator, value}: Condition): Rule {
    const variable = {var: name};
    switch (operator) {
        // Not with "!!", because 0 is an answer too.
        case 'answered':
            return {'!=': [variable, null]};
        case 'unanswered':
            return {'==': [variable, null]};
        case 'contains':
            return {in: [value, variable]};
        case 'containsnot':
            return {'!': [{in: [value, variable]}]};
        default:
            return {[COMPARE[operator]!]: [variable, value]};
    }
}

function readCondition(rule: Rule): Condition | null {
    const [operator, content] = split(rule);
    if (operator === '!') {
        const inner = content.length === 1 ? readCondition(content[0]!) : null;
        return inner?.operator === 'contains' ? {...inner, operator: 'containsnot'} : null;
    }
    const [first = null, second = null] = content;
    if (content.length !== 2) {
        return null;
    }
    if (operator === 'in') {
        const name = nameOf(second);
        return name !== null && typeof first === 'string' ? {name, operator: 'contains', value: first} : null;
    }
    const name = nameOf(first);
    const comparison = SYMBOLS[operator];
    if (name === null || !comparison) {
        return null;
    }
    if (second === null && (comparison === 'is' || comparison === 'isnot')) {
        return {name, operator: comparison === 'is' ? 'unanswered' : 'answered', value: ''};
    }
    return typeof second === 'string' || typeof second === 'number' ? {name, operator: comparison, value: second} : null;
}

/** Operator and arguments of a rule. A fixed value has none. */
function split(rule: Rule): [string, Rule[]] {
    if (rule === null || typeof rule !== 'object' || Array.isArray(rule)) {
        return ['', []];
    }
    const [operator = '', content = null] = Object.entries(rule)[0] ?? [];
    return [operator, (Array.isArray(content) ? content : [content]) as Rule[]];
}

function nameOf(rule: Rule): string | null {
    const [operator, content] = split(rule);
    return operator === 'var' && content.length === 1 && typeof content[0] === 'string' ? content[0] : null;
}
