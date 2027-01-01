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

namespace mod_academicsurvey\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form for title, category and lock of a template.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class template_form extends \moodleform {
    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        $mform->addElement('text', 'title', get_string('template:title', 'mod_academicsurvey'), ['size' => 64]);
        // Cleaned in the template bank. PARAM_TEXT would cut "p<0.05" after the p.
        $mform->setType('title', PARAM_RAW);
        $mform->addRule('title', null, 'required', null, 'client');
        $mform->addRule('title', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $mform->addElement('text', 'category', get_string('template:category', 'mod_academicsurvey'), ['size' => 40]);
        $mform->setType('category', PARAM_RAW);
        $mform->addRule('category', get_string('maximumchars', '', 100), 'maxlength', 100, 'client');
        $mform->addHelpButton('category', 'template:category', 'mod_academicsurvey');

        $mform->addElement('advcheckbox', 'is_locked', get_string('template:locked', 'mod_academicsurvey'));
        $mform->addHelpButton('is_locked', 'template:locked', 'mod_academicsurvey');
        if ($this->_customdata['frozen'] ?? false) {
            $mform->hardFreeze('is_locked');
            $mform->addElement('static', 'lockednote', '', get_string('error:templatelock', 'mod_academicsurvey'));
        }
        $this->add_action_buttons($this->_customdata['cancel'] ?? true, $this->_customdata['submit'] ?? null);
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (trim($data['title']) === '') {
            $errors['title'] = get_string('required');
        }
        return $errors;
    }
}
