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
use mod_academicsurvey\survey_testcase;
use mod_academicsurvey\task\send_reminder;
use mod_academicsurvey\task\send_reminders;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../survey_testcase.php');

#[CoversClass(reminder_manager::class)]
#[CoversClass(send_reminder::class)]
#[CoversClass(send_reminders::class)]
/**
 * Tests for reminders before a survey closes.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\reminder_manager
 * @covers     \mod_academicsurvey\task\send_reminder
 * @covers     \mod_academicsurvey\task\send_reminders
 */
final class reminder_manager_test extends survey_testcase {
    /**
     * Run all tasks and collect who gets a message.
     *
     * @return int[]
     */
    private function reminded(): array {
        $sink = $this->redirectMessages();
        ob_start();
        (new send_reminders())->execute();
        ob_end_clean();
        $this->runAdhocTasks();
        $sink->close();
        $ids = array_map(intval(...), array_column($sink->get_messages(), 'useridto'));
        sort($ids);
        return $ids;
    }

    /**
     * Everybody who has not answered gets one reminder, at the right time.
     */
    public function test_reminder(): void {
        $now = time();
        $clock = $this->mock_clock_with_frozen($now);
        $survey = $this->create_survey(['timeclose' => $now + DAYSECS, 'remindbefore' => HOURSECS]);
        $this->create_survey(['timeclose' => $now + DAYSECS]);
        $this->respond($survey, 0);
        $this->respond($survey, 1, 'Draft', responses::IN_PROGRESS);
        $this->assertSame([], $this->reminded());

        $clock->bump(DAYSECS - HOURSECS);
        $this->assertEquals([$this->students[1]->id, $this->students[2]->id], $this->reminded());
        $this->assertSame([], $this->reminded());
    }

    /**
     * Hidden, unpublished, closed and full surveys remind nobody.
     */
    public function test_not_due(): void {
        global $DB;
        $soon = ['timeclose' => time() + HOURSECS, 'remindbefore' => DAYSECS];
        $this->create_survey($soon, false);
        $this->create_survey(['timeclose' => time() - 10] + $soon);
        $this->create_survey($soon + ['timeopen' => time() + 100]);
        $quota = ['key' => 'all', 'label' => 'All', 'target' => 1, 'action' => 'close_survey'];
        $full = $this->create_automated_survey(['quotas' => [$quota]], $soon);
        $DB->set_field('academicsurvey_quotas', 'current_count', 1, ['academicsurveyid' => $full->id()]);
        $hidden = $this->create_survey($soon + ['visible' => 0]);
        $this->assertSame([], $this->reminded());

        set_coursemodule_visible($hidden->cm->id, 1);
        $this->assertCount(3, $this->reminded());
    }

    /**
     * Whoever answers between the search and the message is not disturbed.
     */
    public function test_answered_in_time(): void {
        $survey = $this->create_survey(['timeclose' => time() + HOURSECS, 'remindbefore' => DAYSECS, 'allow_multiple' => 1]);
        $this->assertSame(3, reminder_manager::queue_due());
        $this->respond($survey, 0);
        $sink = $this->redirectMessages();
        $this->runAdhocTasks();
        $this->assertCount(2, $sink->get_messages());
    }

    /**
     * People who cannot open the activity are left out.
     */
    public function test_availability(): void {
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $this->students[2]->id]);
        $condition = \core_availability\tree::get_root_json([\availability_group\condition::get_json($group->id)]);
        $survey = $this->create_survey(['availability' => json_encode($condition)]);
        $this->assertEquals([$this->students[2]->id], reminder_manager::recipients($survey));
    }

    /**
     * Between the search and the message, the survey is hidden or somebody leaves the course.
     */
    public function test_changed_in_time(): void {
        global $DB;
        $survey = $this->create_survey(['timeclose' => time() + HOURSECS, 'remindbefore' => DAYSECS]);
        $this->assertSame(3, reminder_manager::queue_due());
        $suspended = ['status' => ENROL_USER_SUSPENDED];
        $enrolment = $DB->get_field_sql(
            'SELECT ue.id FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid WHERE ue.userid = ? AND e.courseid = ?',
            [$this->students[0]->id, $this->course->id]
        );
        $DB->update_record('user_enrolments', ['id' => $enrolment] + $suspended);
        $sink = $this->redirectMessages();
        $this->runAdhocTasks();
        $this->assertEqualsCanonicalizing(
            [$this->students[1]->id, $this->students[2]->id],
            array_column($sink->get_messages(), 'useridto')
        );

        $sink->clear();
        $DB->set_field('academicsurvey', 'timereminded', 0, ['id' => $survey->id()]);
        $this->assertSame(2, reminder_manager::queue_due());
        set_coursemodule_visible($survey->cm->id, 0);
        $this->runAdhocTasks();
        $this->assertSame([], $sink->get_messages());
    }
}
