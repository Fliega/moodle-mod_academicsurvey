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
import {getStrings} from 'core/str';
import {notifyFilterContentUpdated} from 'core_filters/events';
import {call, post, prepare} from 'mod_academicsurvey/request';

const COMPONENT = 'mod_academicsurvey';

// Milliseconds after which a request counts as failed. Submitting waits for the last draft, so a draft is given up first. What
// changes a lot or reads all answers of a large survey, and a file on a slow line, may take longer.
const TIMEOUTS = {
    'save_draft': 30000,
    'submit_response': 90000,
    'save_version': 90000,
    'get_analytics': 180000,
    'get_crosstab': 180000,
    'get_comments': 180000,
    upload: 600000,
};

// Names of the language strings the app uses, without the prefix "player:".
const STRINGS = [
    'back', 'characters', 'charactersof', 'choose', 'clear', 'draft_browser', 'draft_error', 'draft_saved', 'draft_saving',
    'empty', 'error_cell', 'error_date', 'error_email', 'error_fewwords', 'error_invalid', 'error_manywords', 'error_mask',
    'error_nofile', 'error_number', 'error_pattern', 'error_required', 'error_rows', 'error_toofew', 'error_toofew_points',
    'error_toofew_rows', 'error_toolarge', 'error_toolong', 'error_toomany', 'error_toomany_files', 'error_toomany_points',
    'error_toomany_rows', 'error_tooshort', 'error_toosmall', 'files_anonymous', 'files_error', 'files_max', 'files_remove',
    'files_removename', 'files_size', 'files_toolarge', 'files_types', 'files_uploading', 'files_wrongtype', 'loaderror',
    'loading', 'mask', 'mode_classic', 'mode_conversational', 'next', 'notanswered', 'optiontext', 'outdated', 'page', 'point',
    'point_add', 'point_many', 'point_one', 'point_range', 'point_remove', 'point_x', 'point_y', 'problems', 'progress',
    'rank_down', 'rank_hint', 'rank_place', 'rank_remove', 'rank_removed', 'rank_up', 'required', 'retry', 'row', 'row_add',
    'row_remove', 'selectmax', 'selectmin', 'selectrange', 'step', 'step_back', 'step_next', 'submit', 'submiterror',
    'submitting', 'update', 'words', 'wordsof',
];

// Names of the language strings the builder uses as well, without the prefix "builder:".
const BUILDER_STRINGS = [
    'actionalways', 'actionmatch', 'actionrule', 'actions', 'actions_hint', 'actions_unnamed', 'addpage', 'addquestion',
    'advanced', 'anchored', 'answering', 'blocked', 'calculated', 'calculated_hint', 'calculated_nonumbers', 'calculatedadd',
    'choose', 'close', 'code', 'codes_hint', 'codesfill', 'column', 'columnadd', 'columns', 'conditional', 'conflict',
    'content', 'content_hint', 'contenthtml', 'date_hint', 'delete', 'drag', 'dropdown', 'duplicate', 'entrydelete',
    'filetypes', 'filetypes_hint', 'format', 'format_choice', 'format_date', 'format_email', 'format_number', 'format_text',
    'formulajson', 'hastext', 'heading', 'helptext', 'highlabel', 'image', 'image_error', 'image_replace', 'image_toolarge',
    'image_uploading', 'imagealt', 'imagealt_hint', 'inputplaceholder', 'inspector', 'jsonerror', 'key', 'key_hint',
    'keypublished', 'keyrename', 'keytaken', 'keywrong', 'limit', 'limitaction', 'limitaction_close_survey',
    'limitaction_hide_branch', 'limitaction_skip_to_end', 'limitadd', 'limitalways', 'limitfull', 'limitmatch', 'limitname',
    'limitpage', 'limitrule', 'limits', 'limits_hint', 'limittaken', 'limittaken_hidden', 'limittarget', 'loaderror', 'locked',
    'longtext_hint', 'lowlabel', 'mask', 'mask_hint', 'max', 'maxfiles', 'maxlength', 'maxpoints', 'maxrows', 'maxselected',
    'maxsize', 'maxwords', 'message', 'messageadd', 'messagebody', 'messageplaceholder', 'messageplaceholder_hint',
    'messagerole', 'messages_norole', 'messagesubject', 'min', 'minlength', 'minpoints', 'minrows', 'minselected', 'minwords',
    'mode', 'mode_classic', 'mode_conversational', 'modeswitch', 'movedown', 'moveup', 'multiple', 'noselection', 'notice',
    'operands', 'operation', 'operation_average', 'operation_difference', 'operation_max', 'operation_min', 'operation_sum',
    'operator_answered', 'operator_atleast', 'operator_atmost', 'operator_contains', 'operator_containsnot', 'operator_is',
    'operator_isnot', 'operator_less', 'operator_more', 'operator_unanswered', 'option', 'optionadd', 'options', 'page',
    'pagedelete', 'pagedown', 'pagetitle', 'pagetitle_placeholder', 'pageup', 'pagevisibleif', 'partdelete', 'partdown',
    'partup', 'pattern', 'pattern_hint', 'patternmessage', 'placeholder', 'placeholder_hint', 'problems', 'publish',
    'published', 'publisherror', 'publishing', 'question', 'questionnumber', 'random', 'random_hint', 'receipt', 'redo',
    'reload', 'required', 'row', 'rowadd', 'rows', 'ruleadd', 'rulealways', 'rulecondition', 'ruledelete', 'rulejson',
    'rulejson_hint', 'rulematch', 'rulematch_and', 'rulematch_or', 'rulenonames', 'ruleoperator', 'rulequestion', 'ruleremove',
    'rulevalue', 'saved', 'savedraft', 'savedrafts', 'saveerror', 'saving', 'settings', 'showhtml', 'showprogress', 'step',
    'tab_codes', 'tab_general', 'tab_logic', 'test', 'test_answer', 'test_done', 'test_group', 'test_hint', 'test_loading',
    'test_noanswer', 'test_nogroup', 'test_param', 'test_restart', 'test_result', 'test_role', 'testopen', 'type',
    'type_file_upload', 'type_hotspot', 'type_likert_matrix', 'type_long_text', 'type_multi_choice', 'type_nps',
    'type_ranked_choice', 'type_repeating_table', 'type_section_info', 'type_short_text', 'type_single_choice', 'type_slider',
    'undo', 'unpublished', 'variable_default', 'variable_name', 'variable_param', 'variable_source', 'variableadd', 'variables',
    'variables_hint', 'version', 'versionchanged', 'view', 'visibleif', 'webhook', 'webhookadd', 'webhookurl',
    'webhookurl_hint', 'webhookurl_unnamed',
];

// Names of the language strings the reports use, without the prefix "report:".
const REPORT_STRINGS = [
    'addtag', 'all', 'alltags', 'answer', 'answered', 'by', 'cohort', 'cohorts', 'comment', 'compare', 'detractors', 'duration',
    'duration_value', 'empty', 'everybody', 'export', 'export_all', 'export_anonymous', 'export_content', 'export_format',
    'export_format_csv', 'export_format_pdf', 'export_format_xlsx', 'export_named', 'export_questions', 'export_responses',
    'export_texts', 'export_values', 'export_values_both', 'export_values_codes', 'export_values_labels', 'few', 'fewfiltered',
    'fewresponses', 'filter', 'first', 'from', 'group', 'groups', 'hidden', 'hidden_note', 'loaderror', 'loading', 'max',
    'mean', 'median', 'min', 'newtag', 'next', 'noanswer', 'noanswers', 'nocomments', 'nocompare', 'nogroup', 'onefilter',
    'optiontext', 'othervalues', 'page', 'pages', 'passives', 'people', 'period', 'place', 'previous', 'promoters', 'quality',
    'quality_flagged', 'quality_good', 'question', 'removed', 'reset', 'responses', 'samequestion', 'score', 'share',
    'showcomments', 'showfiles', 'speeders', 'speeders_note', 'straightliners', 'straightliners_note', 'tab_comments',
    'tab_compare', 'tab_export', 'tab_overview', 'tagerror', 'tagfilter', 'taghint', 'turnout', 'turnout_note', 'until',
    'variable', 'views',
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

// The apps by the name under which their scripts start them, with the texts they need. Only those of the player lose their prefix.
const withPrefix = (names, prefix) => names.map(name => [`${prefix}:${name}`, `${prefix}:${name}`]);
const PLAYER_KEYS = STRINGS.map(name => [name, `player:${name}`]);
const APPS = {
    AcademicSurveyApp: PLAYER_KEYS,
    AcademicSurveyBuilder: [...PLAYER_KEYS, ...withPrefix(BUILDER_STRINGS, 'builder')],
    AcademicSurveyReport: withPrefix(REPORT_STRINGS, 'report'),
};

/**
 * Load the texts of an app.
 *
 * @param {Array} keys Name in the app and name of the language string, for each text.
 * @returns {Promise<Object>} Texts by name.
 */
const loadStrings = async(keys) => {
    const texts = await getStrings(keys.map(([, key]) => ({key, component: COMPONENT})));
    return Object.fromEntries(keys.map(([name], i) => [name, texts[i]]));
};

/**
 * Send a file to the plugin.
 *
 * @param {Number} cmid ID of the course module.
 * @param {Object} fields What the file is for. Without a question it is an image for one.
 * @param {File} file File.
 * @returns {Promise<String>} Name under which the server keeps the file.
 */
const upload = async(cmid, fields, file) => {
    const url = `${M.cfg.wwwroot}/mod/academicsurvey/upload.php`;
    return (await post(url, {...fields, id: cmid, file}, TIMEOUTS.upload)).name;
};

/**
 * Start an app in its element on the page.
 *
 * @param {String} url Address of the script.
 * @param {String} name Name of the app.
 * @param {Function} getOptions Gets the element and returns the options that only this app has.
 */
const start = async(url, name, getOptions) => {
    const element = document.querySelector('[data-academicsurvey-region="app"]');
    if (!element) {
        return;
    }
    const pending = new Pending('mod_academicsurvey/boot');
    try {
        const [strings] = await Promise.all([loadStrings(APPS[name]), loadScript(url), prepare()]);
        const cmid = Number(element.dataset.academicsurveyCmid);
        window[name].mount(element, {
            strings,
            cmid,
            // The app shows errors itself, next to the content.
            call: (service, args) => call(`${COMPONENT}_${service}`, args, TIMEOUTS[service]),
            upload: (fields, file) => upload(cmid, fields, file),
            onContent: node => notifyFilterContentUpdated([node]),
            ...getOptions(element, `${M.cfg.wwwroot}/mod/academicsurvey/view.php?id=${cmid}`),
        });
    } catch (error) {
        Notification.exception(error);
    }
    pending.resolve();
};

/**
 * Start the page for answering.
 *
 * @param {String} url Address of the script.
 * @returns {Promise}
 */
export const init = url => start(url, 'AcademicSurveyApp', (element, viewUrl) => ({
    editing: Boolean(element.dataset.academicsurveyEditing),
    userId: M.cfg.userId,
    doneUrl: `${viewUrl}&done=1`,
}));

/**
 * Start the page for editing the questions.
 *
 * @param {String} url Address of the script.
 * @returns {Promise}
 */
export const build = url => start(url, 'AcademicSurveyBuilder', (element, viewUrl) => ({
    notice: element.dataset.academicsurveyNotice,
    viewUrl,
}));

/**
 * Start the page with the results.
 *
 * @param {String} url Address of the script.
 * @returns {Promise}
 */
export const report = url => start(url, 'AcademicSurveyReport', element => ({
    // With the survey in it, because only the address is left after a new login.
    exportUrl: `${M.cfg.wwwroot}/mod/academicsurvey/export.php?id=${element.dataset.academicsurveyCmid}`,
    sesskey: M.cfg.sesskey,
}));
