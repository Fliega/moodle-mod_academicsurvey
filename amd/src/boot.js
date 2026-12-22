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

import Notification from 'core/notification';
import Pending from 'core/pending';
import {getString} from 'core/str';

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
        const [message] = await Promise.all([getString('noplayer', 'mod_academicsurvey'), loadScript(url)]);
        window.AcademicSurveyApp.mount(element, {message});
    } catch (error) {
        Notification.exception(error);
    }
    pending.resolve();
};
