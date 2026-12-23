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
 * Settings form of the Academic Survey activity.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_academicsurvey\local\anonymity;
use mod_academicsurvey\local\responses;
use mod_academicsurvey\local\settings;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

/**
 * Settings form of a survey.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_academicsurvey_mod_form extends moodleform_mod {
    /** Largest value for the smallest group in reports. */
    private const LARGEST_GROUP = 1000;

    /**
     * Form fields.
     */
    public function definition() {
        $mform = $this->_form;

        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('surveyname', 'mod_academicsurvey'), ['size' => 64]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $this->standard_intro_elements();

        $this->add_privacy_elements();
        $this->add_response_elements();

        $this->standard_grading_coursemodule_elements();
        $mform->setDefault('grade', 0);

        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    /**
     * What is stored about respondents.
     */
    private function add_privacy_elements(): void {
        global $COURSE;
        $mform = $this->_form;
        $strict = anonymity::STRICT->value;
        $mform->addElement('header', 'privacyheader', get_string('privacyheader', 'mod_academicsurvey'));
        $mform->setExpanded('privacyheader');

        $modes = anonymity::menu();
        $mform->addElement('select', 'anonymity_mode', get_string('anonymity_mode', 'mod_academicsurvey'), $modes);
        $mform->setDefault('anonymity_mode', anonymity::IDENTIFIED->value);
        $mform->addHelpButton('anonymity_mode', 'anonymity_mode', 'mod_academicsurvey');

        $mform->addElement('text', 'kanonymity_min', get_string('kanonymity_min', 'mod_academicsurvey'), ['size' => 4]);
        $mform->setType('kanonymity_min', PARAM_INT);
        $mform->setDefault('kanonymity_min', 5);
        $mform->addHelpButton('kanonymity_min', 'kanonymity_min', 'mod_academicsurvey');

        $panels = [
            '' => get_string('panel:none', 'mod_academicsurvey'),
            settings::NEW_PANEL => get_string('panel:new', 'mod_academicsurvey'),
        ];
        foreach (settings::panels((int) $COURSE->id) as $uuid => $names) {
            $panels[$uuid] = get_string('panel:with', 'mod_academicsurvey', $names);
        }
        $mform->addElement('select', 'panel_uuid', get_string('panel', 'mod_academicsurvey'), $panels);
        $mform->addHelpButton('panel_uuid', 'panel', 'mod_academicsurvey');
        $mform->setAdvanced('panel_uuid');

        if ($this->_instance && responses::exist((int) $this->_instance)) {
            $mform->hardFreeze(['anonymity_mode', 'panel_uuid']);
            $note = get_string('privacylocked', 'mod_academicsurvey');
            $mform->addElement('static', 'privacylocked', '', $note);
        } else {
            $mform->hideIf('panel_uuid', 'anonymity_mode', 'eq', $strict);
        }
    }

    /**
     * When and how often people can answer.
     */
    private function add_response_elements(): void {
        $mform = $this->_form;
        $mform->addElement('header', 'responseheader', get_string('responseheader', 'mod_academicsurvey'));

        foreach (['timeopen', 'timeclose'] as $field) {
            $label = get_string($field, 'mod_academicsurvey');
            $mform->addElement('date_time_selector', $field, $label, ['optional' => true]);
        }

        $label = get_string('remindbefore', 'mod_academicsurvey');
        $mform->addElement('duration', 'remindbefore', $label, ['optional' => true, 'defaultunit' => DAYSECS]);
        $mform->setDefault('remindbefore', 0);
        $mform->addHelpButton('remindbefore', 'remindbefore', 'mod_academicsurvey');
        $mform->hideIf('remindbefore', 'timeclose[enabled]', 'notchecked');

        $mform->addElement('advcheckbox', 'allow_multiple', get_string('allow_multiple', 'mod_academicsurvey'));
        $mform->addHelpButton('allow_multiple', 'allow_multiple', 'mod_academicsurvey');

        $label = get_string('edit_window_sec', 'mod_academicsurvey');
        $mform->addElement('duration', 'edit_window_sec', $label, ['optional' => true, 'defaultunit' => HOURSECS]);
        $mform->setDefault('edit_window_sec', 0);
        $mform->addHelpButton('edit_window_sec', 'edit_window_sec', 'mod_academicsurvey');
        $mform->hideIf('edit_window_sec', 'anonymity_mode', 'eq', anonymity::STRICT->value);
    }

    #[\Override]
    public function add_completion_rules() {
        $name = 'completionsubmit' . $this->get_suffix();
        $this->_form->addElement('checkbox', $name, '', get_string('completionsubmit', 'mod_academicsurvey'));
        return [$name];
    }

    #[\Override]
    public function completion_rule_enabled($data) {
        return !empty($data['completionsubmit' . $this->get_suffix()]);
    }

    #[\Override]
    public function data_postprocessing($data) {
        parent::data_postprocessing($data);
        // Without the unlock button the rule is not part of the form data and must stay as it is.
        if (!empty($data->completionunlocked)) {
            $suffix = $this->get_suffix();
            $automatic = ($data->{'completion' . $suffix} ?? 0) == COMPLETION_TRACKING_AUTOMATIC;
            if (!$automatic || empty($data->{'completionsubmit' . $suffix})) {
                $data->{'completionsubmit' . $suffix} = 0;
            }
        }
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if ($data['timeopen'] && $data['timeclose'] && $data['timeclose'] <= $data['timeopen']) {
            $errors['timeclose'] = get_string('error:closebeforeopen', 'mod_academicsurvey');
        }
        $mode = anonymity::tryFrom($data['anonymity_mode'] ?? '') ?? $this->saved_mode();
        if ($mode === anonymity::STRICT && !empty($data['panel_uuid'])) {
            $errors['panel_uuid'] = get_string('error:strictpanel', 'mod_academicsurvey');
        }
        $smallest = $mode->smallest_group();
        if ($mode !== anonymity::IDENTIFIED && $this->_instance && responses::exist((int) $this->_instance)) {
            // People have answered under this condition, so it can only become stricter.
            $smallest = max($smallest, (int) $this->current->kanonymity_min);
        }
        if ($data['kanonymity_min'] < $smallest || $data['kanonymity_min'] > self::LARGEST_GROUP) {
            $range = ['min' => $smallest, 'max' => self::LARGEST_GROUP];
            $errors['kanonymity_min'] = get_string('error:groupsize', 'mod_academicsurvey', $range);
        }
        return $errors;
    }

    /**
     * Mode of the survey before the form was sent. The form leaves it out when it cannot be changed.
     *
     * @return anonymity
     */
    private function saved_mode(): anonymity {
        return anonymity::from($this->current->anonymity_mode ?? anonymity::IDENTIFIED->value);
    }
}
