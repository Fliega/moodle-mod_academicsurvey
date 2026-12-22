import {createElement} from 'react';
import {renderToStaticMarkup} from 'react-dom/server';
import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import {evaluate} from '../src/engine/evaluate';
import {createClient, readParams, type SurveyData} from '../src/runner/client';
import {BrowserDrafts, DraftSaver, type DraftStatus} from '../src/runner/drafts';
import {toggle} from '../src/runner/inputs/types';
import {describeError, describeSelection} from '../src/runner/messages';
import {findPage, firstError} from '../src/runner/pages';
import {Player} from '../src/runner/Player';
import {Stopwatch} from '../src/runner/stopwatch';
import {createTranslator} from '../src/strings';
import type {Question, Survey} from '../src/types/schema';
import fixture from '../../tests/fixtures/survey.json';

const survey = fixture as unknown as Survey;
const question = (more: Partial<Question>): Question => ({key: 'q', type: 'short_text', label: 'Q', ...more});

describe('strings', () => {
    it('fills in values', () => {
        const t = createTranslator({one: 'At most {$a}.', many: '{$a->count} of {$a->max}'});
        expect(t('one', 0)).toBe('At most 0.');
        expect(t('many', {count: 1, max: 2})).toBe('1 of 2');
        expect(t('missing')).toBe('missing');
    });
});

describe('DraftSaver', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    it('saves once, three seconds after the first change', async() => {
        const save = vi.fn(async() => {});
        const saver = new DraftSaver(save, () => {});
        saver.changed();
        await vi.advanceTimersByTimeAsync(2000);
        saver.changed();
        expect(save).toHaveBeenCalledTimes(0);
        await vi.advanceTimersByTimeAsync(1000);
        expect(save).toHaveBeenCalledTimes(1);
        expect(saver.isDirty).toBe(false);
        await vi.advanceTimersByTimeAsync(60000);
        expect(save).toHaveBeenCalledTimes(1);
    });

    it('saves changes that arrive during a request afterwards, never at the same time', async() => {
        let active = 0;
        let most = 0;
        const save = vi.fn(async() => {
            most = Math.max(most, ++active);
            await new Promise(resolve => setTimeout(resolve, 5000));
            active--;
        });
        const saver = new DraftSaver(save, () => {});
        saver.changed();
        await vi.advanceTimersByTimeAsync(4000);
        saver.changed();
        void saver.flush();
        await vi.advanceTimersByTimeAsync(20000);
        expect(save).toHaveBeenCalledTimes(2);
        expect(most).toBe(1);
    });

    it('tries again after an error', async() => {
        const statuses: DraftStatus[] = [];
        const save = vi.fn(async() => {}).mockRejectedValueOnce(new Error('offline'));
        const saver = new DraftSaver(save, status => statuses.push(status));
        saver.changed();
        await vi.advanceTimersByTimeAsync(3000);
        expect(saver.isDirty).toBe(true);
        await vi.advanceTimersByTimeAsync(6000);
        expect(statuses).toEqual(['saving', 'error', 'saving', 'saved']);
    });

    it('saves nothing after it was stopped, and waits for a running request', async() => {
        const events: string[] = [];
        const saver = new DraftSaver(async() => {
            await new Promise(resolve => setTimeout(resolve, 1000));
            events.push('saved');
        }, () => {});
        saver.changed();
        void saver.flush();
        saver.changed();
        const stopped = saver.stop().then(() => events.push('stopped'));
        await vi.advanceTimersByTimeAsync(60000);
        await stopped;
        expect(events).toEqual(['saved', 'stopped']);
        saver.resume();
        await vi.advanceTimersByTimeAsync(4000);
        expect(events).toEqual(['saved', 'stopped', 'saved']);
    });
});

describe('BrowserDrafts', () => {
    const createStore = () => {
        const values = new Map<string, string>();
        return {
            get length() {
                return values.size;
            },
            key: (i: number) => [...values.keys()][i] ?? null,
            getItem: (name: string) => values.get(name) ?? null,
            setItem: (name: string, value: string) => void values.set(name, value),
            removeItem: (name: string) => void values.delete(name),
        };
    };
    const draft = {answers: {q: 'x'}, pageId: 'p', duration: 3};

    it('keeps a draft for the same person and survey', () => {
        const store = createStore();
        new BrowserDrafts(store, {cmid: 1, userId: 2}).save(draft);
        expect(new BrowserDrafts(store, {cmid: 1, userId: 2}).load()).toEqual(draft);
        expect(new BrowserDrafts(store, {cmid: 3, userId: 2}).load()).toBeNull();
        new BrowserDrafts(store, {cmid: 1, userId: 2}).clear();
        expect(store.length).toBe(0);
    });

    it('removes the drafts of somebody else, and nothing but drafts', () => {
        const store = createStore();
        store.setItem('other', '1');
        new BrowserDrafts(store, {cmid: 1, userId: 2}).save(draft);
        expect(new BrowserDrafts(store, {cmid: 1, userId: 22}).load()).toBeNull();
        expect(new BrowserDrafts(store, {cmid: 1, userId: 2}).load()).toBeNull();
        expect(store.getItem('other')).toBe('1');
    });

    it('ignores something it cannot read', () => {
        const store = createStore();
        store.setItem('mod_academicsurvey/draft/2/1', '{');
        expect(new BrowserDrafts(store, {cmid: 1, userId: 2}).load()).toBeNull();
    });
});

it('Stopwatch only counts while it runs', () => {
    let now = 0;
    const watch = new Stopwatch(10, () => now);
    now = 5000;
    watch.start();
    now = 7000;
    watch.start();
    expect(watch.read()).toBe(12);
    watch.pause();
    now = 9000;
    expect(watch.read()).toBe(12);
});

describe('client', () => {
    it('only sends parameters a survey could use', () => {
        const long = 'x'.repeat(300);
        expect(readParams(`?id=5&src=a%20b&X=1&_y=2&long=${long}`)).toEqual([
            {name: 'id', value: '5'}, {name: 'src', value: 'a b'}, {name: 'long', value: 'x'.repeat(255)},
        ]);
    });

    it('returns errors by question', async() => {
        const call = vi.fn(async() => ({submitted: false, errors: [{question: 'q', code: 'toolong', limit: '5', at: null}]}));
        const client = createClient(call, 7, true, '');
        const progress = {versionId: 3, answers: {q: 'abcdef'}, duration: 4.4};
        expect(await client.submit(progress)).toEqual({q: {code: 'toolong', limit: '5', at: undefined}});
        expect(call).toHaveBeenCalledWith('submit_response',
            {cmid: 7, versionid: 3, answers: '{"q":"abcdef"}', duration: 4, params: [], editing: true});
        call.mockResolvedValueOnce({submitted: true, errors: []});
        expect(await client.submit(progress)).toBeNull();
    });
});

describe('messages', () => {
    const t = createTranslator({
        error_toosmall: 'From {$a}', error_pattern: 'Pattern', selectrange: '{$a->min}-{$a->max}', selectmin: '{$a}+', selectmax: '-{$a}',
    });

    it('explains errors', () => {
        const limit = '2026-05-01';
        expect(describeError({code: 'toosmall', limit}, question({validation: {format: 'date'}}), t)).toBe('From May 1, 2026');
        expect(describeError({code: 'toosmall', limit: '5'}, question({validation: {format: 'number'}}), t)).toBe('From 5');
        expect(describeError({code: 'pattern'}, question({}), t)).toBe('Pattern');
        expect(describeError({code: 'pattern'}, question({validation: {patternMessage: 'Two letters'}}), t)).toBe('Two letters');
    });

    it('explains how many options to choose', () => {
        const options = ['a', 'b', 'c'].map(key => ({key, label: key}));
        const describe = (minSelected?: number, maxSelected?: number) =>
            describeSelection(question({type: 'multi_choice', options, validation: {minSelected, maxSelected}}), t);
        expect([describe(), describe(1, 3), describe(1, 2), describe(2), describe(2, 2)]).toEqual(['', '', '-2', '2+', '2-2']);
    });
});

describe('pages', () => {
    it('falls back to the page before a hidden one', () => {
        const [first, second, third] = survey.pages as [never, never, never];
        expect(findPage(survey, [first, second, third], 'page_3')).toBe(2);
        expect(findPage(survey, [first, third], 'page_2')).toBe(0);
        expect(findPage(survey, [first, second], '')).toBe(0);
        expect(findPage(survey, [], 'page_1')).toBe(0);
    });

    it('finds the first error of a page', () => {
        const page = survey.pages[0]!;
        expect(firstError(page, evaluate(survey, {}))).toBe('q_nps');
        expect(firstError(page, evaluate(survey, {q_nps: 3}))).toBe('q_improve');
        expect(firstError(page, evaluate(survey, {q_nps: 9}))).toBeNull();
    });
});

it('toggle adds and removes options', () => {
    expect(toggle(null, 'a')).toEqual(['a']);
    expect(toggle(['a'], 'b')).toEqual(['a', 'b']);
    expect(toggle(['a'], 'a')).toBeNull();
});

it('Player shows the page of a draft with its answers', () => {
    const data: SurveyData = {
        versionId: 1, survey, context: {'course.fullname': 'Art & Design'}, hidden: {},
        answers: {q_nps: 3, q_improve: ['other'], 'q_improve:other': '<b>Rooms</b>'}, pageId: 'page_1', duration: 0, drafts: 'server',
    };
    const client = createClient(async() => null, 1, false, '');
    const render = (more: Partial<SurveyData>) => renderToStaticMarkup(createElement(Player, {
        data: {...data, ...more}, client, editing: false, draftKey: {cmid: 1, userId: 2}, onContent: () => {}, onDone: () => {},
    }));
    const html = render({});
    expect(html).toContain('How likely are you to recommend Art &amp; Design?');
    expect(html).toContain('value="&lt;b&gt;Rooms&lt;/b&gt;"');
    expect(html).toContain('You chose Other. Why?');
    expect(html).not.toContain('Support');
    expect(render({pageId: 'page_2'})).toContain('type="range"');
});
