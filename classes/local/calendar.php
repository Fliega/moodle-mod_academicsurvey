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

namespace mod_academicsurvey\local;

use core_calendar\action_factory;

/**
 * Entries in the calendar for the dates on which a survey opens and closes.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class calendar {
    /** @var string[] Fields of the survey by type of the entry. */
    private const FIELDS = ['open' => 'timeopen', 'close' => 'timeclose'];

    /**
     * Create, change or delete the entries of a survey.
     *
     * @param \stdClass $survey Record of the survey.
     * @param int $cmid ID of the course module.
     */
    public static function update(\stdClass $survey, int $cmid): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/calendar/lib.php');
        foreach (self::FIELDS as $type => $field) {
            $identity = ['modulename' => 'academicsurvey', 'instance' => $survey->id, 'eventtype' => $type];
            $id = $DB->get_field('event', 'id', $identity, IGNORE_MULTIPLE);
            if (!$survey->$field) {
                if ($id) {
                    \calendar_event::load($id)->delete();
                }
                continue;
            }
            $isaction = $type === 'close' || !$survey->timeclose;
            $data = (object) ($identity + [
                'name' => get_string("calendar:$type", 'mod_academicsurvey', $survey->name),
                'description' => format_module_intro('academicsurvey', $survey, $cmid, false),
                'format' => FORMAT_HTML,
                'type' => $isaction ? CALENDAR_EVENT_TYPE_ACTION : CALENDAR_EVENT_TYPE_STANDARD,
                'courseid' => $survey->course,
                'groupid' => 0,
                'userid' => 0,
                'timestart' => $survey->$field,
                'timesort' => $survey->$field,
                'timeduration' => 0,
                'visible' => instance_is_visible('academicsurvey', $survey),
            ]);
            if ($id) {
                $data->id = $id;
                \calendar_event::load($id)->update($data, false);
            } else {
                \calendar_event::create($data, false);
            }
        }
    }

    /**
     * What a person can do about an entry, for their timeline.
     *
     * @param \calendar_event $event Entry.
     * @param action_factory $factory Creates the action.
     * @param int $userid User.
     * @return \core_calendar\local\event\entities\action_interface|null Null if there is nothing to do.
     */
    public static function action(\calendar_event $event, action_factory $factory, int $userid) {
        $cm = get_fast_modinfo($event->courseid, $userid)->instances['academicsurvey'][$event->instance] ?? null;
        if (!$cm?->uservisible) {
            return null;
        }
        $survey = survey::from_cmid((int) $cm->id);
        $state = $survey->state_for($userid);
        $isstaff = has_capability('mod/academicsurvey:viewreports', $survey->context, $userid);
        $isopen = $state === survey_state::READY;
        // With several responses allowed, one is enough.
        $isdone = responses::submissions($survey->id(), $userid) > 0;
        if ($isstaff || $isdone || !$survey->is_respondent($userid) || (!$isopen && $state !== survey_state::NOT_OPEN)) {
            return null;
        }
        return $factory->create_instance(get_string('calendar:answer', 'mod_academicsurvey'), $cm->url, 1, $isopen);
    }

    /**
     * Dates to which an entry can be moved.
     *
     * @param \calendar_event $event Entry.
     * @param \stdClass $survey Record of the survey.
     * @return array[] First and last date, each null or with a text that explains it.
     */
    public static function range(\calendar_event $event, \stdClass $survey): array {
        $text = get_string('error:closebeforeopen', 'mod_academicsurvey');
        return [
            $event->eventtype === 'close' && $survey->timeopen ? [(int) $survey->timeopen + 1, $text] : null,
            $event->eventtype === 'open' && $survey->timeclose ? [(int) $survey->timeclose - 1, $text] : null,
        ];
    }

    /**
     * Change the date of the survey after somebody has moved the entry in the calendar.
     *
     * @param \calendar_event $event Entry.
     * @param \stdClass $survey Record of the survey.
     */
    public static function move(\calendar_event $event, \stdClass $survey): void {
        global $DB;
        $field = self::FIELDS[$event->eventtype] ?? null;
        $cm = get_fast_modinfo($event->courseid)->instances['academicsurvey'][$survey->id] ?? null;
        if (!$field || !$cm || !has_capability('moodle/course:manageactivities', $cm->context)) {
            return;
        }
        if ($survey->$field == $event->timestart) {
            return;
        }
        $changes = [$field => (int) $event->timestart, 'timemodified' => \core\di::get(\core\clock::class)->time()];
        if ($field === 'timeclose') {
            $changes['timereminded'] = 0;
        }
        $DB->update_record('academicsurvey', ['id' => $survey->id] + $changes);
        // The page of the course shows the dates.
        \course_modinfo::purge_course_module_cache((int) $cm->course, (int) $cm->id);
        rebuild_course_cache((int) $cm->course, false, true);
        \core\event\course_module_updated::create_from_cm($cm, $cm->context)->trigger();
    }
}
