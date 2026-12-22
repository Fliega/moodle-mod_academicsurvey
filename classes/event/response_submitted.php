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

use mod_academicsurvey\local\anonymity;
use mod_academicsurvey\local\survey;

/**
 * Somebody submitted a survey.
 *
 * The log knows who submitted and when. It leads to the response only if the survey stores names.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class response_submitted extends \core\event\base {
    /**
     * Create the event.
     *
     * @param survey $survey The survey.
     * @param int $userid Who submitted.
     * @param int $responseid ID of the response.
     * @return self
     */
    public static function create_for(survey $survey, int $userid, int $responseid): self {
        $data = ['context' => $survey->context, 'objectid' => $survey->id(), 'userid' => $userid];
        if ($survey->anonymity() === anonymity::IDENTIFIED) {
            $data['other'] = ['responseid' => $responseid];
        }
        return self::create($data);
    }

    #[\Override]
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'academicsurvey';
    }

    #[\Override]
    public static function get_name() {
        return get_string('event:response_submitted', 'mod_academicsurvey');
    }

    #[\Override]
    public function get_description() {
        return "The user with id '$this->userid' submitted the survey with course module id '$this->contextinstanceid'.";
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/mod/academicsurvey/view.php', ['id' => $this->contextinstanceid]);
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => 'academicsurvey', 'restore' => 'academicsurvey'];
    }

    #[\Override]
    public static function get_other_mapping() {
        return ['responseid' => ['db' => 'academicsurvey_responses', 'restore' => 'academicsurvey_response']];
    }
}
