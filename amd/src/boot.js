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
 * Loads the app of a survey and starts it.
 *
 * The app is built from frontend/ into dist/ and is not an AMD module, so it is loaded as a plain script.
 *
 * @module     mod_academicsurvey/boot
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call} from 'core/ajax';
import Notification from 'core/notification';
import Pending from 'core/pending';
import {getStrings} from 'core/str';
import {notifyFilterContentUpdated} from 'core_filters/events';

const COMPONENT = 'mod_academicsurvey';

// Names of the language strings the app uses, without the prefix "player:".
const STRINGS = [
    'back', 'characters', 'charactersof', 'choose', 'clear', 'draft_browser', 'draft_error', 'draft_saved', 'draft_saving',
    'empty', 'error_date', 'error_email', 'error_fewwords', 'error_invalid', 'error_manywords', 'error_mask', 'error_number',
    'error_pattern', 'error_required', 'error_rows', 'error_toofew', 'error_toolarge', 'error_toolong', 'error_toomany',
    'error_tooshort', 'error_toosmall', 'loaderror', 'loading', 'mask', 'next', 'notanswered', 'optiontext', 'outdated', 'page',
    'problems', 'progress', 'required', 'retry', 'selectmax', 'selectmin', 'selectrange', 'submit', 'submiterror', 'submitting',
    'unsupported', 'update', 'words', 'wordsof',
];

/**
 * Load a script.
 *
 * @param {String} url Address of the script.
 * @returns {Promise} Resolved when the script has run.
 */
const loadScript = url => new Promise((resolve, reject) => {
    const script = document.createElement('script');
    script.src = url;
    script.addEventListener('load', resolve);
    script.addEventListener('error', () => reject(new Error(`Could not load ${url}`)));
    document.head.append(script);
});

/**
 * Load the texts of the app.
 *
 * @returns {Promise<Object>} Texts by name.
 */
const loadStrings = async() => {
    const texts = await getStrings(STRINGS.map(name => ({key: `player:${name}`, component: COMPONENT})));
    return Object.fromEntries(STRINGS.map((name, i) => [name, texts[i]]));
};

/**
 * Start the app.
 *
 * @param {String} url Address of the app.
 */
export const init = async(url) => {
    const element = document.querySelector('[data-academicsurvey-region="app"]');
    if (!element) {
        return;
    }
    const pending = new Pending('mod_academicsurvey/boot');
    try {
        const [strings] = await Promise.all([loadStrings(), loadScript(url)]);
        const cmid = Number(element.dataset.academicsurveyCmid);
        window.AcademicSurveyApp.mount(element, {
            strings,
            cmid,
            editing: Boolean(element.dataset.academicsurveyEditing),
            userId: M.cfg.userId,
            doneUrl: `${M.cfg.wwwroot}/mod/academicsurvey/view.php?id=${cmid}&done=1`,
            // The app shows errors itself, next to the answers.
            call: (name, args) => Promise.resolve(call([{methodname: `${COMPONENT}_${name}`, args}])[0]),
            onContent: node => notifyFilterContentUpdated([node]),
        });
    } catch (error) {
        Notification.exception(error);
    }
    pending.resolve();
};
