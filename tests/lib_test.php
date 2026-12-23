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

declare(strict_types=1);

namespace mod_academicsurvey;

use mod_academicsurvey\local\gradebook;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/survey_testcase.php');
require_once($CFG->dirroot . '/mod/academicsurvey/lib.php');
require_once($CFG->libdir . '/gradelib.php');

#[CoversClass(gradebook::class)]
#[CoversClass(dates::class)]
#[CoversFunction('academicsurvey_add_instance')]
#[CoversFunction('academicsurvey_update_instance')]
#[CoversFunction('academicsurvey_delete_instance')]
#[CoversFunction('academicsurvey_reset_userdata')]
#[CoversFunction('academicsurvey_extend_settings_navigation')]
#[CoversFunction('academicsurvey_extend_navigation_category_settings')]
/**
 * Tests for the callbacks, grades and dates.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::academicsurvey_add_instance
 * @covers     ::academicsurvey_update_instance
 * @covers     ::academicsurvey_delete_instance
 * @covers     ::academicsurvey_reset_userdata
 * @covers     ::academicsurvey_extend_settings_navigation
 * @covers     ::academicsurvey_extend_navigation_category_settings
 * @covers     \mod_academicsurvey\local\gradebook
 * @covers     \mod_academicsurvey\dates
 */
final class lib_test extends survey_testcase {
    /**
     * Grade of a student as the gradebook knows it.
     *
     * @param int $surveyid ID of the survey.
     * @param int $student Index of the student.
     * @return float|null
     */
    private function grade_of(int $surveyid, int $student): ?float {
        $userid = $this->students[$student]->id;
        $grades = grade_get_grades($this->course->id, 'mod', 'academicsurvey', $surveyid, $userid);
        $grade = $grades->items[0]->grades[$userid]->grade ?? null;
        return $grade === null ? null : (float) $grade;
    }

    /**
     * Settings form data that saves a survey without changes.
     *
     * @param local\survey $survey The survey.
     * @param array $changes Changed settings.
     */
    private function save(local\survey $survey, array $changes): void {
        $data = (object) ($changes + (array) $survey->record);
        $data->instance = $survey->id();
        $data->coursemodule = $survey->cm->id;
        $this->assertTrue(academicsurvey_update_instance($data));
    }

    /**
     * A new survey has safe defaults and no grade.
     */
    public function test_defaults(): void {
        $record = $this->create_survey([], false)->record;
        $this->assertSame('identified', $record->anonymity_mode);
        $this->assertNull($record->panel_uuid);
        $this->assertEquals([0, 0, 5, 0, 0], [
            $record->active_version_id, $record->allow_multiple, $record->kanonymity_min, $record->edit_window_sec, $record->grade,
        ]);
        $this->assertNull(academicsurvey_supports('unknown'));
        $this->assertTrue(academicsurvey_supports(FEATURE_BACKUP_MOODLE2));
    }

    /**
     * Saving the form cannot change the active version.
     */
    public function test_update_keeps_active_version(): void {
        global $DB;
        $survey = $this->create_survey();
        $this->save($survey, ['name' => 'New name', 'active_version_id' => 0]);
        $record = $DB->get_record('academicsurvey', ['id' => $survey->id()]);
        $this->assertSame('New name', $record->name);
        $this->assertEquals($survey->record->active_version_id, $record->active_version_id);
        $this->assertGreaterThan(0, $record->active_version_id);
    }

    /**
     * Whoever submits gets the full points, and nobody else a grade.
     */
    public function test_points(): void {
        $survey = $this->create_survey(['grade' => 20]);
        $this->respond($survey, 0);
        academicsurvey_update_grades($survey->record);
        academicsurvey_update_grades($survey->record, $this->students[1]->id);
        $this->assertSame(20.0, $this->grade_of($survey->id(), 0));
        $this->assertNull($this->grade_of($survey->id(), 1));

        $this->save($survey, ['grade' => 50]);
        $this->assertSame(50.0, $this->grade_of($survey->id(), 0));
    }

    /**
     * With a scale, submitting gives the best item.
     */
    public function test_scale(): void {
        $scale = $this->getDataGenerator()->create_scale(['scale' => 'Missing, Partly, Done']);
        $survey = $this->create_survey(['grade' => -$scale->id]);
        $this->respond($survey, 0);
        academicsurvey_update_grades($survey->record);
        $this->assertSame(3.0, $this->grade_of($survey->id(), 0));
    }

    /**
     * Deleting a survey leaves nothing behind and does not touch others.
     */
    public function test_delete(): void {
        global $DB;
        $survey = $this->create_survey(['grade' => 10]);
        $other = $this->create_survey();
        foreach ([$survey, $other] as $item) {
            $this->respond($item, 0);
            $DB->insert_record('academicsurvey_translations', [
                'version_id' => $item->record->active_version_id, 'lang' => 'de', 'translations_json' => '{}',
            ]);
            $DB->insert_record('academicsurvey_quotas', [
                'academicsurveyid' => $item->id(), 'quota_key' => 'q', 'label' => 'Quota', 'rule_json' => 'null',
                'action_on_full' => 'close_survey',
            ]);
        }
        $this->assertTrue(academicsurvey_delete_instance($survey->id()));
        $this->assertFalse(academicsurvey_delete_instance($survey->id()));
        $tables = ['', '_versions', '_translations', '_quotas', '_responses', '_ans_items', '_participants'];
        foreach ($tables as $table) {
            $this->assertSame(1, $DB->count_records('academicsurvey' . $table), $table);
        }
        $this->assertFalse($DB->record_exists('grade_items', ['itemmodule' => 'academicsurvey', 'iteminstance' => $survey->id()]));
    }

    /**
     * A course reset deletes responses and grades, keeps the questions and moves the dates.
     */
    public function test_reset(): void {
        global $DB;
        $survey = $this->create_survey(['grade' => 10, 'timeopen' => 1000000]);
        $this->respond($survey, 0);
        academicsurvey_update_grades($survey->record);
        $data = (object) ['courseid' => $this->course->id, 'reset_academicsurvey' => 1, 'timeshift' => DAYSECS];
        $status = academicsurvey_reset_userdata($data);
        $this->assertSame([false, false], array_column($status, 'error'));
        $this->assertSame(0, $DB->count_records('academicsurvey_responses'));
        $this->assertSame(0, $DB->count_records('academicsurvey_participants'));
        $this->assertSame(1, $DB->count_records('academicsurvey_versions'));
        $this->assertNull($this->grade_of($survey->id(), 0));
        $this->assertEquals(1000000 + DAYSECS, $DB->get_field('academicsurvey', 'timeopen', ['id' => $survey->id()]));
        $this->assertSame(['reset_academicsurvey' => 1], academicsurvey_reset_course_form_defaults($this->course));
    }

    /**
     * Without the option, a course reset leaves everything as it is.
     */
    public function test_reset_without_option(): void {
        global $DB;
        $this->respond($this->create_survey(), 0);
        $this->assertSame([], academicsurvey_reset_userdata((object) ['courseid' => $this->course->id]));
        $this->assertSame(1, $DB->count_records('academicsurvey_responses'));
    }

    /**
     * The course page shows when a survey opens and closes.
     */
    public function test_dates(): void {
        $clock = $this->mock_clock_with_frozen(5000);
        $survey = $this->create_survey(['timeopen' => 4000, 'timeclose' => 6000]);
        $dates = \core\activity_dates::get_dates_for_module($survey->cm, (int) $this->students[0]->id);
        $this->assertSame([4000, 6000], array_column($dates, 'timestamp'));
        $labels = [get_string('activitydate:opened', 'course'), get_string('activitydate:closes', 'course')];
        $this->assertSame($labels, array_column($dates, 'label'));
        $clock->bump(2000);
        $dates = \core\activity_dates::get_dates_for_module($survey->cm, (int) $this->students[0]->id);
        $this->assertSame(get_string('activitydate:closed', 'course'), $dates[1]['label']);
        $this->assertSame([], \core\activity_dates::get_dates_for_module($this->create_survey()->cm, 0));
    }

    /**
     * Files of respondents cannot be reached by the ID of the response, not even by people who can see reports.
     */
    public function test_pluginfile(): void {
        global $DB;
        $survey = $this->create_survey_with_types();
        $entry = $this->upload($survey, 0);
        $input = $this->answers($survey, ['q_rank' => ['labs', 'books'], 'q_files' => [$entry]]);
        $this->attempt($survey, 0, 'save', [$input, 'page_1']);
        $id = $DB->get_field('academicsurvey_responses', 'id', ['academicsurveyid' => $survey->id()]);
        $serve = fn(string $area, int $item): bool => academicsurvey_pluginfile(
            $this->course,
            $survey->cm,
            $survey->context,
            $area,
            [(string) $item, ...explode('/', $entry)],
            false,
            ['dontdie' => true]
        );
        $this->assertFalse($serve('answer', (int) $id));
        $this->assertSame([], $this->attempt($survey, 0, 'submit', [$input]));
        $this->setUser($this->students[0]);
        $this->assertFalse($serve('answer', (int) $id));
        $this->setUser($this->teacher);
        $this->assertFalse($serve('answer', (int) $id));
        $this->assertFalse($serve('upload', 0));
        $this->assertFalse($serve('image', 0));
    }

    /**
     * Whoever can edit the questions can also send answers to staff and other servers, so roles have to warn about it.
     */
    public function test_risks(): void {
        $risks = (int) get_capability_info('mod/academicsurvey:build')->riskbitmask;
        $this->assertSame(RISK_XSS | RISK_PERSONAL, $risks);
    }

    /**
     * Managers find the templates in course categories, and teachers the pages of a survey.
     */
    public function test_navigation(): void {
        global $PAGE;
        $node = \navigation_node::create('Category');
        $context = \context_coursecat::instance($this->course->category);
        academicsurvey_extend_navigation_category_settings($node, $context);
        $this->assertFalse($node->get('mod_academicsurvey_templates'));
        $this->setAdminUser();
        academicsurvey_extend_navigation_category_settings($node, $context);
        $this->assertNotFalse($node->get('mod_academicsurvey_templates'));

        foreach (['new' => true, '' => false] as $panel => $expected) {
            $survey = $this->create_survey(['panel_uuid' => $panel]);
            $PAGE = new \moodle_page();
            $PAGE->set_cm($survey->cm);
            $PAGE->set_url('/mod/academicsurvey/view.php', ['id' => $survey->cm->id]);
            $node = \navigation_node::create('Survey');
            academicsurvey_extend_settings_navigation($PAGE->settingsnav, $node);
            $names = array_map('strval', $node->get_children_key_list());
            $this->assertContains('mod_academicsurvey_translations', $names);
            $this->assertContains('mod_academicsurvey_templates', $names);
            $this->assertSame($expected, in_array('mod_academicsurvey_panel', $names, true));
        }
    }
}
