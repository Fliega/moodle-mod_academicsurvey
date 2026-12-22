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

use mod_academicsurvey\local\anonymity;
use mod_academicsurvey\local\template_bank;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form for making surveys from a template in many courses.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class deploy_form extends \moodleform {
    /** @var string Capability that is needed in a course. */
    private const CAPABILITY = 'moodle/course:manageactivities';

    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        $template = $this->_customdata['template'];
        $mform->addElement('hidden', 'id', $template->id);
        $mform->setType('id', PARAM_INT);

        $mform->addElement('header', 'where', get_string('deploy:where', 'mod_academicsurvey'));
        $options = ['multiple' => true, 'requiredcapabilities' => [self::CAPABILITY, 'mod/academicsurvey:addinstance']];
        $mform->addElement('course', 'courseids', get_string('courses'), $options);
        $categories = [0 => get_string('none')] + \core_course_category::make_categories_list(self::CAPABILITY);
        $mform->addElement('select', 'categoryid', get_string('deploy:category', 'mod_academicsurvey'), $categories);
        $mform->addHelpButton('categoryid', 'deploy:category', 'mod_academicsurvey');
        $mform->addElement('advcheckbox', 'again', get_string('deploy:again', 'mod_academicsurvey'));
        $mform->addHelpButton('again', 'deploy:again', 'mod_academicsurvey');

        $mform->addElement('header', 'what', get_string('deploy:what', 'mod_academicsurvey'));
        $mform->setExpanded('what');
        $mform->addElement('text', 'name', get_string('surveyname', 'mod_academicsurvey'), ['size' => 64]);
        $mform->setType('name', PARAM_TEXT);
        $mform->setDefault('name', $template->title);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $mform->addElement('select', 'mode', get_string('anonymity_mode', 'mod_academicsurvey'), anonymity::menu());
        $mform->addHelpButton('mode', 'anonymity_mode', 'mod_academicsurvey');
        $mform->addElement('text', 'smallest', get_string('kanonymity_min', 'mod_academicsurvey'), ['size' => 4]);
        $mform->setType('smallest', PARAM_INT);
        $mform->setDefault('smallest', 5);
        $mform->addHelpButton('smallest', 'kanonymity_min', 'mod_academicsurvey');
        $mform->addElement('advcheckbox', 'linked', get_string('deploy:linked', 'mod_academicsurvey'));
        $mform->addHelpButton('linked', 'deploy:linked', 'mod_academicsurvey');
        $mform->hideIf('linked', 'mode', 'eq', anonymity::STRICT->value);

        foreach (['timeopen', 'timeclose'] as $field) {
            $label = get_string($field, 'mod_academicsurvey');
            $mform->addElement('date_time_selector', $field, $label, ['optional' => true]);
        }
        $mform->addElement('advcheckbox', 'publish', get_string('deploy:publish', 'mod_academicsurvey'));
        $mform->setDefault('publish', 1);
        $mform->addHelpButton('publish', 'deploy:publish', 'mod_academicsurvey');
        $mform->addElement('advcheckbox', 'visible', get_string('deploy:visible', 'mod_academicsurvey'));
        $mform->setDefault('visible', 1);
        $this->add_action_buttons(true, get_string('deploy:submit', 'mod_academicsurvey'));
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (empty($data['courseids']) && empty($data['categoryid'])) {
            $errors['courseids'] = get_string('deploy:nocourse', 'mod_academicsurvey');
        }
        if (trim($data['name']) === '') {
            $errors['name'] = get_string('required');
        }
        if ($data['timeclose'] && $data['timeclose'] <= $data['timeopen']) {
            $errors['timeclose'] = get_string('error:closebeforeopen', 'mod_academicsurvey');
        }
        $mode = anonymity::from($data['mode']);
        if ($data['smallest'] < $mode->smallest_group() || $data['smallest'] > 1000) {
            $range = ['min' => $mode->smallest_group(), 'max' => 1000];
            $errors['smallest'] = get_string('error:groupsize', 'mod_academicsurvey', $range);
        }
        if (template_bank::problems($this->_customdata['template'], $mode)) {
            $errors['mode'] = get_string('error:templatemode', 'mod_academicsurvey');
        }
        return $errors;
    }

    /**
     * Courses that were chosen, one by one or with a category.
     *
     * @param \stdClass $data Data of the form.
     * @return int[]
     */
    public static function courses(\stdClass $data): array {
        $ids = $data->courseids ?? [];
        if (!empty($data->categoryid)) {
            $category = \core_course_category::get((int) $data->categoryid);
            $ids = [...$ids, ...$category->get_courses(['recursive' => true, 'idonly' => true])];
        }
        return array_values(array_unique(array_map('intval', $ids)));
    }
}
