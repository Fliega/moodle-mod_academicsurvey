/** Numbers, filters, choices and tags of the reports, without anything that needs a page. */

import {NO_FILTER, type Filter, type Item, type MenuItem, type QuestionResult, type Tag} from './client';

const DAY = 86400;

/** Share in whole percent. */
export function percent(count: number, total: number): number {
    return total > 0 ? Math.round(count * 100 / total) : 0;
}

export function formatNumber(value: number, digits = 2): string {
    const language = typeof document === 'undefined' ? 'en' : document.documentElement.lang || 'en';
    return value.toLocaleString(language, {maximumFractionDigits: digits});
}

/** A score from -100 to 100, with its sign. */
export function formatScore(value: number): string {
    const rounded = Math.round(value);
    return rounded > 0 ? `+${rounded}` : String(rounded).replace('-', '\u2212');
}

/** Change a filter. Surveys without names allow one property at a time, so the others are given up. */
export function changeFilter(filter: Filter, change: Partial<Filter>, named: boolean): Filter {
    return named ? {...filter, ...change} : {...NO_FILTER, ...change};
}

export function isFiltered(filter: Filter): boolean {
    return Object.values(filter).some(Boolean);
}

/** Read a date like 2026-02-28 as the start of the day in UTC. 0 if it is empty. */
export function parseDate(text: string): number {
    const time = Date.parse(`${text}T00:00:00Z`);
    return Number.isNaN(time) ? 0 : time / 1000;
}

export function formatDate(day: number): string {
    return day ? new Date(day * 1000).toISOString().slice(0, 10) : '';
}

/** Whether a period ends before it starts. */
export function isReversed({from, until}: Filter): boolean {
    return from > 0 && until > 0 && until + DAY <= from;
}

/** Items that fit, with names that also make sense without the question above them. */
export function itemMenu(questions: QuestionResult[], fits: (item: Item) => boolean): MenuItem[] {
    return questions.flatMap(({label, items}) => items.filter(fits).map(item => ({
        id: item.id,
        name: item.scope === 'whole' || item.scope === 'value' ? label : `${label}: ${item.label}`,
    })));
}

/** Where reading starts: the first item with something to read, or just the first one. */
export function firstToRead(questions: QuestionResult[]): string {
    const items = questions.flatMap(question => question.items.filter(canRead));
    return (items.find(item => item.answered) ?? items[0])?.id ?? '';
}

/** What a crosstab can have in its columns. */
export const canSplit = ({kind}: Item): boolean => kind === 'choice' || kind === 'score';

/** What a crosstab can have in its rows. */
export const canCompare = (item: Item): boolean => canSplit(item) || item.kind === 'number';

/** What can be read and tagged. */
export const canRead = ({kind}: Item): boolean => kind === 'text' || kind === 'files';

const isSame = (first: string, second: string): boolean => first.toLowerCase() === second.toLowerCase();

/** Add a tag, or remove it if it is there. Upper and lower case make no difference. */
export function toggleTag(tags: string[], tag: string): string[] {
    const left = tags.filter(other => !isSame(other, tag));
    return left.length < tags.length ? left : [...tags, tag];
}

/** Use a tag as it is written already, instead of a second one that only differs in case. */
export function knownTag(tags: Tag[], text: string): string {
    const tag = text.trim();
    return tags.find(({name}) => isSame(name, tag))?.name ?? tag;
}

/** Count tags again after those of one text have changed. The order stays, so nothing jumps. */
export function recount(tags: Tag[], before: string[], after: string[]): Tag[] {
    const names = [...tags.map(({name}) => name), ...after.filter(tag => !tags.some(({name}) => name === tag))];
    return names.map(name => ({
        name,
        count: (tags.find(tag => tag.name === name)?.count ?? 0) + Number(after.includes(name)) - Number(before.includes(name)),
    }));
}
