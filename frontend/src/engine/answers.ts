/**
 * Reads the answer to a question.
 *
 * Returns the answer in its only form, or null if there is none, and the reason why it cannot be submitted, or null. An
 * answer that cannot come from the question has the error "invalid" and is dropped.
 *
 * The server has the same rules in classes/local/logic/answer_reader.php. The cases in tests/fixtures/engine check both.
 */

import type {Column, Config, Option, Question, Validation} from '../types/schema';
import {checkLine, checkLines, readLine, readLines} from './text';
import {own, toNumber, type Value} from './values';

export interface AnswerError {
    code: string;
    /** The limit that was missed, if there is one. */
    limit?: number | string;
    /** Cell of a table, as number of the row and key of the column: 0.name. */
    at?: string;
}

type Result = [Value, AnswerError | null];
type Entries = {[key: string]: unknown};

const MAX_ROWS = 100;
const MAX_ENTRIES = 20;
const NOTHING: Result = [null, null];
const INVALID: Result = [null, {code: 'invalid'}];

export function readAnswer(question: Question, answer: unknown): Result {
    if (question.type === 'section_info') {
        return NOTHING;
    }
    const [value, error] = answer === null || answer === undefined ? NOTHING : readType(question, answer);
    return [value, error ?? (question.required ? checkComplete(question, value) : null)];
}

/** Read the text that belongs to an option such as "Other". */
export function readOptionText(answer: unknown): Result {
    return answer === null || answer === undefined ? NOTHING : line(answer, {});
}

function readType(question: Question, answer: unknown): Result {
    const settings = question.validation ?? {};
    switch (question.type) {
        case 'single_choice':
            return option(question.options, answer);
        case 'multi_choice':
            return options(question, answer, false);
        case 'ranked_choice':
            return options(question, answer, true);
        case 'likert_matrix':
            return matrix(question, answer);
        case 'nps':
            return scale(answer, {min: 0, max: 10, step: 1});
        case 'slider':
            return scale(answer, question.config ?? {});
        case 'short_text':
            return line(answer, settings);
        case 'long_text':
            return lines(answer, settings);
        case 'repeating_table':
            return table(question, answer);
        case 'hotspot':
            return points(answer, settings);
        default:
            return files(answer, question.config ?? {});
    }
}

function checkComplete(question: Question, value: Value): AnswerError | null {
    if (value === null) {
        return {code: 'required'};
    }
    const isOpen = question.type === 'likert_matrix' && Object.keys(value).length < (question.rows ?? []).length;
    return isOpen ? {code: 'rows'} : null;
}

function isEntries(value: unknown): value is Entries {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

/** Check how many entries a list has. The minimum only counts if there are any. */
function counted(entries: Value[], min: number, max: number): Result {
    if (entries.length === 0) {
        return NOTHING;
    }
    if (entries.length < min) {
        return [entries, {code: 'toofew', limit: min}];
    }
    return [entries, entries.length > max ? {code: 'toomany', limit: max} : null];
}

function option(choices: Option[] | undefined, answer: unknown): Result {
    const chosen = (choices ?? []).find(({key}) => key === answer);
    return chosen ? [chosen.key, null] : INVALID;
}

function options(question: Question, answer: unknown, ranked: boolean): Result {
    const keys = (question.options ?? []).map(({key}) => key);
    if (!Array.isArray(answer)) {
        return INVALID;
    }
    const chosen = keys.filter(key => answer.includes(key));
    // Unknown and repeated keys are missing here.
    if (chosen.length !== answer.length) {
        return INVALID;
    }
    const {minSelected = 0, maxSelected = keys.length} = question.validation ?? {};
    return counted(ranked ? answer : chosen, minSelected, maxSelected);
}

function matrix(question: Question, answer: unknown): Result {
    const rows = (question.rows ?? []).map(({key}) => key);
    if (!isEntries(answer) || Object.keys(answer).some(key => !rows.includes(key))) {
        return INVALID;
    }
    const values: {[key: string]: Value} = {};
    for (const row of rows) {
        const cell = own(answer, row);
        if (cell === undefined || cell === null) {
            continue;
        }
        const [value, error] = question.config?.multiple
            ? options(question, cell, false)
            : option(question.options, cell);
        if (error) {
            return INVALID;
        }
        if (value !== null) {
            values[row] = value;
        }
    }
    return [Object.keys(values).length ? values : null, null];
}

function scale(answer: unknown, {min = 0, max = 0, step}: Config): Result {
    const number = typeof answer === 'number' ? toNumber(answer) : null;
    if (number === null || number < min || number > max) {
        return INVALID;
    }
    const steps = (number - min) / (step || 1);
    return Math.abs(steps - Math.floor(steps + 0.5)) < 1e-6 ? [number, null] : INVALID;
}

function line(answer: unknown, settings: Validation): Result {
    const text = readLine(answer);
    if (text === null) {
        return INVALID;
    }
    return text === '' ? NOTHING : [text, checkLine(text, settings)];
}

function lines(answer: unknown, settings: Validation): Result {
    const text = readLines(answer);
    if (text === null) {
        return INVALID;
    }
    return text === '' ? NOTHING : [text, checkLines(text, settings)];
}

/** Rows of a table. Empty rows are dropped. */
function table(question: Question, answer: unknown): Result {
    if (!Array.isArray(answer) || answer.length > MAX_ROWS) {
        return INVALID;
    }
    const columns = question.columns ?? [];
    const rows: Value[] = [];
    let first: AnswerError | null = null;
    for (const [i, row] of answer.entries()) {
        if (!isEntries(row) || Object.keys(row).some(key => !columns.some(column => column.key === key))) {
            return INVALID;
        }
        const [cells, errors] = readCells(columns, row, i);
        if (errors.some(({code}) => code === 'invalid')) {
            return INVALID;
        }
        if (Object.keys(cells).length) {
            rows.push(cells);
            first ??= errors[0] ?? null;
        }
    }
    const {minRows = 0, maxRows = MAX_ROWS} = question.validation ?? {};
    const [value, error] = counted(rows, minRows, maxRows);
    return [value, error ?? first];
}

function readCells(columns: Column[], row: Entries, number: number): [{[key: string]: Value}, AnswerError[]] {
    const cells: {[key: string]: Value} = {};
    const errors: AnswerError[] = [];
    for (const column of columns) {
        const cell = own(row, column.key);
        let [value, error]: Result = NOTHING;
        if (cell !== undefined && cell !== null && cell !== '') {
            [value, error] = column.type === 'choice' ? option(column.options, cell) : line(cell, {format: column.type});
        }
        if (value !== null) {
            cells[column.key] = value;
        } else if (!error && column.required) {
            error = {code: 'required'};
        }
        if (error) {
            errors.push({...error, at: `${number}.${column.key}`});
        }
    }
    return [cells, errors];
}

/** Points on an image, in percent of its width and height. */
function points(answer: unknown, {minPoints = 0, maxPoints = 1}: Validation): Result {
    if (!Array.isArray(answer) || answer.length > MAX_ENTRIES) {
        return INVALID;
    }
    const isAxis = (value: unknown): value is number => typeof value === 'number' && value >= 0 && value <= 100;
    const result: Value[] = [];
    for (const point of answer) {
        if (!isEntries(point) || Object.keys(point).length !== 2 || !isAxis(point.x) || !isAxis(point.y)) {
            return INVALID;
        }
        result.push({x: point.x, y: point.y});
    }
    return counted(result, minPoints, maxPoints);
}

function files(answer: unknown, {maxFiles = 1}: Config): Result {
    if (!Array.isArray(answer) || answer.length > MAX_ENTRIES) {
        return INVALID;
    }
    const isName = (name: unknown): boolean => typeof name === 'string' && name !== '' && Array.from(name).length <= 255;
    return answer.every(isName) ? counted(answer, 0, maxFiles) : INVALID;
}
