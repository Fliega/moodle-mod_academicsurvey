/**
 * How logic rules read values: as numbers, as true or false, and when two of them are equal.
 *
 * The server has the same rules in classes/local/logic/values.php. The cases in tests/fixtures/engine check both.
 */

export type Value = string | number | boolean | null | Value[] | {[key: string]: Value};

/** Larger numbers are not exact in both languages, so they count as no number. */
const LIMIT = 1e15;

const ENDS = /^[ \t\r\n\u00A0\u3000]+|[ \t\r\n\u00A0\u3000]+$/g;
const SPACES = /[ \t\r\n\u00A0\u3000]+/;

/** Null for numbers that are too large. Turns -0 into 0. */
export function tidy(value: number): number | null {
    if (!Number.isFinite(value) || Math.abs(value) > LIMIT) {
        return null;
    }
    return value === 0 ? 0 : value;
}

/** Read a value as a number, null if it is not one. */
export function toNumber(value: Value): number | null {
    if (typeof value === 'boolean') {
        return value ? 1 : 0;
    }
    if (typeof value === 'string') {
        const text = trim(value);
        return /^-?[0-9]{1,20}(?:\.[0-9]{1,20})?$/.test(text) ? tidy(Number(text)) : null;
    }
    return typeof value === 'number' ? tidy(value) : null;
}

/** Nothing, false, 0, an empty text and an empty list do not count as true. */
export function truthy(value: Value): boolean {
    if (value !== null && typeof value === 'object') {
        return Object.keys(value).length > 0;
    }
    return Boolean(value);
}

/** Texts are compared as they are, a text and a number as numbers, lists never. */
export function equal(first: Value, second: Value): boolean {
    if (first === null || second === null) {
        return first === second;
    }
    if (typeof first === 'string' && typeof second === 'string') {
        return first === second;
    }
    const number = toNumber(first);
    return number !== null && number === toNumber(second);
}

/** Compare two numbers or two dates, null if that is not possible, for example without an answer. */
export function compare(first: Value, second: Value): number | null {
    const a = toNumber(first);
    const b = toNumber(second);
    if (a !== null && b !== null) {
        return Math.sign(a - b);
    }
    if (isDate(first) && isDate(second)) {
        return first < second ? -1 : Number(first > second);
    }
    return null;
}

/** Whether a value is a date like 2026-02-28. */
export function isDate(value: Value): value is string {
    const parts = typeof value === 'string' ? /^([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})$/.exec(value) : null;
    if (!parts) {
        return false;
    }
    const [year, month, day] = parts.slice(1).map(Number) as [number, number, number];
    const date = new Date(Date.UTC(year, month - 1, day));
    return date.getUTCMonth() === month - 1 && date.getUTCDate() === day;
}

/** Write a number for people, with up to four decimals. */
export function format(value: number): string {
    const rounded = tidy(Math.floor(value * 10000 + 0.5) / 10000) ?? value;
    return Number.isInteger(rounded) ? String(rounded) : rounded.toFixed(4).replace(/0+$/, '');
}

export function trim(text: string): string {
    return text.replace(ENDS, '');
}

export function countWords(text: string): number {
    return text.split(SPACES).filter(word => word !== '').length;
}

/** Characters as people count them, not UTF-16 units. */
export function countCharacters(text: string): number {
    return Array.from(text).length;
}

/** Read a property without finding inherited ones such as "constructor". */
export function own<T>(object: {[key: string]: T} | undefined | null, key: string): T | undefined {
    return object && Object.hasOwn(object, key) ? object[key] : undefined;
}
