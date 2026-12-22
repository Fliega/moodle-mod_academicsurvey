/**
 * Changes to the questions of a survey. All functions return a new survey and leave the old one as it is.
 */

import type {Column, Option, Page, Question, QuestionType, Row, Rule, Survey} from '../types/schema';

/** Published questions by key. Their keys must not get another meaning, because reports put all versions together. */
export type Used = {[key: string]: {type: QuestionType; parts: string[]}};

/** Texts for new parts of a survey. */
export interface Defaults {
    option: (number: number) => string;
    row: (number: number) => string;
    column: (number: number) => string;
}

/** Types that the builder can create and edit, in the order of the menu. */
export const TYPES = [
    'single_choice', 'multi_choice', 'ranked_choice', 'likert_matrix', 'nps', 'slider', 'short_text', 'long_text',
    'repeating_table', 'hotspot', 'file_upload', 'section_info',
] as const satisfies readonly QuestionType[];

const WITH_OPTIONS: QuestionType[] = ['single_choice', 'multi_choice', 'ranked_choice', 'likert_matrix'];

export function questionsOf(survey: Survey): Question[] {
    return survey.pages.flatMap(page => page.questions);
}

/** Keys of the options, rows and columns of a question. */
export function partsOf({options = [], rows = [], columns = []}: Question): string[] {
    return [...options, ...rows, ...columns, ...columns.flatMap(column => column.options ?? [])].map(({key}) => key);
}

/** First key like q_1 that is free. */
export function nextKey(prefix: string, taken: Iterable<string>): string {
    const keys = new Set(taken);
    let number = 1;
    while (keys.has(`${prefix}_${number}`)) {
        number++;
    }
    return `${prefix}_${number}`;
}

/** Keys that a new question, hidden variable or calculated field cannot have. */
export function takenKeys(survey: Survey, used: Used): string[] {
    return [
        ...Object.keys(used), ...questionsOf(survey).map(({key}) => key),
        ...(survey.hiddenVariables ?? []).map(({key}) => key), ...(survey.calculatedFields ?? []).map(({key}) => key),
        'course', 'user',
    ];
}

/** Key for a new option, row or column. Keys of removed ones that were published stay reserved. */
export function nextPartKey(prefix: string, parts: {key: string}[], published: string[]): string {
    return nextKey(prefix, [...parts.map(({key}) => key), ...published]);
}

export function updatePage(survey: Survey, id: string, change: Partial<Page>): Survey {
    return {...survey, pages: survey.pages.map(page => page.id === id ? {...page, ...change} : page)};
}

export function updateQuestion(survey: Survey, key: string, change: Partial<Question>): Survey {
    return {
        ...survey,
        pages: survey.pages.map(page => page.questions.some(question => question.key === key)
            ? {...page, questions: page.questions.map(question => question.key === key ? {...question, ...change} : question)}
            : page),
    };
}

export function addPage(survey: Survey): Survey {
    const id = nextKey('page', survey.pages.map(page => page.id));
    return {...survey, pages: [...survey.pages, {id, questions: []}]};
}

export function removePage(survey: Survey, id: string): Survey {
    return {...survey, pages: survey.pages.filter(page => page.id !== id)};
}

export function movePage(survey: Survey, id: string, by: number): Survey {
    return {...survey, pages: moveItem(survey.pages, survey.pages.findIndex(page => page.id === id), by)};
}

/** Move an item of a list. Nothing changes if it would leave the list. */
export function moveItem<T>(list: T[], from: number, by: number): T[] {
    const to = from + by;
    if (from < 0 || to < 0 || to >= list.length) {
        return list;
    }
    const result = list.filter((_item, i) => i !== from);
    result.splice(to, 0, list[from]!);
    return result;
}

export function createOptions(count: number, defaults: Defaults): Option[] {
    return Array.from({length: count}, (_value, i) => ({key: `option_${i + 1}`, label: defaults.option(i + 1)}));
}

/** Change the options of a question. Those that are gone cannot stay at the end of a random order. */
export function withOptions(question: Question, options: Option[]): Partial<Question> {
    const anchored = question.anchorLastOptions?.filter(key => options.some(option => option.key === key));
    return {options, ...(anchored && {anchorLastOptions: anchored.length ? anchored : undefined})};
}

/** Change the type of a column. One that was published gets a new key, so reports do not mix dates and numbers. */
export function switchColumn(columns: Column[], index: number, type: Column['type'], published: string[], defaults: Defaults): Column[] {
    const {options, ...column} = columns[index]!;
    const key = published.includes(column.key) ? nextPartKey('column', columns, published) : column.key;
    return columns.with(index, {...column, key, type, ...(type === 'choice' && {options: options ?? createOptions(2, defaults)})});
}

export function createQuestion(type: QuestionType, key: string, defaults: Defaults): Question {
    const base: Question = {key, type, label: ''};
    switch (type) {
        case 'single_choice':
        case 'multi_choice':
        case 'ranked_choice':
            return {...base, options: createOptions(type === 'ranked_choice' ? 3 : 2, defaults)};
        case 'likert_matrix':
            return {...base, options: createOptions(5, defaults), rows: createRows(defaults)};
        case 'repeating_table':
            return {...base, columns: [1, 2].map(number => ({key: `column_${number}`, label: defaults.column(number), type: 'text'}))};
        case 'slider':
            return {...base, config: {min: 0, max: 10, step: 1}};
        default:
            return base;
    }
}

function createRows(defaults: Defaults): Row[] {
    return [1, 2].map(number => ({key: `row_${number}`, label: defaults.row(number)}));
}

export function insertQuestion(survey: Survey, pageId: string, index: number, question: Question): Survey {
    return {
        ...survey,
        pages: survey.pages.map(page => page.id === pageId
            ? {...page, questions: page.questions.toSpliced(index, 0, question)}
            : page),
    };
}

export function removeQuestion(survey: Survey, key: string): Survey {
    return {
        ...survey,
        pages: survey.pages.map(page => ({...page, questions: page.questions.filter(question => question.key !== key)})),
    };
}

/** Insert a copy after a question. */
export function duplicateQuestion(survey: Survey, key: string, copy: string): Survey {
    const page = survey.pages.find(({questions}) => questions.some(question => question.key === key));
    const index = page?.questions.findIndex(question => question.key === key) ?? -1;
    const question = page?.questions[index];
    return page && question ? insertQuestion(survey, page.id, index + 1, {...question, key: copy}) : survey;
}

/** Move a question in front of the one that has a position now. */
export function moveQuestion(survey: Survey, key: string, pageId: string, index: number): Survey {
    const question = questionsOf(survey).find(item => item.key === key);
    if (!question) {
        return survey;
    }
    const old = survey.pages.find(page => page.id === pageId)?.questions.findIndex(item => item.key === key) ?? -1;
    const target = old >= 0 && old < index ? index - 1 : index;
    return old === target ? survey : insertQuestion(removeQuestion(survey, key), pageId, target, question);
}

/** Move a question one place up or down, also to the next page. */
export function shiftQuestion(survey: Survey, key: string, by: 1 | -1): Survey {
    const p = survey.pages.findIndex(({questions}) => questions.some(question => question.key === key));
    const page = survey.pages[p];
    if (!page) {
        return survey;
    }
    const target = page.questions.findIndex(question => question.key === key) + by;
    if (target >= 0 && target < page.questions.length) {
        return updatePage(survey, page.id, {questions: moveItem(page.questions, target - by, by)});
    }
    const neighbour = survey.pages[p + by];
    return neighbour ? moveQuestion(survey, key, neighbour.id, by > 0 ? 0 : neighbour.questions.length) : survey;
}

/** Change the type of a question and keep everything that fits. A published question gets a new key, given as fresh. */
export function switchType(survey: Survey, key: string, type: QuestionType, fresh: string, used: Used, defaults: Defaults): Survey {
    const old = questionsOf(survey).find(question => question.key === key);
    if (!old || old.type === type) {
        return survey;
    }
    const next: Question = {...createQuestion(type, key, defaults), label: old.label};
    if (old.helpText !== undefined) {
        next.helpText = old.helpText;
    }
    if (old.logic) {
        next.logic = old.logic;
    }
    if (old.required && type !== 'section_info') {
        next.required = true;
    }
    if (WITH_OPTIONS.includes(old.type) && WITH_OPTIONS.includes(type) && old.options?.length) {
        if (type === 'likert_matrix') {
            next.options = old.options.map(({hasTextInput: _text, ...option}) => option);
        } else {
            next.options = old.options;
            next.randomizeOptions = old.randomizeOptions;
            next.anchorLastOptions = old.anchorLastOptions;
        }
    }
    const result = {
        ...survey,
        pages: survey.pages.map(page =>
            ({...page, questions: page.questions.map(question => question.key === key ? next : question)})),
    };
    const published = Object.hasOwn(used, key) ? used[key] : undefined;
    return published && published.type !== type ? renameKey(result, key, fresh) : result;
}

/** Change the key of a question, hidden variable or calculated field, and everything that refers to it. */
export function renameKey(survey: Survey, from: string, to: string): Survey {
    const rename = (name: string): string => name.replace(/^[a-z0-9_]+/, key => key === from ? to : key);
    const text = <T extends string | undefined>(value: T): T => value?.replace(
        /(\{\{ *)([a-z][a-z0-9_]*(?:[:.][a-z][a-z0-9_]*)?)( *\}\})/g,
        (_match, start: string, name: string, end: string) => start + rename(name) + end,
    ) as T;
    const labels = <T extends {label: string}>(list: T[]): T[] => list.map(item => ({...item, label: text(item.label)}));
    const rule = (value: Rule): Rule => renameRule(value, rename);
    const question = (old: Question): Question => ({
        ...old,
        key: rename(old.key),
        label: text(old.label),
        ...(old.helpText !== undefined && {helpText: text(old.helpText)}),
        ...(old.content !== undefined && {content: text(old.content)}),
        ...(old.logic?.visibleIf !== undefined && {logic: {visibleIf: rule(old.logic.visibleIf)}}),
        ...(old.options && {options: labels(old.options)}),
        ...(old.rows && {rows: labels(old.rows)}),
        ...(old.columns && {
            columns: labels(old.columns).map(column => ({...column, ...(column.options && {options: labels(column.options)})})),
        }),
    });
    return {
        ...survey,
        ...(survey.hiddenVariables && {
            hiddenVariables: survey.hiddenVariables.map(variable => ({...variable, key: rename(variable.key)})),
        }),
        ...(survey.calculatedFields && {
            calculatedFields: survey.calculatedFields.map(({key, formula}) => ({key: rename(key), formula: rule(formula)})),
        }),
        pages: survey.pages.map(page => ({
            ...page,
            ...(page.title !== undefined && {title: text(page.title)}),
            ...(page.visibleIf !== undefined && {visibleIf: rule(page.visibleIf)}),
            questions: page.questions.map(question),
        })),
        ...(survey.actions && {
            actions: survey.actions.map(action => ({
                ...action,
                ...(action.triggerIf !== undefined && {triggerIf: rule(action.triggerIf)}),
                ...(action.type === 'moodle_message' && {subject: text(action.subject), body: text(action.body)}),
            })),
        }),
        ...(survey.quotas && {
            quotas: survey.quotas.map(quota => ({...quota, ...(quota.rule !== undefined && {rule: rule(quota.rule)})})),
        }),
    };
}

function renameRule(rule: Rule, rename: (name: string) => string): Rule {
    if (rule === null || typeof rule !== 'object' || Array.isArray(rule)) {
        return rule;
    }
    return Object.fromEntries(Object.entries(rule).map(([operator, content]) => {
        if (operator === 'var') {
            const [name, ...others] = (Array.isArray(content) ? content : [content]) as Rule[];
            const renamed = rename(String(name));
            return [operator, Array.isArray(content) ? [renamed, ...others] : renamed];
        }
        const inner = Array.isArray(content) ? content.map(item => renameRule(item, rename)) : renameRule(content, rename);
        return [operator, inner];
    })) as Rule;
}

/** Names of the values that a rule uses. */
export function namesInRule(rule: Rule | undefined): string[] {
    if (rule === null || typeof rule !== 'object' || Array.isArray(rule)) {
        return [];
    }
    return Object.entries(rule).flatMap(([operator, content]) => {
        const list = (Array.isArray(content) ? content : [content]) as Rule[];
        return operator === 'var' ? [String(list[0])] : list.flatMap(namesInRule);
    });
}
