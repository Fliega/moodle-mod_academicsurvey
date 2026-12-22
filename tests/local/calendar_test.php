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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use core_calendar\action_factory;
use mod_academicsurvey\survey_testcase;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../survey_testcase.php');

#[CoversClass(calendar::class)]
#[CoversFunction('academicsurvey_refresh_events')]
#[CoversFunction('mod_academicsurvey_core_calendar_provide_event_action')]
#[CoversFunction('mod_academicsurvey_core_calendar_get_valid_event_timestart_range')]
#[CoversFunction('mod_academicsurvey_core_calendar_event_timestart_updated')]
/**
 * Tests for entries in the calendar.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\calendar
 * @covers     ::academicsurvey_refresh_events
 * @covers     ::mod_academicsurvey_core_calendar_provide_event_action
 * @covers     ::mod_academicsurvey_core_calendar_get_valid_event_timestart_range
 * @covers     ::mod_academicsurvey_core_calendar_event_timestart_updated
 */
final class calendar_test extends survey_testcase {
    /**
     * Entries of a survey.
     *
     * @param survey $survey The survey.
     * @return \calendar_event[] By type.
     */
    private function events(survey $survey): array {
        global $CFG, $DB;
        require_once("$CFG->dirroot/calendar/lib.php");
        $conditions = ['modulename' => 'academicsurvey', 'instance' => $survey->id()];
        $events = [];
        foreach ($DB->get_records('event', $conditions, 'timestart, id') as $record) {
            $events[$record->eventtype] = new \calendar_event($record);
        }
        return $events;
    }

    /**
     * What a student can do about an entry.
     *
     * @param \calendar_event $event Entry.
     * @param int $userid User.
     * @return bool|null Whether it is possible now, null for nothing.
     */
    private function action(\calendar_event $event, int $userid): ?bool {
        return mod_academicsurvey_core_calendar_provide_event_action($event, new action_factory(), $userid)?->is_actionable();
    }

    /**
     * Entries follow the settings.
     */
    public function test_update(): void {
        global $DB;
        $survey = $this->create_survey(['timeopen' => 1000, 'timeclose' => 2000]);
        $events = $this->events($survey);
        $this->assertSame(['open', 'close'], array_keys($events));
        $this->assertEquals([1000, 2000], [$events['open']->timestart, $events['close']->timestart]);
        $this->assertEquals([CALENDAR_EVENT_TYPE_STANDARD, CALENDAR_EVENT_TYPE_ACTION], [
            $events['open']->type, $events['close']->type,
        ]);

        $DB->update_record('academicsurvey', ['id' => $survey->id(), 'timeopen' => 1500, 'timeclose' => 0]);
        $this->assertTrue(academicsurvey_refresh_events((int) $this->course->id));
        $events = $this->events($survey);
        $this->assertSame(['open'], array_keys($events));
        $this->assertEquals([1500, CALENDAR_EVENT_TYPE_ACTION], [$events['open']->timestart, $events['open']->type]);

        $DB->set_field('academicsurvey', 'timeopen', 1600, ['id' => $survey->id()]);
        $this->assertTrue(academicsurvey_refresh_events(0, $survey->id()));
        $this->assertEquals(1600, $this->events($survey)['open']->timestart);
        $this->delete_activity($survey);
        $this->assertSame([], $this->events($survey));
    }

    /**
     * The timeline shows a survey to people who still have to answer.
     */
    public function test_action(): void {
        $now = time();
        $clock = $this->mock_clock_with_frozen($now);
        $settings = ['timeopen' => $now + 100, 'timeclose' => $now + 200, 'allow_multiple' => 1];
        $survey = $this->create_survey($settings);
        $close = $this->events($survey)['close'];
        $this->respond($survey, 0);
        [$done, $student] = array_map(static fn(\stdClass $user): int => (int) $user->id, $this->students);
        $this->assertFalse($this->action($close, $student));
        $clock->bump(100);
        $this->assertTrue($this->action($close, $student));
        $this->assertNull($this->action($close, $done));
        $this->assertNull($this->action($close, (int) $this->teacher->id));
        $clock->bump(100);
        $this->assertNull($this->action($close, $student));

        $hidden = $this->create_survey(['timeclose' => $now + 900, 'visible' => 0]);
        $this->assertNull($this->action($this->events($hidden)['close'], $student));
    }

    /**
     * Moving an entry changes the survey, if the person may do that. People can be reminded again then.
     */
    public function test_move(): void {
        global $DB;
        $survey = $this->create_survey(['timeopen' => 1000, 'timeclose' => 2000, 'remindbefore' => 100]);
        ['open' => $open, 'close' => $close] = $this->events($survey);
        $range = static fn(\calendar_event $event): array => array_map(
            static fn(?array $limit): ?int => $limit[0] ?? null,
            mod_academicsurvey_core_calendar_get_valid_event_timestart_range($event, $survey->record)
        );
        $this->assertSame([[null, 1999], [1001, null]], [$range($open), $range($close)]);

        $DB->set_field('academicsurvey', 'timereminded', 1950, ['id' => $survey->id()]);
        $close->timestart = 3000;
        $this->setUser($this->students[0]);
        mod_academicsurvey_core_calendar_event_timestart_updated($close, $survey->record);
        $this->assertEquals(2000, survey::from_cmid((int) $survey->cm->id)->record->timeclose);
        $this->setUser($this->teacher);
        mod_academicsurvey_core_calendar_event_timestart_updated($close, $survey->record);
        $changed = survey::from_cmid((int) $survey->cm->id);
        $this->assertEquals([3000, 0], [$changed->record->timeclose, $changed->record->timereminded]);
        $this->assertSame(3000, $changed->cm->customdata['timeclose']);
    }
}
