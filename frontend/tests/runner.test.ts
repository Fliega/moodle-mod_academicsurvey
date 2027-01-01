import {createElement} from 'react';
import {renderToStaticMarkup} from 'react-dom/server';
import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import {evaluate, type Answers} from '../src/engine/evaluate';
import {createClient, readParams, type SurveyData} from '../src/runner/client';
import {BrowserDrafts, DraftSaver, type DraftStatus} from '../src/runner/drafts';
import {explain} from '../src/runner/errors';
import {checkFile, describeFiles} from '../src/runner/files';
import {toggle} from '../src/runner/inputs/types';
import {describeError, describeSelection} from '../src/runner/messages';
import {orderOptions} from '../src/runner/order';
import {Player} from '../src/runner/Player';
import {findStep, firstError, resume, stepsOf, type Mode, type Step} from '../src/runner/steps';
import {Stopwatch} from '../src/runner/stopwatch';
import {createTranslator} from '../src/strings';
import type {Question, Survey} from '../src/types/schema';
import fixture from '../../tests/fixtures/survey.json';
import typesFixture from '../../tests/fixtures/types.json';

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

    it('leaves the server alone after the login has ended, until the person is back at the page', async() => {
        const tab = Object.assign(new EventTarget(), {hidden: false});
        vi.stubGlobal('document', tab);
        let isOut = true;
        const save = vi.fn(async() => {
            if (isOut) {
                throw Object.assign(new Error('Log in again'), {errorcode: 'errorsession'});
            }
        });
        const saver = new DraftSaver(save, () => {});
        saver.changed();
        await vi.advanceTimersByTimeAsync(3000);
        tab.hidden = true;
        await vi.advanceTimersByTimeAsync(600000);
        expect(save).toHaveBeenCalledTimes(1);
        isOut = false;
        tab.hidden = false;
        tab.dispatchEvent(new Event('visibilitychange'));
        await vi.advanceTimersByTimeAsync(0);
        expect(save).toHaveBeenCalledTimes(2);
        expect(saver.isDirty).toBe(false);
        vi.unstubAllGlobals();
    });

    it('sends nothing when the person leaves a page whose submission met an ended login', async() => {
        const tab = Object.assign(new EventTarget(), {hidden: false});
        vi.stubGlobal('document', tab);
        const save = vi.fn(async() => {});
        const saver = new DraftSaver(save, () => {});
        saver.changed();
        await saver.stop();
        saver.resume(Object.assign(new Error('Log in again'), {errorcode: 'errorsession'}));
        tab.hidden = true;
        void saver.flush();
        await vi.advanceTimersByTimeAsync(600000);
        expect(save).toHaveBeenCalledTimes(0);
        tab.hidden = false;
        tab.dispatchEvent(new Event('visibilitychange'));
        await vi.advanceTimersByTimeAsync(0);
        expect(save).toHaveBeenCalledTimes(1);
        vi.unstubAllGlobals();
    });

    it('goes on trying in the background when only the connection is lost', async() => {
        vi.stubGlobal('document', Object.assign(new EventTarget(), {hidden: true}));
        const save = vi.fn(async() => Promise.reject(Object.assign(new Error('Offline'), {errorcode: 'errorconnection'})));
        new DraftSaver(save, () => {}).changed();
        await vi.advanceTimersByTimeAsync(60000);
        expect(save.mock.calls.length).toBeGreaterThan(3);
        vi.unstubAllGlobals();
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

    it('has unsaved answers until the request has succeeded', async() => {
        const saver = new DraftSaver(() => new Promise(resolve => setTimeout(resolve, 5000)), () => {});
        saver.changed();
        await vi.advanceTimersByTimeAsync(4000);
        expect(saver.isDirty).toBe(true);
        await vi.advanceTimersByTimeAsync(5000);
        expect(saver.isDirty).toBe(false);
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

    it('says why, until it has worked', async() => {
        const reasons: string[] = [];
        const save = vi.fn(async() => {}).mockRejectedValueOnce(new Error('You are no longer logged in.'));
        const saver = new DraftSaver(save, (_status, reason) => reasons.push(reason));
        saver.changed();
        await vi.advanceTimersByTimeAsync(3000);
        expect(reasons).toEqual(['', 'You are no longer logged in.']);
        await vi.advanceTimersByTimeAsync(6000);
        expect(reasons.slice(2)).toEqual(['', '']);
    });

    it('waits longer after each error, and three seconds again after a success', async() => {
        const times: number[] = [];
        let isDown = true;
        const saver = new DraftSaver(async() => {
            times.push(Date.now() / 1000);
            if (isDown) {
                throw new Error('down');
            }
        }, () => {});
        const start = Date.now() / 1000;
        saver.changed();
        await vi.advanceTimersByTimeAsync(230000);
        expect(times.map(time => time - start)).toEqual([3, 9, 21, 45, 93, 153, 213]);
        isDown = false;
        await saver.flush();
        times.length = 0;
        const later = Date.now() / 1000;
        saver.changed();
        await vi.advanceTimersByTimeAsync(3000);
        expect(times.map(time => time - later)).toEqual([3]);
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

describe('errors', () => {
    const failure = (errorcode: string, message: string) => Object.assign(new Error(message), {errorcode});

    it('do not say that nothing was stored if nobody knows', () => {
        expect(explain('Not submitted.', failure('errorsession', 'Log in.'))).toBe('Not submitted. Log in.');
        expect(explain('Not submitted.', failure('errortimeout', 'No answer.'))).toBe('No answer.');
        expect(explain('Not submitted.', failure('state:submitted', 'You have answered.'))).toBe('You have answered.');
        expect(explain('Not submitted.', undefined)).toBe('Not submitted.');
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
        const upload = vi.fn(async() => 'x/a.txt');
        const call = vi.fn(async() => ({submitted: false, errors: [{question: 'q', code: 'toolong', limit: '5', at: null}]}));
        const client = createClient(call, upload, 7, true, '');
        const progress = {versionId: 3, answers: {q: 'abcdef'}, duration: 4.4};
        expect(await client.submit(progress)).toEqual({q: {code: 'toolong', limit: '5', at: undefined}});
        expect(call).toHaveBeenCalledWith('submit_response',
            {cmid: 7, versionid: 3, answers: '{"q":"abcdef"}', duration: 4, params: [], editing: true});
        call.mockResolvedValueOnce({submitted: true, errors: []});
        expect(await client.submit(progress)).toBeNull();
        const file = new File(['x'], 'a.txt');
        expect(await client.upload(3, 'q', file)).toBe('x/a.txt');
        expect(upload).toHaveBeenCalledWith({question: 'q', versionid: '3', editing: '1'}, file);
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

    it('explains errors of tables, points and files', () => {
        const tables = createTranslator({
            error_cell: '{$a->row}/{$a->column}: {$a->reason}', error_number: 'No number', error_required: 'Missing',
            error_toosmall: '{$a}', error_toofew_rows: '{$a} rows', error_toomany_points: '{$a} points', error_toofew: '{$a} options',
        });
        const table = question({type: 'repeating_table', columns: [{key: 'n', label: 'Hours', type: 'number'}]});
        expect(describeError({code: 'number', at: '1.n'}, table, tables)).toBe('2/Hours: No number');
        expect(describeError({code: 'toofew', limit: 2}, table, tables)).toBe('2 rows');
        expect(describeError({code: 'toomany', limit: 3}, question({type: 'hotspot'}), tables)).toBe('3 points');
        expect(describeError({code: 'toofew', limit: 2}, question({type: 'ranked_choice'}), tables)).toBe('2 options');
    });

    it('explains how many options to choose', () => {
        const options = ['a', 'b', 'c'].map(key => ({key, label: key}));
        const describe = (minSelected?: number, maxSelected?: number) =>
            describeSelection(question({type: 'multi_choice', options, validation: {minSelected, maxSelected}}), t);
        expect([describe(), describe(1, 3), describe(1, 2), describe(2), describe(2, 2)]).toEqual(['', '', '-2', '2+', '2-2']);
    });
});

describe('steps', () => {
    const types = typesFixture as unknown as Survey;
    const answers = {q_files: ['x']};
    const steps = (mode: Mode, given: Answers = answers) => stepsOf(types, evaluate(types, given), mode);
    const keys = (list: Step[]) => list.map(({questions}) => questions.map(({key}) => key));

    it('are pages or single questions', () => {
        expect(keys(steps('classic'))).toEqual([['q_rank', 'q_jobs'], ['q_spot', 'q_files', 'q_why']]);
        expect(keys(steps('conversational', {}))).toEqual([['q_rank'], ['q_jobs'], ['q_spot'], ['q_files']]);
    });

    it('fall back to the one before if the current one is hidden', () => {
        const [first, second, third] = stepsOf(survey, {...evaluate(survey, {}), pages: ['page_1', 'page_2', 'page_3']}, 'classic') as [Step, Step, Step];
        const at = (page: string) => ({page, question: null});
        expect(findStep(survey, [first, second, third], at('page_3'))).toBe(2);
        expect(findStep(survey, [first, third], at('page_2'))).toBe(0);
        expect(findStep(survey, [first, second], at(''))).toBe(0);
        expect(findStep(survey, [], at('page_1'))).toBe(0);
        const place = {page: 'page_2', question: 'q_why'};
        expect(findStep(types, steps('conversational'), place)).toBe(4);
        expect(findStep(types, steps('conversational', {}), place)).toBe(3);
        expect(findStep(types, steps('conversational'), at('page_2'))).toBe(2);
    });

    it('continue after the last answer on the page', () => {
        const go = (given: Answers, page: string) => resume(steps('conversational', given), evaluate(types, given), page).question;
        expect(go({}, 'page_1')).toBeNull();
        expect(go({q_rank: ['labs', 'books']}, 'page_1')).toBe('q_jobs');
        expect(go({q_jobs: [{place: 'x'}]}, 'page_1')).toBe('q_jobs');
        expect(go(answers, 'page_2')).toBe('q_why');
    });

    it('know their first error', () => {
        const error = (given: Answers) => {
            const evaluation = evaluate(survey, given);
            return firstError(stepsOf(survey, evaluation, 'classic')[0]!, evaluation);
        };
        expect(error({})).toBe('q_nps');
        expect(error({q_nps: 3})).toBe('q_improve');
        expect(error({q_nps: 9})).toBeNull();
    });
});

describe('random order', () => {
    const options = 'abcdefgh'.split('').map(key => ({key, label: key}));
    const order = (seed: number, more: Partial<Question> = {}) =>
        orderOptions(question({options, randomizeOptions: true, ...more}), seed).map(({key}) => key).join('');

    it('is the same for the same person, and complete', () => {
        expect(order(5)).toBe(order(5));
        expect([...order(5)].sort().join('')).toBe('abcdefgh');
        expect(new Set([1, 2, 3, 4, 5, 6].map(seed => order(seed))).size).toBeGreaterThan(4);
        expect(order(5, {key: 'other'})).not.toBe(order(5));
        expect(order(5, {randomizeOptions: false})).toBe('abcdefgh');
    });

    it('gives each option every place about equally often', () => {
        const firsts = Array.from({length: 8000}, (_value, seed) => order(seed)[0]);
        for (const {key} of options) {
            const count = firsts.filter(first => first === key).length;
            expect(count).toBeGreaterThan(850);
            expect(count).toBeLessThan(1150);
        }
    });

    it('leaves some options at the end', () => {
        for (const seed of [1, 2, 3, 4]) {
            expect(order(seed, {anchorLastOptions: ['c', 'a']}).slice(-2)).toBe('ac');
        }
    });
});

describe('files', () => {
    const t = createTranslator({files_toolarge: '{$a->name} > {$a->max}', files_wrongtype: 'type {$a}', files_max: '{$a} files', files_size: '{$a} MB', files_types: '{$a}'});

    it('are checked before they are sent', () => {
        const config = {maxBytes: 1572864, types: ['.pdf']};
        expect(checkFile({name: 'A.PDF', size: 1572864}, config, t)).toBeNull();
        expect(checkFile({name: 'a.pdf', size: 1572865}, config, t)).toBe('a.pdf > 1.5');
        expect(checkFile({name: 'a.pdf.exe', size: 1}, config, t)).toBe('type a.pdf.exe');
        expect(checkFile({name: 'a', size: 1}, {}, t)).toBeNull();
    });

    it('have a description of what is possible', () => {
        expect(describeFiles({maxFiles: 3, maxBytes: 1048576, types: ['.pdf', '.txt']}, t)).toBe('3 files\n1 MB\n.pdf, .txt');
        expect(describeFiles({}, t)).toBe('');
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
        anonymous: false, seed: 1,
    };
    const client = createClient(async() => null, async() => '', 1, false, '');
    const render = (more: Partial<SurveyData>) => renderToStaticMarkup(createElement(Player, {
        data: {...data, ...more}, client, editing: false, draftKey: {cmid: 1, userId: 2}, onContent: () => {}, onDone: () => {},
    }));
    const html = render({});
    expect(html).toContain('How likely are you to recommend Art &amp; Design?');
    expect(html).toContain('value="&lt;b&gt;Rooms&lt;/b&gt;"');
    expect(html).toContain('You chose Other. Why?');
    expect(html).not.toContain('Support');
    expect(render({pageId: 'page_2'})).toContain('type="range"');

    const types = {survey: typesFixture as unknown as Survey, answers: {q_rank: ['labs']}, pageId: 'page_1'};
    expect(render(types)).toContain('Where do you work?');
    expect(render(types)).not.toContain('What matters most?');
    const classic = {...typesFixture, settings: {renderMode: 'classic'}} as unknown as Survey;
    const page = render({...types, survey: classic, pageId: 'page_2', anonymous: true});
    expect(page).toContain('alt="Plan of the campus"');
    expect(page).toContain('accept=".txt,.pdf"');
    expect(page).toContain('files_anonymous');
});
