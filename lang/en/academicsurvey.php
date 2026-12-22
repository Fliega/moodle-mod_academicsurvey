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
 * English texts of the Academic Survey activity.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['academicsurvey:addinstance'] = 'Add an Academic Survey';
$string['academicsurvey:build'] = 'Edit and publish the questions of a survey';
$string['academicsurvey:managetemplates'] = 'Manage survey templates of the site';
$string['academicsurvey:submit'] = 'Answer a survey';
$string['academicsurvey:viewglobalreports'] = 'View survey reports across courses';
$string['academicsurvey:viewreports'] = 'View the reports of a survey';
$string['allow_multiple'] = 'Allow several responses';
$string['allow_multiple_help'] = 'People can answer the survey more than once. Each time counts as a new response.';
$string['anonymity_mode'] = 'Names';
$string['anonymity_mode:identified'] = 'Store names';
$string['anonymity_mode:pseudonymous'] = 'Store a pseudonym';
$string['anonymity_mode:strict_anonymous'] = 'Anonymous';
$string['anonymity_mode_help'] = '* **Store names:** reports show who gave which answer.
* **Store a pseudonym:** each person gets a key instead of a name. Reports show no names, and responses to linked surveys can be compared. The site can still find the responses of a person, so they are personal data.
* **Anonymous:** responses contain neither a name nor a key.

In all modes, the site stores who has submitted, for completion, grades and reminders. People with access to the database or the server logs may be able to draw conclusions from the order and time of submissions, even in anonymous surveys.

This setting cannot be changed once somebody has started to answer.';
$string['anonymitynotice:identified'] = 'Your name is stored with your answers.';
$string['anonymitynotice:pseudonymous'] = 'Your answers are stored under a pseudonym. Reports do not show your name, but the site can still find your answers.';
$string['anonymitynotice:strict_anonymous'] = 'Your answers are stored without your name. The site only notes that you have taken part.';
$string['answeragain'] = 'Answer again';
$string['completiondetail:submit'] = 'Submit the survey';
$string['completionsubmit'] = 'Submit the survey';
$string['edit_window_sec'] = 'Time to edit answers';
$string['edit_window_sec_help'] = 'How long people can change their answers after they have submitted. This is not possible in anonymous surveys, because nobody can tell which response is whose.';
$string['editanswers'] = 'Change your answers';
$string['edituntil'] = 'You can change your last answers until {$a}.';
$string['error:busy'] = 'Your answers are still being saved. Try again in a moment.';
$string['error:closebeforeopen'] = 'The survey has to close after it opens.';
$string['error:groupsize'] = 'Enter a number from {$a->min} to {$a->max}.';
$string['error:noedit'] = 'You can no longer change your answers.';
$string['error:strictpanel'] = 'Anonymous surveys cannot be linked. Choose a pseudonym instead, or do not link the survey.';
$string['event:response_submitted'] = 'Survey submitted';
$string['event:response_updated'] = 'Survey response changed';
$string['event:version_published'] = 'Survey version published';
$string['kanonymity_min'] = 'Smallest group in reports';
$string['kanonymity_min_help'] = 'Results of a group are hidden if fewer people than this have answered. In surveys without names the number has to be at least 3.';
$string['modulename'] = 'Academic Survey';
$string['modulename_help'] = 'Ask students and staff for feedback, run course evaluations or collect data for research. A survey can store names, use pseudonyms or be anonymous.

Submitting a survey can count towards activity completion and give a grade.';
$string['modulename_summary'] = 'Run surveys, questionnaires and course evaluations, with names or anonymously.';
$string['modulenameplural'] = 'Academic Surveys';
$string['nosurveys'] = 'There are no surveys in this course.';
$string['panel'] = 'Compare with other surveys';
$string['panel:new'] = 'Yes, start a new group of surveys';
$string['panel:none'] = 'No';
$string['panel:with'] = 'Yes, with: {$a}';
$string['panel_help'] = 'Links surveys that the same people answer at different times, for example at the start and the end of a course. Start a new group in the first survey and choose it in the others.

This cannot be changed once somebody has started to answer.';
$string['player:back'] = 'Previous page';
$string['player:characters'] = '{$a} characters';
$string['player:charactersof'] = '{$a->count} of {$a->max} characters';
$string['player:choose'] = 'Choose...';
$string['player:clear'] = 'Clear answer';
$string['player:draft_browser'] = 'Your answers stay in this browser tab until you submit them.';
$string['player:draft_error'] = 'Your answers could not be saved. The page keeps trying.';
$string['player:draft_saved'] = 'Saved';
$string['player:draft_saving'] = 'Saving...';
$string['player:empty'] = 'There are no questions for you in this survey.';
$string['player:error_date'] = 'Enter a date.';
$string['player:error_email'] = 'Enter an email address, for example name@example.com.';
$string['player:error_fewwords'] = 'Write at least {$a} words.';
$string['player:error_invalid'] = 'This answer is not possible. Choose or enter another one.';
$string['player:error_manywords'] = 'Write at most {$a} words.';
$string['player:error_mask'] = 'Use this form: {$a}';
$string['player:error_number'] = 'Enter a number, with a point for decimals.';
$string['player:error_pattern'] = 'This does not have the expected form.';
$string['player:error_required'] = 'Answer this question.';
$string['player:error_rows'] = 'Answer every row.';
$string['player:error_toofew'] = 'Choose at least {$a}.';
$string['player:error_toolarge'] = 'The highest possible value is {$a}.';
$string['player:error_toolong'] = 'Write at most {$a} characters.';
$string['player:error_toomany'] = 'Choose at most {$a}.';
$string['player:error_tooshort'] = 'Write at least {$a} characters.';
$string['player:error_toosmall'] = 'The lowest possible value is {$a}.';
$string['player:loaderror'] = 'The survey could not be loaded.';
$string['player:loading'] = 'Loading the survey...';
$string['player:mask'] = 'Form: {$a}';
$string['player:next'] = 'Next page';
$string['player:notanswered'] = 'Not answered yet';
$string['player:optiontext'] = 'Your text for "{$a}"';
$string['player:outdated'] = 'The survey has changed since you opened it. Load the page again to see all questions.';
$string['player:page'] = 'Page {$a->number} of {$a->total}';
$string['player:problems'] = 'Some answers on this page are missing or need a correction.';
$string['player:progress'] = 'Progress';
$string['player:required'] = 'Required';
$string['player:retry'] = 'Try again';
$string['player:selectmax'] = 'Choose up to {$a}';
$string['player:selectmin'] = 'Choose at least {$a}';
$string['player:selectrange'] = 'Choose {$a->min} to {$a->max}';
$string['player:submit'] = 'Submit';
$string['player:submiterror'] = 'Your answers were not submitted.';
$string['player:submitting'] = 'Submitting...';
$string['player:unsupported'] = 'This version of the plugin cannot show this kind of question yet.';
$string['player:update'] = 'Save changes';
$string['player:words'] = '{$a} words';
$string['player:wordsof'] = '{$a->count} of {$a->max} words';
$string['pluginadministration'] = 'Academic Survey administration';
$string['pluginname'] = 'Academic Survey';
$string['privacy:metadata:academicsurvey_ans_items'] = 'Single answers of a response, for reports.';
$string['privacy:metadata:academicsurvey_ans_items:numeric_val'] = 'The answer as a number.';
$string['privacy:metadata:academicsurvey_ans_items:option_key'] = 'The chosen option.';
$string['privacy:metadata:academicsurvey_ans_items:question_key'] = 'The question.';
$string['privacy:metadata:academicsurvey_ans_items:submitted_at'] = 'When the answer was submitted. Anonymous surveys store only the day.';
$string['privacy:metadata:academicsurvey_ans_items:tags_json'] = 'Tags that staff gave to the answer.';
$string['privacy:metadata:academicsurvey_ans_items:text_val'] = 'The answer as text.';
$string['privacy:metadata:academicsurvey_participants'] = 'Who has submitted a survey, without a link to the response.';
$string['privacy:metadata:academicsurvey_participants:submissions'] = 'How often the person has submitted.';
$string['privacy:metadata:academicsurvey_participants:userid'] = 'The person.';
$string['privacy:metadata:academicsurvey_responses'] = 'Responses to surveys.';
$string['privacy:metadata:academicsurvey_responses:answers_json'] = 'All answers, and what the survey takes from the course, the profile of the person or the link.';
$string['privacy:metadata:academicsurvey_responses:duration_sec'] = 'How long it took to answer. Anonymous surveys do not store it.';
$string['privacy:metadata:academicsurvey_responses:quality_flags'] = 'Signs that the survey was answered in a hurry or without reading.';
$string['privacy:metadata:academicsurvey_responses:respondent_hash'] = 'Pseudonym of the person, only in surveys with pseudonyms.';
$string['privacy:metadata:academicsurvey_responses:timecreated'] = 'When the response was started. Anonymous surveys store only the day.';
$string['privacy:metadata:academicsurvey_responses:timemodified'] = 'When the response was last changed. Anonymous surveys store only the day.';
$string['privacy:metadata:academicsurvey_responses:timesubmitted'] = 'When the response was submitted. Anonymous surveys store only the day.';
$string['privacy:metadata:academicsurvey_responses:userid'] = 'The person, only in surveys that store names.';
$string['privacy:metadata:academicsurvey_templates'] = 'Survey templates of the site.';
$string['privacy:metadata:academicsurvey_templates:owner_userid'] = 'Who made the template.';
$string['privacy:metadata:academicsurvey_templates:timecreated'] = 'When the template was made.';
$string['privacy:metadata:academicsurvey_templates:timemodified'] = 'When the template was last changed.';
$string['privacy:metadata:academicsurvey_templates:title'] = 'Title of the template.';
$string['privacy:metadata:academicsurvey_versions'] = 'Versions of the questions of a survey.';
$string['privacy:metadata:academicsurvey_versions:created_by'] = 'Who made the version.';
$string['privacy:metadata:academicsurvey_versions:timecreated'] = 'When the version was made.';
$string['privacy:metadata:core_grades'] = 'People who submit a survey with a grade get the full grade in the gradebook.';
$string['privacyheader'] = 'Privacy';
$string['privacylocked'] = 'People have started to answer, so names and links to other surveys can no longer be changed.';
$string['resetresponses'] = 'Delete all survey responses';
$string['responseheader'] = 'Responses';
$string['state:closed'] = 'This survey closed on {$a}.';
$string['state:notallowed'] = 'You cannot answer this survey.';
$string['state:notopen'] = 'This survey opens on {$a}.';
$string['state:submitted'] = 'You have answered this survey. Thank you!';
$string['state:unpublished'] = 'This survey is not ready yet.';
$string['state:unpublished_build'] = 'This survey has no published questions yet. Students see a message that it is not ready.';
$string['surveyname'] = 'Survey name';
$string['templates'] = 'Templates';
$string['timeclose'] = 'Close the survey';
$string['timeopen'] = 'Open the survey';
