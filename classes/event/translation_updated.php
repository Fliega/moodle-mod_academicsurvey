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

namespace mod_academicsurvey\event;

/**
 * The translations of a survey into a language were changed or removed.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class translation_updated extends \core\event\base {
    #[\Override]
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'academicsurvey_translations';
    }

    #[\Override]
    public static function get_name() {
        return get_string('event:translation_updated', 'mod_academicsurvey');
    }

    #[\Override]
    public function get_description() {
        return "The user with id '$this->userid' changed the translations into '{$this->other['lang']}' of the survey with " .
            "course module id '$this->contextinstanceid'.";
    }

    #[\Override]
    public function get_url() {
        $params = ['id' => $this->contextinstanceid, 'lang' => $this->other['lang']];
        return new \moodle_url('/mod/academicsurvey/translate.php', $params);
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => 'academicsurvey_translations', 'restore' => \core\event\base::NOT_MAPPED];
    }

    #[\Override]
    public static function get_other_mapping() {
        // Languages are the same on every site.
        return false;
    }
}
