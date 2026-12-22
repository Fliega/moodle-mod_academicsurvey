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

use mod_academicsurvey\local\export\content;
use mod_academicsurvey\local\export\format;
use mod_academicsurvey\local\survey;

/**
 * Somebody has downloaded the results of a survey.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_exported extends \core\event\base {
    /**
     * Create the event.
     *
     * @param survey $survey The survey.
     * @param format $format Kind of file.
     * @param content $content Which table it has, if it is a CSV file.
     * @return self
     */
    public static function create_for(survey $survey, format $format, content $content): self {
        return self::create([
            'context' => $survey->context,
            'objectid' => $survey->id(),
            'other' => ['format' => $format->value, 'content' => $format === format::CSV ? $content->value : 'all'],
        ]);
    }

    #[\Override]
    protected function init() {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'academicsurvey';
    }

    #[\Override]
    public static function get_name() {
        return get_string('event:report_exported', 'mod_academicsurvey');
    }

    #[\Override]
    public function get_description() {
        return "The user with id '$this->userid' downloaded the results of the survey with course module id " .
            "'$this->contextinstanceid' as '{$this->other['format']}' (content: '{$this->other['content']}').";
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
