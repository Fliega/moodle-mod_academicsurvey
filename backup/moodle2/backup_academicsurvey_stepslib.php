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
 * Backup steps of the Academic Survey activity.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_academicsurvey\local\images;
use mod_academicsurvey\local\responses;
use mod_academicsurvey\local\uploads;

/**
 * Writes a survey to academicsurvey.xml.
 *
 * Participants are sorted by user and have no ID in the file. In the order of the table, they could be matched with the
 * responses of an anonymous survey.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_academicsurvey_activity_structure_step extends backup_activity_structure_step {
    /**
     * Structure of the file.
     *
     * @return backup_nested_element
     */
    protected function define_structure() {
        $survey = new backup_nested_element('academicsurvey', ['id'], [
            'name', 'intro', 'introformat', 'template_uuid', 'panel_uuid', 'active_version_id', 'anonymity_mode', 'allow_multiple',
            'edit_window_sec', 'kanonymity_min', 'timeopen', 'timeclose', 'remindbefore', 'grade', 'completionsubmit',
            'timecreated', 'timemodified',
        ]);
        $versions = new backup_nested_element('versions');
        $version = new backup_nested_element('version', ['id'], [
            'version_num', 'status', 'schema_json', 'created_by', 'timecreated',
        ]);
        $translations = new backup_nested_element('translations');
        $translation = new backup_nested_element('translation', ['id'], ['lang', 'translations_json', 'timemodified']);
        $quotas = new backup_nested_element('quotas');
        $quota = new backup_nested_element('quota', ['id'], [
            'quota_key', 'label', 'rule_json', 'target_count', 'action_on_full', 'page_id',
        ]);
        $responses = new backup_nested_element('responses');
        $response = new backup_nested_element('response', ['id'], [
            'version_id', 'userid', 'respondent_hash', 'status', 'current_page_id', 'answers_json', 'duration_sec',
            'quality_flags', 'timecreated', 'timemodified', 'timesubmitted',
        ]);
        $answers = new backup_nested_element('answers');
        $answer = new backup_nested_element('answer', ['id'], [
            'question_key', 'row_index', 'option_key', 'numeric_val', 'text_val', 'tags_json', 'submitted_at',
        ]);
        $participants = new backup_nested_element('participants');
        $participant = new backup_nested_element('participant', null, ['userid', 'submissions']);

        $survey->add_child($versions);
        $versions->add_child($version);
        $version->add_child($translations);
        $translations->add_child($translation);
        $survey->add_child($quotas);
        $quotas->add_child($quota);
        $survey->add_child($responses);
        $responses->add_child($response);
        $response->add_child($answers);
        $answers->add_child($answer);
        $survey->add_child($participants);
        $participants->add_child($participant);

        $survey->set_source_table('academicsurvey', ['id' => backup::VAR_ACTIVITYID]);
        $translation->set_source_table('academicsurvey_translations', ['version_id' => backup::VAR_PARENTID], 'id');
        $quota->set_source_table('academicsurvey_quotas', ['academicsurveyid' => backup::VAR_PARENTID], 'id');
        if ($this->get_setting_value('userinfo')) {
            $version->set_source_table('academicsurvey_versions', ['academicsurveyid' => backup::VAR_PARENTID], 'id');
            $version->annotate_ids('user', 'created_by');
            // Without a user ID, nobody could continue a response that was only started.
            $response->set_source_sql(
                'SELECT * FROM {academicsurvey_responses} WHERE academicsurveyid = ? AND (status = ? OR userid > 0) ORDER BY id',
                [backup::VAR_PARENTID, backup_helper::is_sqlparam(responses::COMPLETED)]
            );
            $response->annotate_ids('user', 'userid');
            $response->annotate_files('mod_academicsurvey', uploads::STORED, 'id');
            $answer->set_source_table('academicsurvey_ans_items', ['response_id' => backup::VAR_PARENTID], 'id');
            $participant->set_source_table('academicsurvey_participants', ['academicsurveyid' => backup::VAR_PARENTID], 'userid');
            $participant->annotate_ids('user', 'userid');
        } else {
            // Older versions are only needed for their responses.
            $version->set_source_sql(
                'SELECT * FROM {academicsurvey_versions} WHERE academicsurveyid = ? AND status <> ? ORDER BY id',
                [backup::VAR_PARENTID, backup_helper::is_sqlparam('archived')]
            );
        }

        $survey->annotate_ids('scale', 'grade');
        $survey->annotate_files('mod_academicsurvey', 'intro', null);
        $survey->annotate_files('mod_academicsurvey', images::AREA, null);

        return $this->prepare_activity_structure($survey);
    }
}
