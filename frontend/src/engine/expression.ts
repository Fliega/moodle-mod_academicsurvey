/**
 * Rules in the JSON Logic format, for conditions and calculated fields.
 *
 * Stricter than the original: comparing something that was not answered is never true, and a calculation without all its
 * numbers has no result. The server has the same rules in classes/local/logic/expression.php and only accepts surveys
 * with valid ones. The cases in tests/fixtures/engine check both.
 */

import type {Rule} from '../types/schema';
import {compare, equal, tidy, toNumber, truthy, type Value} from './values';

/** Gets the name of a value and returns it, or null. */
export type Lookup = (name: string) => Value;

const COMPARISONS: {[operator: string]: (order: number) => boolean} = {
    '<': order => order < 0,
    '<=': order => order <= 0,
    '>': order => order > 0,
    '>=': order => order >= 0,
};

/** Work out a rule. Anything unknown in it has no value. */
export function evaluate(rule: Rule, lookup: Lookup): Value {
    if (typeof rule === 'number') {
        return tidy(rule);
    }
    if (rule === null || typeof rule !== 'object' || Array.isArray(rule)) {
        return rule as Value;
    }
    const [operator, content] = Object.entries(rule)[0] ?? ['', null];
    const args = (Array.isArray(content) ? content : [content]) as Rule[];
    const inner = (argument: Rule): Value => evaluate(argument, lookup);
    switch (operator) {
        case 'var':
            return lookup(String(args[0])) ?? (args[1] as Value | undefined) ?? null;
        case 'and':
            return args.every(argument => truthy(inner(argument)));
        case 'or':
            return args.some(argument => truthy(inner(argument)));
        case 'if':
            return choose(args, inner);
        default:
            return apply(operator, args.map(inner));
    }
}

/** Pick a value: condition, value, further pairs of them, and a value for all other cases. */
function choose(args: Rule[], inner: (argument: Rule) => Value): Value {
    for (let i = 0; i < args.length; i += 2) {
        const last = i + 1 === args.length;
        if (last || truthy(inner(args[i]!))) {
            return inner(args[last ? i : i + 1]!);
        }
    }
    return null;
}

function apply(operator: string, values: Value[]): Value {
    const [first = null, second = null] = values;
    const comparison = COMPARISONS[operator];
    if (comparison) {
        return values.slice(1).every((value, i) => {
            const order = compare(values[i]!, value);
            return order !== null && comparison(order);
        });
    }
    switch (operator) {
        case '!':
            return !truthy(first);
        case '!!':
            return truthy(first);
        case '==':
            return equal(first, second);
        case '!=':
            return !equal(first, second);
        case 'in':
            return contains(second, first);
        default:
            return calculate(operator, values.map(toNumber));
    }
}

function contains(container: Value, value: Value): boolean {
    if (Array.isArray(container)) {
        return container.some(item => equal(item, value));
    }
    return typeof container === 'string' && typeof value === 'string' && value !== '' && container.includes(value);
}

function calculate(operator: string, values: (number | null)[]): number | null {
    if (values.includes(null)) {
        return null;
    }
    const numbers = values as number[];
    const [first = 0, second] = numbers;
    switch (operator) {
        case '+':
            return tidy(numbers.reduce((sum, number) => sum + number, 0));
        case '*':
            return tidy(numbers.reduce((product, number) => product * number, 1));
        case 'min':
            return tidy(Math.min(...numbers));
        case 'max':
            return tidy(Math.max(...numbers));
        case '-':
            return tidy(second === undefined ? -first : first - second);
        case '/':
            return second ? tidy(first / second) : null;
        case '%':
            return second ? tidy(first % second) : null;
        default:
            return null;
    }
}
