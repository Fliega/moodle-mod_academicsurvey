/**
 * Checks texts that people entered.
 *
 * The server has the same rules in classes/local/logic/text_format.php and pattern.php. The cases in
 * tests/fixtures/engine check both.
 */

import type {Validation} from '../types/schema';
import type {AnswerError} from './answers';
import {compare, countCharacters, countWords, isDate, trim} from './values';

const EMAIL = /^[A-Za-z0-9.!#$%&'*+/=?^_`{|}~-]{1,64}@(?:[A-Za-z0-9-]{1,63}\.){1,8}[A-Za-z]{2,63}$/;
const NUMBER = /^-?[0-9]{1,12}(?:\.[0-9]{1,6})?$/;
const MAX_LINE = 1000;
const MAX_TEXT = 50000;
const MASK: {[character: string]: string} = {'9': '[0-9]', A: '[A-Za-z]', '*': '[A-Za-z0-9]'};

/** Read a text on one line, null if it is something else. */
export function readLine(value: unknown): string | null {
    // eslint-disable-next-line no-control-regex
    return typeof value === 'string' && !/[\x00-\x1F\x7F]/.test(value) ? trim(value) : null;
}

/** Read a text on several lines, null if it is something else. */
export function readLines(value: unknown): string | null {
    // eslint-disable-next-line no-control-regex
    if (typeof value !== 'string' || /[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/.test(value)) {
        return null;
    }
    const text = value.replace(/\r\n?/g, '\n');
    return trim(text) === '' ? '' : text;
}

export function checkLine(text: string, settings: Validation): AnswerError | null {
    const format = settings.format ?? 'text';
    return checkLength(text, settings, MAX_LINE)
        ?? (hasFormat(text, format) ? null : {code: format})
        ?? (format === 'text' ? null : checkLimits(text, settings))
        ?? checkPattern(text, settings);
}

export function checkLines(text: string, settings: Validation): AnswerError | null {
    const error = checkLength(text, settings, MAX_TEXT);
    const words = countWords(text);
    if (error) {
        return error;
    }
    if (settings.minWords !== undefined && words < settings.minWords) {
        return {code: 'fewwords', limit: settings.minWords};
    }
    if (settings.maxWords !== undefined && words > settings.maxWords) {
        return {code: 'manywords', limit: settings.maxWords};
    }
    return null;
}

/** Whether a whole text fits a pattern. A pattern that the browser cannot read fits everything. */
export function matches(pattern: string, text: string): boolean {
    if (pattern === '') {
        return true;
    }
    try {
        return new RegExp(`^(?:${pattern})$`, 'u').test(text);
    } catch {
        return true;
    }
}

/** Convert an input mask: 9 stands for a digit, A for a letter, * for either, everything else for itself. */
export function maskToPattern(mask: string): string {
    return Array.from(mask).map(character => MASK[character] ?? character.replace(/[\^$.|?+()[\]{}/\\]/, '\\$&')).join('');
}

function hasFormat(text: string, format: string): boolean {
    switch (format) {
        case 'email':
            return EMAIL.test(text);
        case 'number':
            return NUMBER.test(text);
        case 'date':
            return isDate(text);
        default:
            return true;
    }
}

function checkLength(text: string, settings: Validation, limit: number): AnswerError | null {
    const length = countCharacters(text);
    const max = settings.maxLength ?? limit;
    if (length > max) {
        return {code: 'toolong', limit: max};
    }
    return settings.minLength !== undefined && length < settings.minLength
        ? {code: 'tooshort', limit: settings.minLength}
        : null;
}

function checkLimits(text: string, {min, max}: Validation): AnswerError | null {
    if (min !== undefined && (compare(text, min) ?? 0) < 0) {
        return {code: 'toosmall', limit: min};
    }
    return max !== undefined && (compare(text, max) ?? 0) > 0 ? {code: 'toolarge', limit: max} : null;
}

function checkPattern(text: string, {mask, pattern}: Validation): AnswerError | null {
    if (mask && !matches(maskToPattern(mask), text)) {
        return {code: 'mask', limit: mask};
    }
    return matches(pattern ?? '', text) ? null : {code: 'pattern'};
}
