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
 * Restore steps of the SmartSurvey activity.
 *
 * @package    mod_smartsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_smartsurvey\local\respondent;

/**
 * Reads a survey from smartsurvey.xml.
 *
 * @package    mod_smartsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_smartsurvey_activity_structure_step extends restore_activity_structure_step {
    /** @var stdClass The survey as it was backed up. */
    private stdClass $old;

    /** @var string[] New keys of respondents by old key. */
    private array $keys = [];

    /**
     * Parts of the file.
     *
     * @return restore_path_element[]
     */
    protected function define_structure() {
        $base = '/activity/smartsurvey';
        $paths = [
            new restore_path_element('smartsurvey', $base),
            new restore_path_element('smartsurvey_version', "$base/versions/version"),
            new restore_path_element('smartsurvey_translation', "$base/versions/version/translations/translation"),
            new restore_path_element('smartsurvey_quota', "$base/quotas/quota"),
        ];
        if ($this->get_setting_value('userinfo')) {
            $paths[] = new restore_path_element('smartsurvey_response', "$base/responses/response");
            $paths[] = new restore_path_element('smartsurvey_answer', "$base/responses/response/answers/answer");
            $paths[] = new restore_path_element('smartsurvey_participant', "$base/participants/participant");
        }
        return $this->prepare_activity_structure($paths);
    }

    /**
     * The survey.
     *
     * @param array $data Data.
     */
    protected function process_smartsurvey($data) {
        global $DB;
        $this->old = (object) $data;
        $data = clone $this->old;
        $data->course = $this->get_courseid();
        $data->active_version_id = 0;
        $data->timeopen = $this->apply_date_offset($data->timeopen);
        $data->timeclose = $this->apply_date_offset($data->timeclose);
        if ($data->grade < 0) {
            $data->grade = -$this->get_mappingid('scale', -$data->grade, 0);
        }
        $this->apply_activity_instance($DB->insert_record('smartsurvey', $data));
    }

    /**
     * A version.
     *
     * @param array $data Data.
     */
    protected function process_smartsurvey_version($data) {
        global $DB;
        $data = (object) $data;
        $data->smartsurveyid = $this->get_new_parentid('smartsurvey');
        $data->created_by = $this->get_mappingid('user', $data->created_by, $this->task->get_userid());
        $this->set_mapping('smartsurvey_version', $data->id, $DB->insert_record('smartsurvey_versions', $data));
    }

    /**
     * A translation.
     *
     * @param array $data Data.
     */
    protected function process_smartsurvey_translation($data) {
        global $DB;
        $data = (object) $data;
        $data->version_id = $this->get_new_parentid('smartsurvey_version');
        $DB->insert_record('smartsurvey_translations', $data);
    }

    /**
     * A quota. Without responses it starts at zero.
     *
     * @param array $data Data.
     */
    protected function process_smartsurvey_quota($data) {
        global $DB;
        $data = (object) $data;
        $data->smartsurveyid = $this->get_new_parentid('smartsurvey');
        if (!$this->get_setting_value('userinfo')) {
            $data->current_count = 0;
        }
        $DB->insert_record('smartsurvey_quotas', $data);
    }

    /**
     * A response. It is left out if it belongs to somebody who is not restored.
     *
     * @param array $data Data.
     */
    protected function process_smartsurvey_response($data) {
        global $DB;
        $data = (object) $data;
        $oldid = $data->id;
        $data->smartsurveyid = $this->get_new_parentid('smartsurvey');
        $data->version_id = $this->get_mappingid('smartsurvey_version', $data->version_id, 0);
        if ($data->userid) {
            $data->userid = $this->get_mappingid('user', $data->userid, 0);
            if (!$data->userid) {
                $this->set_mapping('smartsurvey_response', $oldid, 0);
                return;
            }
        }
        $this->set_mapping('smartsurvey_response', $oldid, $DB->insert_record('smartsurvey_responses', $data));
    }

    /**
     * An answer.
     *
     * @param array $data Data.
     */
    protected function process_smartsurvey_answer($data) {
        global $DB;
        $data = (object) $data;
        $data->response_id = $this->get_new_parentid('smartsurvey_response');
        if (!$data->response_id) {
            return;
        }
        $data->smartsurveyid = $this->get_new_parentid('smartsurvey');
        $data->course_id = $this->get_courseid();
        $data->template_uuid = $this->old->template_uuid;
        $DB->insert_record('smartsurvey_ans_items', $data);
    }

    /**
     * A participant.
     *
     * @param array $data Data.
     */
    protected function process_smartsurvey_participant($data) {
        global $DB;
        $data = (object) $data;
        $olduserid = (int) $data->userid;
        $data->smartsurveyid = $this->get_new_parentid('smartsurvey');
        $data->userid = $this->get_mappingid('user', $olduserid, 0);
        if (!$data->userid) {
            return;
        }
        $DB->insert_record('smartsurvey_participants', $data);
        $panel = $this->old->panel_uuid;
        $oldkey = respondent::hash($olduserid, (int) $this->old->id, $panel);
        $this->keys[$oldkey] = respondent::hash((int) $data->userid, (int) $data->smartsurveyid, $panel);
    }

    /**
     * Files of the description, the active version and the keys of respondents.
     */
    protected function after_execute() {
        global $DB;
        $this->add_related_files('mod_smartsurvey', 'intro', null);
        $id = $this->get_new_parentid('smartsurvey');
        $active = $this->get_mappingid('smartsurvey_version', $this->old->active_version_id, 0);
        $DB->set_field('smartsurvey', 'active_version_id', $active, ['id' => $id]);
        $this->renew_keys((int) $id);
    }

    /**
     * Replace the keys of respondents. Keys contain the IDs of user and survey, which change when a backup is restored. Keys
     * of another site mean nothing here and are removed.
     *
     * @param int $surveyid ID of the new survey.
     */
    private function renew_keys(int $surveyid): void {
        global $DB;
        $select = 'smartsurveyid = ? AND respondent_hash IS NOT NULL';
        $old = $DB->get_records_select_menu('smartsurvey_responses', $select, [$surveyid], '', 'id, respondent_hash');
        foreach ($old as $id => $key) {
            $DB->set_field('smartsurvey_responses', 'respondent_hash', $this->keys[$key] ?? null, ['id' => $id]);
        }
    }
}
