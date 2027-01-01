// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * What connects the apps with Moodle: texts, requests and files, with a server that works, refuses, keeps silent or has logged
 * the person out. The apps themselves are tested in frontend/tests.
 *
 * @module     mod_academicsurvey/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {load, modules, page, refusal, seen, server, settle, stub, texts} from './kit/moodle.mjs';

const APPS = {init: 'AcademicSurveyApp', build: 'AcademicSurveyBuilder', report: 'AcademicSurveyReport'};
const config = () => stubsOfMoodle('core/config');
// The apps fill in values themselves, so they get the texts as they are in the language file.
const named = (key) => texts[key] ?? assert.fail(`There is no text "${key}"`);

/** Starts an app and returns the options it gets. */
const start = async(name = 'init', attributes = '') => {
    page(`<div data-academicsurvey-region="app" data-academicsurvey-cmid="12" ${attributes}></div>`,
        {url: 'https://moodle.test/mod/academicsurvey/view.php?id=12'});
    stub('core/str', {getStrings: async(keys) => keys.map(({key}) => named(key))});
    Object.assign(config(), {sesskey: 'key', userId: 3});
    let options = null;
    window[APPS[name]] = {mount: (element, given) => {
        options = {element, ...given};
    }};
    const started = (await load('boot'))[name]('https://moodle.test/app.js');
    await settle();
    document.head.querySelector('script').dispatchEvent(new window.Event('load'));
    await started;
    return options;
};
/** Page of the survey, as the server sends it to somebody. */
const survey = (sesskey, userid) => `<script>M.cfg = {"sesskey":"${sesskey}","userId":${userid}};</script>`;
const caught = (promise) => promise.then(() => assert.fail('It has to fail'), (error) => error);

test('all modules load, and a page without a survey stays as it is', async() => {
    page();
    assert.deepEqual(modules(), ['boot', 'request']);
    await Promise.all(modules().map(load));
    await (await load('boot')).init('https://moodle.test/app.js');
    assert.deepEqual(seen.exceptions, []);
});

test('each app gets its texts and what it needs', async() => {
    const player = await start('init', 'data-academicsurvey-editing="1"');
    assert.deepEqual([player.cmid, player.editing, player.userId], [12, true, 3]);
    assert.equal(player.doneUrl, 'https://moodle.test/mod/academicsurvey/view.php?id=12&done=1');
    assert.equal(player.strings.submit, named('player:submit'));
    const builder = await start('build', 'data-academicsurvey-notice="Names"');
    assert.equal(builder.notice, 'Names');
    assert.equal(builder.strings['builder:publish'], named('builder:publish'));
    const report = await start('report');
    assert.equal(report.exportUrl, 'https://moodle.test/mod/academicsurvey/export.php?id=12');
    assert.equal(report.strings['report:hidden'], named('report:hidden'));
});

test('a service gets its arguments, and its refusal arrives with code and message', async() => {
    const {call} = await start();
    server.answers({save_draft: {saved: true}, submit_response: () => {
        throw refusal('state:closed', 'This survey closed on Monday.');
    }});
    assert.deepEqual(await call('save_draft', {cmid: 12, answers: '{"q":"p<0.05"}'}), {saved: true});
    assert.deepEqual(server.named('mod_academicsurvey_save_draft')[0].args, {cmid: 12, answers: '{"q":"p<0.05"}'});
    const error = await caught(call('submit_response', {}));
    assert.deepEqual([error.errorcode, error.message], ['state:closed', 'This survey closed on Monday.']);
});

for (const [state, key] of Object.entries({refused: 'connection', down: 'connection', garbage: 'connection', loggedout: 'session'})) {
    test(`the page stays, and people read what to do: server "${state}"`, async() => {
        const {call, upload} = await start();
        server.state = state;
        assert.equal((await caught(call('save_draft', {}))).message, named(`error:${key}`));
        if (state !== 'loggedout') {
            assert.equal((await caught(upload({question: 'q'}, 'file'))).message, named(`error:${key}`));
        }
        assert.deepEqual([seen.signin, seen.went, seen.exceptions], [[], [], []]);
    });
}

test('a request that is never answered ends, a draft first', async(t) => {
    const {call, upload} = await start();
    t.mock.timers.enable({apis: ['setTimeout']});
    server.state = 'hanging';
    const ended = [];
    const watch = (name, promise) => caught(promise).then((error) => ended.push([name, error.message]));
    watch('load', call('get_bootstrap_data', {}));
    watch('draft', call('save_draft', {}));
    watch('submit', call('submit_response', {}));
    watch('report', call('get_analytics', {}));
    watch('file', upload({question: 'q'}, 'file'));
    const order = [];
    for (const seconds of [29, 1, 15, 45, 90, 420]) {
        t.mock.timers.tick(seconds * 1000);
        await settle();
        order.push(ended.map(([name]) => name).join(' '));
    }
    assert.deepEqual(order, ['', 'draft', 'draft load', 'draft load submit', 'draft load submit report', 'draft load submit report file']);
    assert.deepEqual([...new Set(ended.map(([, message]) => message))], [named('error:timeout')]);
});

test('after a new login in another tab the same answers are sent with the new key', async() => {
    const {call, upload} = await start();
    let isout = true;
    server.answers({
        submit_response: () => {
            if (isout) {
                throw refusal('invalidsesskey');
            }
            return {submitted: true, errors: []};
        },
        'upload.php': (body) => (body.get('sesskey') === 'fresh' ? {name: 'abc/notes.txt'} : {error: 'Wrong key', errorcode: 'invalidsesskey'}),
        'view.php': () => {
            isout = false;
            return survey('fresh', 3);
        },
    });
    assert.deepEqual(await call('submit_response', {answers: '{"q":1}'}), {submitted: true, errors: []});
    assert.deepEqual(server.named('submit_response').map(({args}) => args), [{answers: '{"q":1}'}, {answers: '{"q":1}'}]);
    assert.equal(config().sesskey, 'fresh');

    config().sesskey = 'key';
    assert.equal(await upload({question: 'q_files', versionid: '4'}, 'file'), 'abc/notes.txt');
    const sent = server.named('upload.php').at(-1).args;
    assert.deepEqual(['id', 'question', 'versionid', 'sesskey', 'file'].map((name) => String(sent.get(name))), ['12', 'q_files', '4', 'fresh', 'file']);
});

test('two requests that fail at the same moment after a new login both go through with the new key', async() => {
    const {call} = await start();
    const answer = (data) => () => {
        if (config().sesskey === 'key') {
            throw refusal('invalidsesskey');
        }
        return data;
    };
    server.answers({save_draft: answer({saved: true}), submit_response: answer({submitted: true, errors: []}), 'view.php': survey('fresh', 3)});
    assert.deepEqual(await Promise.all([call('save_draft', {answers: '{}'}), call('submit_response', {answers: '{}'})]),
        [{saved: true}, {submitted: true, errors: []}]);
});

test('a page in the background does not ask for a new key, because somebody may be logging in at that moment', async() => {
    const {call} = await start();
    server.answers({save_draft: () => {
        throw refusal('invalidsesskey');
    }, 'view.php': survey('fresh', 3)});
    Object.defineProperty(document, 'hidden', {value: true, configurable: true});
    try {
        assert.equal((await caught(call('save_draft', {answers: '{}'}))).message, named('error:session'));
    } finally {
        delete document.hidden;
    }
    assert.equal(server.named('view.php').length, 0);
});

test('answers are not sent in the name of somebody else who has logged in at the same computer', async() => {
    const {call} = await start();
    server.answers({submit_response: () => {
        throw refusal('invalidsesskey');
    }, 'view.php': survey('fresh', 44)});
    const error = await caught(call('submit_response', {answers: '{}'}));
    assert.equal(error.message, named('error:session'));
    assert.equal(server.named('submit_response').length, 1);
    assert.equal(config().sesskey, 'key');
});

test('a refused file says why', async() => {
    const {upload} = await start();
    server.answers({'upload.php': {error: 'Files of this type are not possible here.', errorcode: 'error:filetype'}});
    assert.equal((await caught(upload({question: 'q'}, 'file'))).message, 'Files of this type are not possible here.');
});
