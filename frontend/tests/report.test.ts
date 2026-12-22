import {describe, expect, it, vi} from 'vitest';
import {createReportClient, NO_FILTER, type Item, type QuestionResult} from '../src/report/client';
import {exportFields} from '../src/report/exports';
import {
    canCompare, canRead, canSplit, changeFilter, firstToRead, formatDate, formatNumber, formatScore, isFiltered, isReversed,
    itemMenu, knownTag, parseDate, percent, recount, toggleTag,
} from '../src/report/values';

const item = (id: string, kind: Item['kind'], scope: Item['scope'] = 'whole'): Item => (
    {id, label: `Label ${id}`, kind, scope, exclusive: true}
);

describe('numbers', () => {
    it('writes shares and scores', () => {
        expect([percent(1, 3), percent(0, 0), percent(5, 5)]).toEqual([33, 0, 100]);
        expect([formatScore(20.4), formatScore(0), formatScore(-33.3)]).toEqual(['+20', '0', '\u221233']);
        expect([formatNumber(4.666666), formatNumber(3)]).toEqual(['4.67', '3']);
    });
});

describe('filters', () => {
    it('keeps the others only if the survey stores names', () => {
        const filter = {...NO_FILTER, quality: 'good' as const};
        expect(changeFilter(filter, {group: 5}, true)).toEqual({...filter, group: 5});
        expect(changeFilter(filter, {from: 86400, until: 172800}, false)).toEqual({...NO_FILTER, from: 86400, until: 172800});
        expect([isFiltered(NO_FILTER), isFiltered(filter)]).toEqual([false, true]);
    });

    it('reads and writes days in UTC', () => {
        expect(parseDate('2026-01-01')).toBe(1767225600);
        expect(parseDate('')).toBe(0);
        expect([formatDate(1767225600), formatDate(0)]).toEqual(['2026-01-01', '']);
        expect(isReversed({...NO_FILTER, from: 172800, until: 86400})).toBe(true);
        expect(isReversed({...NO_FILTER, from: 86400, until: 86400})).toBe(false);
        expect(isReversed({...NO_FILTER, from: 86400})).toBe(false);
    });
});

describe('exports', () => {
    it('filters tables only if the survey stores names', () => {
        const filter = {...NO_FILTER, quality: 'good' as const};
        const choice = {format: 'xlsx', content: 'responses', values: 'both'} as const;
        expect(exportFields(choice, filter, true)).toEqual({...choice, ...filter});
        expect(exportFields(choice, filter, false)).toEqual({...choice, ...NO_FILTER});
        expect(exportFields({...choice, format: 'pdf'}, filter, false)).toMatchObject({format: 'pdf', quality: 'good'});
    });
});

describe('items', () => {
    const questions: QuestionResult[] = [
        {key: 'a', label: 'A', type: 'nps', removed: false, items: [item('a', 'score')]},
        {key: 'b', label: 'B', type: 'likert_matrix', removed: false, items: [item('b.x', 'choice', 'row')]},
        {key: 'c', label: 'C', type: 'slider', removed: false, items: [item('c', 'number')]},
        {key: 'd', label: 'D', type: 'long_text', removed: false, items: [item('d', 'text')]},
    ];

    it('offers what fits, with full names', () => {
        expect(itemMenu(questions, canCompare)).toEqual([
            {id: 'a', name: 'A'}, {id: 'b.x', name: 'B: Label b.x'}, {id: 'c', name: 'C'},
        ]);
        expect(itemMenu(questions, canSplit).map(({id}) => id)).toEqual(['a', 'b.x']);
        expect(itemMenu(questions, canRead).map(({id}) => id)).toEqual(['d']);
    });
});

describe('reading', () => {
    it('starts where there is something to read', () => {
        const question = (key: string, answered?: number): QuestionResult => (
            {key, label: key, type: 'long_text', removed: false, items: [{...item(key, 'text'), answered}]}
        );
        expect(firstToRead([question('a', 0), question('b'), question('c', 5)])).toBe('c');
        expect(firstToRead([question('a', 0), question('b')])).toBe('a');
        expect(firstToRead([])).toBe('');
    });
});

describe('tags', () => {
    const tags = [{name: 'Labs', count: 2}, {name: 'Pace', count: 1}];

    it('are switched on and off, whatever their case', () => {
        expect(toggleTag(['Labs'], 'Pace')).toEqual(['Labs', 'Pace']);
        expect(toggleTag(['Labs', 'Pace'], 'labs')).toEqual(['Pace']);
        expect([knownTag(tags, ' labs '), knownTag(tags, ' New ')]).toEqual(['Labs', 'New']);
    });

    it('are counted again without changing their order', () => {
        expect(recount(tags, ['Labs'], ['Pace', 'New'])).toEqual([
            {name: 'Labs', count: 1}, {name: 'Pace', count: 2}, {name: 'New', count: 1},
        ]);
    });
});

describe('client', () => {
    it('sends the course module and reads JSON', async() => {
        const call = vi.fn().mockResolvedValue({report: '{"tags":["Labs"]}'});
        expect(await createReportClient(call, 7).tag('q', 'abc', ['labs'])).toEqual(['Labs']);
        expect(call).toHaveBeenCalledWith('tag_text_response', {cmid: 7, item: 'q', reference: 'abc', tags: ['labs']});
    });
});
