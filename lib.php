<?php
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
 * Callbacks of the Academic Survey activity.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_academicsurvey\local\calendar;
use mod_academicsurvey\local\gradebook;
use mod_academicsurvey\local\images;
use mod_academicsurvey\local\report\comments;
use mod_academicsurvey\local\responses;
use mod_academicsurvey\local\settings;
use mod_academicsurvey\local\survey;
use mod_academicsurvey\local\uploads;

/**
 * Features the activity supports.
 *
 * @param string $feature FEATURE_xx constant.
 * @return mixed True if supported, a value for features that need one, null if unknown.
 */
function academicsurvey_supports($feature) {
    return match ($feature) {
        FEATURE_MOD_INTRO, FEATURE_SHOW_DESCRIPTION, FEATURE_BACKUP_MOODLE2, FEATURE_GRADE_HAS_GRADE,
        FEATURE_COMPLETION_TRACKS_VIEWS, FEATURE_COMPLETION_HAS_RULES => true,
        FEATURE_GROUPS, FEATURE_GROUPINGS => false,
        FEATURE_MOD_PURPOSE => MOD_PURPOSE_COMMUNICATION,
        default => null,
    };
}

/**
 * Add a survey.
 *
 * @param stdClass $data Data of the settings form.
 * @param mod_academicsurvey_mod_form|null $mform The form.
 * @return int ID of the new survey.
 */
function academicsurvey_add_instance(stdClass $data, ?mod_academicsurvey_mod_form $mform = null): int {
    global $DB;
    settings::prepare($data);
    unset($data->active_version_id);
    $data->timecreated = $data->timemodified = \core\di::get(\core\clock::class)->time();
    $data->id = (int) $DB->insert_record('academicsurvey', $data);
    academicsurvey_after_save($data);
    return $data->id;
}

/**
 * Save the settings of a survey.
 *
 * @param stdClass $data Data of the settings form.
 * @param mod_academicsurvey_mod_form|null $mform The form.
 * @return bool True on success.
 */
function academicsurvey_update_instance(stdClass $data, ?mod_academicsurvey_mod_form $mform = null): bool {
    global $DB;
    $data->id = (int) $data->instance;
    settings::prepare($data, $DB->get_record('academicsurvey', ['id' => $data->id], '*', MUST_EXIST));
    unset($data->active_version_id, $data->timecreated);
    $data->timemodified = \core\di::get(\core\clock::class)->time();
    $DB->update_record('academicsurvey', $data);
    academicsurvey_after_save($data);
    return true;
}

/**
 * Update grades and the calendar after the settings were saved.
 *
 * @param stdClass $data Data of the settings form with the ID of the survey.
 */
function academicsurvey_after_save(stdClass $data): void {
    global $DB;
    // The form does not hold every column, and grades need all of them.
    $survey = $DB->get_record('academicsurvey', ['id' => $data->id], '*', MUST_EXIST);
    if (isset($data->cmidnumber)) {
        $survey->cmidnumber = $data->cmidnumber;
    }
    academicsurvey_update_grades($survey);
    calendar::update($survey, (int) $data->coursemodule);
    $expected = $data->completionexpected ?? null;
    \core_completion\api::update_completion_date_event($data->coursemodule, 'academicsurvey', $data->id, $expected ?: null);
}

/**
 * Delete a survey with everything in it.
 *
 * @param int $id ID of the survey.
 * @return bool True on success, false if there is no such survey.
 */
function academicsurvey_delete_instance(int $id): bool {
    global $DB;
    $survey = $DB->get_record('academicsurvey', ['id' => $id]);
    if (!$survey) {
        return false;
    }
    $cm = get_coursemodule_from_instance('academicsurvey', $id);
    if ($cm) {
        \core_completion\api::update_completion_date_event($cm->id, 'academicsurvey', $id, null);
    }
    $transaction = $DB->start_delegated_transaction();
    responses::delete_all($id);
    $versions = 'SELECT id FROM {academicsurvey_versions} WHERE academicsurveyid = ?';
    $DB->delete_records_subquery('academicsurvey_translations', 'version_id', 'id', $versions, [$id]);
    $DB->delete_records('academicsurvey_versions', ['academicsurveyid' => $id]);
    $DB->delete_records('academicsurvey_quotas', ['academicsurveyid' => $id]);
    $DB->delete_records('academicsurvey', ['id' => $id]);
    $transaction->allow_commit();
    (new gradebook($survey))->delete_item();
    return true;
}

/**
 * Course module information that is kept in the course cache.
 *
 * @param stdClass $coursemodule Record of course_modules.
 * @return cached_cm_info|false False if the survey does not exist.
 */
function academicsurvey_get_coursemodule_info($coursemodule) {
    global $DB;
    $fields = 'id, name, intro, introformat, timeopen, timeclose, completionsubmit';
    $survey = $DB->get_record('academicsurvey', ['id' => $coursemodule->instance], $fields);
    if (!$survey) {
        return false;
    }
    $info = new cached_cm_info();
    $info->name = $survey->name;
    if ($coursemodule->showdescription) {
        $info->content = format_module_intro('academicsurvey', $survey, $coursemodule->id, false);
    }
    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC) {
        $info->customdata['customcompletionrules']['completionsubmit'] = (int) $survey->completionsubmit;
    }
    foreach (['timeopen', 'timeclose'] as $field) {
        if ($survey->$field) {
            $info->customdata[$field] = (int) $survey->$field;
        }
    }
    return $info;
}

/**
 * Create or update the grade item of a survey.
 *
 * @param stdClass $survey Record of the academicsurvey table.
 * @param stdClass[]|string|null $grades Grades, or the word reset to delete all of them.
 * @return int GRADE_UPDATE_OK or GRADE_UPDATE_FAILED.
 */
function academicsurvey_grade_item_update($survey, $grades = null): int {
    return (new gradebook($survey))->update_item($grades);
}

/**
 * Send grades of a survey to the gradebook.
 *
 * @param stdClass $survey Record of the academicsurvey table.
 * @param int $userid User, 0 for all.
 * @param bool $nullifnone Not used, people who have not submitted always get an empty grade.
 */
function academicsurvey_update_grades($survey, $userid = 0, $nullifnone = true): void {
    (new gradebook($survey))->update_grades((int) $userid);
}

/**
 * Delete the grades of all surveys of a course.
 *
 * @param int $courseid Course.
 * @param string $type Not used.
 */
function academicsurvey_reset_gradebook($courseid, $type = ''): void {
    global $DB;
    foreach ($DB->get_records('academicsurvey', ['course' => $courseid]) as $survey) {
        academicsurvey_grade_item_update($survey, 'reset');
    }
}

/**
 * Options in the form that resets a course.
 *
 * @param MoodleQuickForm $mform Form.
 */
function academicsurvey_reset_course_form_definition(&$mform): void {
    $mform->addElement('header', 'academicsurveyheader', get_string('modulenameplural', 'mod_academicsurvey'));
    $mform->addElement('advcheckbox', 'reset_academicsurvey', get_string('resetresponses', 'mod_academicsurvey'));
}

/**
 * Defaults of the form that resets a course.
 *
 * @param stdClass $course Course.
 * @return array
 */
function academicsurvey_reset_course_form_defaults($course): array {
    return ['reset_academicsurvey' => 1];
}

/**
 * Reset the surveys of a course.
 *
 * @param stdClass $data Data of the reset form.
 * @return array[] What was done, each with component, item and error.
 */
function academicsurvey_reset_userdata($data): array {
    global $DB;
    $component = get_string('modulenameplural', 'mod_academicsurvey');
    $status = [];
    if (!empty($data->reset_academicsurvey)) {
        foreach ($DB->get_fieldset_select('academicsurvey', 'id', 'course = ?', [$data->courseid]) as $id) {
            responses::delete_all((int) $id);
        }
        if (empty($data->reset_gradebook_grades)) {
            academicsurvey_reset_gradebook($data->courseid);
        }
        $item = get_string('resetresponses', 'mod_academicsurvey');
        $status[] = ['component' => $component, 'item' => $item, 'error' => false];
    }
    if (!empty($data->timeshift)) {
        $DB->set_field('academicsurvey', 'timereminded', 0, ['course' => $data->courseid]);
        $shifted = shift_course_mod_dates('academicsurvey', ['timeopen', 'timeclose'], $data->timeshift, $data->courseid);
        $status[] = ['component' => $component, 'item' => get_string('date'), 'error' => !$shifted];
    }
    return $status;
}

/**
 * Bring the calendar up to date.
 *
 * @param int $courseid Course, 0 for all.
 * @param int|stdClass|null $instance Survey or its ID, null for all.
 * @param stdClass|null $cm Course module of the survey.
 * @return bool True on success.
 */
function academicsurvey_refresh_events($courseid = 0, $instance = null, $cm = null): bool {
    global $DB;
    $conditions = $courseid ? ['course' => $courseid] : [];
    if ($instance) {
        $conditions = ['id' => is_object($instance) ? $instance->id : $instance];
    }
    foreach ($DB->get_records('academicsurvey', $conditions) as $survey) {
        $module = get_coursemodule_from_instance('academicsurvey', $survey->id, $survey->course);
        if ($module) {
            calendar::update($survey, (int) $module->id);
        }
    }
    return true;
}

/**
 * What a person can do about an entry in the calendar.
 *
 * @param calendar_event $event Entry.
 * @param \core_calendar\action_factory $factory Creates the action.
 * @param int $userid User, 0 for the current one.
 * @return \core_calendar\local\event\entities\action_interface|null Null if there is nothing to do.
 */
function mod_academicsurvey_core_calendar_provide_event_action(
    calendar_event $event,
    \core_calendar\action_factory $factory,
    int $userid = 0
) {
    global $USER;
    return calendar::action($event, $factory, $userid ?: (int) $USER->id);
}

/**
 * Dates to which an entry in the calendar can be moved.
 *
 * @param calendar_event $event Entry.
 * @param stdClass $survey Record of the survey.
 * @return array First and last date, each null or with a text that explains it.
 */
function mod_academicsurvey_core_calendar_get_valid_event_timestart_range(calendar_event $event, stdClass $survey): array {
    return calendar::range($event, $survey);
}

/**
 * Change the date of a survey after its entry in the calendar was moved.
 *
 * @param calendar_event $event Entry.
 * @param stdClass $survey Record of the survey.
 */
function mod_academicsurvey_core_calendar_event_timestart_updated(calendar_event $event, stdClass $survey): void {
    calendar::move($event, $survey);
}

/**
 * Send a file: an image of a question, or a file from a submitted response.
 *
 * @param stdClass $course Course.
 * @param stdClass|cm_info $cm Course module.
 * @param context $context Context.
 * @param string $filearea Area.
 * @param string[] $args ID of the item, folders and name.
 * @param bool $forcedownload Whether to download the file instead of showing it.
 * @param array $options More options for sending the file.
 * @return bool False if there is no such file for this person.
 */
function academicsurvey_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []): bool {
    global $DB;
    $areas = [images::AREA, uploads::STORED, comments::AREA];
    if ($context->contextlevel != CONTEXT_MODULE || !in_array($filearea, $areas, true)) {
        return false;
    }
    require_login($course, false, $cm);
    $itemid = (int) array_shift($args);
    if ($filearea === comments::AREA) {
        if (count($args) !== 3 || !has_capability('mod/academicsurvey:viewreports', $context)) {
            return false;
        }
        $file = (new comments(survey::from_cmid((int) $cm->id)))->file($args[0], $args[1]);
        if (!$file) {
            return false;
        }
        send_stored_file($file, null, 0, true, $options);
    }
    if ($filearea === uploads::STORED) {
        $completed = ['id' => $itemid, 'academicsurveyid' => $cm->instance, 'status' => responses::COMPLETED];
        if (
            !has_capability('mod/academicsurvey:viewreports', $context)
            || !$DB->record_exists('academicsurvey_responses', $completed)
        ) {
            return false;
        }
        // People can upload anything, so browsers must not run it as a part of the site.
        $forcedownload = true;
    }
    $name = array_pop($args);
    $path = $args ? '/' . implode('/', $args) . '/' : '/';
    $file = get_file_storage()->get_file($context->id, 'mod_academicsurvey', $filearea, $itemid, $path, $name);
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, null, 0, $forcedownload, $options);
}

/**
 * Add the pages for questions, results, translations and templates to the navigation of the activity.
 *
 * @param settings_navigation $settings Navigation.
 * @param navigation_node $node Node of the activity.
 */
function academicsurvey_extend_settings_navigation(settings_navigation $settings, navigation_node $node): void {
    global $DB;
    $cm = $settings->get_page()->cm;
    if ($cm && has_capability('mod/academicsurvey:build', $cm->context)) {
        $url = new moodle_url('/mod/academicsurvey/build.php', ['id' => $cm->id]);
        $text = get_string('questions', 'mod_academicsurvey');
        $node->add($text, $url, navigation_node::TYPE_SETTING, null, 'mod_academicsurvey_build');
    }
    if ($cm && has_capability('mod/academicsurvey:viewreports', $cm->context)) {
        $url = new moodle_url('/mod/academicsurvey/report.php', ['id' => $cm->id]);
        $text = get_string('results', 'mod_academicsurvey');
        $node->add($text, $url, navigation_node::TYPE_SETTING, null, 'mod_academicsurvey_report');
        if ($DB->record_exists_select('academicsurvey', 'id = ? AND panel_uuid IS NOT NULL', [$cm->instance])) {
            $url = new moodle_url('/mod/academicsurvey/panel.php', ['id' => $cm->id]);
            $text = get_string('panel:title', 'mod_academicsurvey');
            $node->add($text, $url, navigation_node::TYPE_SETTING, null, 'mod_academicsurvey_panel');
        }
    }
    if ($cm && has_capability('mod/academicsurvey:build', $cm->context)) {
        foreach (['translations' => 'translate.php', 'templates' => 'surveytemplate.php'] as $name => $file) {
            $url = new moodle_url("/mod/academicsurvey/$file", ['id' => $cm->id]);
            $text = get_string($name, 'mod_academicsurvey');
            $node->add($text, $url, navigation_node::TYPE_SETTING, null, "mod_academicsurvey_$name");
        }
    }
}

/**
 * Add the templates of the site to the navigation of course categories, where managers without access to the administration of
 * the site can find them.
 *
 * @param navigation_node $node Node of the category.
 * @param context $context Context of the category.
 */
function academicsurvey_extend_navigation_category_settings(navigation_node $node, context $context): void {
    $capabilities = ['mod/academicsurvey:managetemplates', 'mod/academicsurvey:viewglobalreports'];
    if (has_any_capability($capabilities, context_system::instance())) {
        $url = new moodle_url('/mod/academicsurvey/templates.php');
        $text = get_string('templates:site', 'mod_academicsurvey');
        $node->add($text, $url, navigation_node::TYPE_SETTING, null, 'mod_academicsurvey_templates');
    }
}
