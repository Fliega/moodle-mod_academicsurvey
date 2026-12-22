/** Formulas as people edit them: one operation for several numbers. Others are left alone and shown as JSON. */

import type {Rule} from '../types/schema';

export const OPERATIONS = ['sum', 'average', 'min', 'max', 'difference'] as const;
export type Operation = typeof OPERATIONS[number];

export interface Formula {
    operation: Operation;
    names: string[];
}

export function writeFormula({operation, names}: Formula): Rule {
    const values = names.map(name => ({var: name}));
    switch (operation) {
        case 'sum':
            return {'+': values};
        case 'average':
            return {'/': [{'+': values}, values.length]};
        case 'difference':
            return {'-': values.slice(0, 2)};
        default:
            return {[operation]: values};
    }
}

export function readFormula(rule: Rule): Formula | null {
    if (rule === null || typeof rule !== 'object' || Array.isArray(rule)) {
        return null;
    }
    const [operator = '', content = null] = Object.entries(rule)[0] ?? [];
    const args = (Array.isArray(content) ? content : [content]) as Rule[];
    if (operator === '/') {
        const sum = readFormula(args[0] ?? null);
        return sum?.operation === 'sum' && sum.names.length === args[1] ? {...sum, operation: 'average'} : null;
    }
    const operation = ({'+': 'sum', '-': 'difference', 'min': 'min', 'max': 'max'} as {[key: string]: Operation})[operator];
    const names = args.map(argument =>
        argument !== null && typeof argument === 'object' && !Array.isArray(argument) && typeof argument.var === 'string'
            ? argument.var
            : null);
    return operation && names.every(name => name !== null) ? {operation, names} : null;
}
