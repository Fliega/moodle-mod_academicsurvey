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
 * Requests to the server that leave the page as it is when they fail.
 *
 * core/ajax opens the sign-in page when the login has ended, and waits for ever for a server that does not answer. Both lose
 * what somebody has typed or block the page. Here every request ends, and the person reads what happened and what to do.
 *
 * @module     mod_academicsurvey/request
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';
import {getStrings} from 'core/str';

/** @var {Number} Milliseconds after which a request counts as lost. */
const LIMIT = 45000;

/** @var {String[]} Answers of Moodle to a request with an ended or replaced session. */
const SESSION = ['servicerequireslogin', 'invalidsesskey'];

const KEYS = {errorconnection: 'error:connection', errorsession: 'error:session', errortimeout: 'error:timeout'};

// Messages by code. An error has its message with it, because the apps show errors next to the content.
let texts = {};

/**
 * Load the messages. They have to be there before the connection is lost.
 *
 * @returns {Promise}
 */
export const prepare = async() => {
    const values = await getStrings(Object.values(KEYS).map(key => ({key, component: 'mod_academicsurvey'})));
    texts = Object.fromEntries(Object.keys(KEYS).map((code, i) => [code, values[i]]));
};

/**
 * An error with a code.
 *
 * @param {String} code
 * @param {String} message
 * @returns {Error}
 */
const failure = (code, message = code) => Object.assign(new Error(message), {errorcode: code});

/**
 * Fetch an address, but not for ever.
 *
 * @param {String} url
 * @param {Object} options
 * @param {Number} limit Milliseconds.
 * @param {Function} read Reads the body. It counts towards the limit as well.
 * @returns {Promise}
 */
const load = async(url, options, limit, read) => {
    const control = new AbortController();
    let late = false;
    const timer = window.setTimeout(() => {
        late = true;
        control.abort();
    }, limit);
    try {
        return await read(await window.fetch(url, {credentials: 'same-origin', signal: control.signal, ...options}));
    } catch {
        const code = late ? 'errortimeout' : 'errorconnection';
        throw failure(code, texts[code]);
    } finally {
        window.clearTimeout(timer);
    }
};

/**
 * Get the session key again after a new login in another tab.
 *
 * The key stands in every page. It is only taken over when the same person has logged in: at a shared computer, nothing may be
 * saved in the name of the next person.
 *
 * @param {String} used Key of the request that has failed.
 * @returns {Promise<Boolean>} Whether there is a new key.
 */
const renewKey = async(used) => {
    if (Config.sesskey !== used) {
        // Another request has failed at the same time and was quicker.
        return true;
    }
    if (document.hidden) {
        // Somebody may be logging in again in another tab right now. Another request with the old session could end that login.
        return false;
    }
    try {
        const page = await load(window.location.href, {}, LIMIT, response => response.text());
        const key = page.match(/"sesskey":"(\w+)"/)?.[1];
        const user = page.match(/"userId":(\d+)/)?.[1];
        if (!key || key === used || Number(user) !== Number(Config.userId)) {
            return false;
        }
        Config.sesskey = key;
        return true;
    } catch {
        return false;
    }
};

/**
 * Read an answer. An error page instead of an answer counts as no connection, and only an ended session gets its own code.
 *
 * @param {Object|null} answer
 * @returns {Object}
 */
const check = (answer) => {
    const problem = answer?.exception ?? (answer?.errorcode ? answer : null);
    if (problem) {
        const code = SESSION.includes(problem.errorcode) ? 'errorsession' : problem.errorcode;
        throw failure(code, texts[code] ?? problem.message ?? problem.error);
    }
    if (!answer) {
        throw failure('errorconnection', texts.errorconnection);
    }
    return answer;
};

/**
 * Send something. After a new login in another tab it is sent once more, with the new session key.
 *
 * @param {Function} request Sends it and returns a promise with the answer.
 * @returns {Promise<Object>}
 */
const send = async(request) => {
    const used = Config.sesskey;
    try {
        return check(await request());
    } catch (error) {
        if (error.errorcode !== 'errorsession' || !await renewKey(used)) {
            throw error;
        }
        return check(await request());
    }
};

/**
 * Call a web service. An ended session rejects the promise instead of leaving the page.
 *
 * @param {String} methodname
 * @param {Object} args
 * @param {Number} limit Milliseconds after which the request counts as lost.
 * @returns {Promise}
 */
export const call = async(methodname, args, limit = LIMIT) => {
    const {data} = await send(async() => {
        const url = `${Config.wwwroot}/lib/ajax/service.php?sesskey=${Config.sesskey}&info=${methodname}`;
        const answer = await load(url, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify([{index: 0, methodname, args}]),
        }, limit, response => response.json());
        return Array.isArray(answer) ? answer[0] : answer;
    });
    return data;
};

/**
 * Send a form with a file to a page of Moodle.
 *
 * @param {String} url
 * @param {Object} fields Everything but the session key.
 * @param {Number} limit Milliseconds after which the request counts as lost.
 * @returns {Promise<Object>}
 */
export const post = (url, fields, limit) => send(() => {
    const body = new FormData();
    Object.entries({...fields, sesskey: Config.sesskey}).forEach(([name, value]) => body.append(name, value));
    return load(url, {method: 'POST', body}, limit, response => response.json());
});
