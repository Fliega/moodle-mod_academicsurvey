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

use mod_academicsurvey\local\survey;

/**
 * Somebody has tagged a text in the reports. The event does not say which text, because that could lead to a respondent.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class comment_tagged extends \core\event\base {
    /**
     * Create the event.
     *
     * @param survey $survey The survey.
     * @param string $itemid The question, or the part of it.
     * @return self
     */
    public static function create_for(survey $survey, string $itemid): self {
        return self::create([
            'context' => $survey->context,
            'objectid' => $survey->id(),
            'other' => ['item' => $itemid],
        ]);
    }

    #[\Override]
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'academicsurvey';
    }

    #[\Override]
    public static function get_name() {
        return get_string('event:comment_tagged', 'mod_academicsurvey');
    }

    #[\Override]
    public function get_description() {
        return "The user with id '$this->userid' changed the tags of a text for '{$this->other['item']}' in the survey " .
            "with course module id '$this->contextinstanceid'.";
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/mod/academicsurvey/report.php', ['id' => $this->contextinstanceid]);
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => 'academicsurvey', 'restore' => 'academicsurvey'];
    }

    #[\Override]
    public static function get_other_mapping() {
        return false;
    }
}
