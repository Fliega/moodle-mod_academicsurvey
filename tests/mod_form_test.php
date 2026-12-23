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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/survey_testcase.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/mod/academicsurvey/mod_form.php');

#[CoversClass(\mod_academicsurvey_mod_form::class)]
/**
 * Tests for the settings form.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey_mod_form
 */
final class mod_form_test extends survey_testcase {
    /**
     * Form of a new or an existing survey.
     *
     * @param local\survey|null $survey Existing survey.
     * @return \mod_academicsurvey_mod_form
     */
    private function form(?local\survey $survey = null): \mod_academicsurvey_mod_form {
        global $PAGE;
        if ($survey) {
            [$cm, , , $data] = get_moduleinfo_data($survey->cm->get_course_module_record(true), $this->course);
        } else {
            [, , , $cm, $data] = prepare_new_moduleinfo_data($this->course, 'academicsurvey', 0);
        }
        // Adding sections and activities has changed the course, so the first record is out of date.
        $course = get_course($this->course->id, false);
        $PAGE = new \moodle_page();
        $PAGE->set_course($course);
        $PAGE->set_url('/course/modedit.php');
        $form = new \mod_academicsurvey_mod_form($data, 0, $cm, $course);
        $form->set_data($data);
        return $form;
    }

    /**
     * Valid form data.
     *
     * @param array $changes Changed values.
     * @return array
     */
    private static function data(array $changes = []): array {
        return $changes + [
            'name' => 'Survey', 'timeopen' => 0, 'timeclose' => 0, 'anonymity_mode' => 'identified', 'panel_uuid' => '',
            'kanonymity_min' => 5, 'grade' => 0, 'course' => 0, 'modulename' => 'academicsurvey', 'instance' => 0,
            'completionunlocked' => 0, 'coursemodule' => 0, 'cmidnumber' => '', 'availabilityconditionsjson' => '',
        ];
    }

    /**
     * Settings and the field that has to be corrected.
     *
     * @return array[]
     */
    public static function invalid_settings(): array {
        return [
            'closes first' => [['timeopen' => 2000, 'timeclose' => 1000], 'timeclose'],
            'closes at once' => [['timeopen' => 2000, 'timeclose' => 2000], 'timeclose'],
            'strict panel' => [['anonymity_mode' => 'strict_anonymous', 'panel_uuid' => 'new'], 'panel_uuid'],
            'group too small' => [['anonymity_mode' => 'pseudonymous', 'kanonymity_min' => 2], 'kanonymity_min'],
            'no group' => [['kanonymity_min' => 0], 'kanonymity_min'],
            'group too large' => [['kanonymity_min' => 1001], 'kanonymity_min'],
        ];
    }

    /**
     * Invalid settings are explained at the right field.
     *
     * @param array $changes Changed values.
     * @param string $field Field with the error.
     * @dataProvider invalid_settings
     */
    #[DataProvider('invalid_settings')]
    public function test_validation(array $changes, string $field): void {
        $errors = $this->form()->validation(self::data($changes), []);
        $this->assertSame([$field], array_keys($errors));
    }

    /**
     * Valid settings give no errors.
     */
    public function test_valid(): void {
        $this->assertSame([], $this->form()->validation(self::data(), []));
        $changes = ['anonymity_mode' => 'pseudonymous', 'panel_uuid' => 'new', 'kanonymity_min' => 3];
        $this->assertSame([], $this->form()->validation(self::data($changes), []));
    }

    /**
     * The form of a new survey starts with names, no grade and a group of five.
     */
    public function test_defaults(): void {
        $html = $this->form()->render();
        $this->assertMatchesRegularExpression('~<option value="identified"\s+selected~', $html);
        $this->assertMatchesRegularExpression('~<option value="none"\s+selected~', $html);
        $this->assertStringContainsString(get_string('panel:new', 'mod_academicsurvey'), $html);
        $this->assertStringNotContainsString(get_string('privacylocked', 'mod_academicsurvey'), $html);
    }

    /**
     * Once somebody has answered, names and panel are shown but cannot be changed.
     */
    public function test_locked(): void {
        $survey = $this->create_survey(['anonymity_mode' => 'strict_anonymous']);
        $this->assertStringContainsString('<option value="strict_anonymous"', $this->form($survey)->render());
        $this->respond($survey, 0);
        $form = $this->form($survey);
        $html = $form->render();
        $this->assertStringNotContainsString('<option value="strict_anonymous"', $html);
        $this->assertStringContainsString(get_string('privacylocked', 'mod_academicsurvey'), $html);
        $data = self::data(['kanonymity_min' => 2]);
        unset($data['anonymity_mode'], $data['panel_uuid']);
        $this->assertSame(['kanonymity_min'], array_keys($form->validation($data, [])));
        // The survey started with 5. This can be raised, but not lowered.
        $this->assertSame(['kanonymity_min'], array_keys($form->validation(['kanonymity_min' => 4] + $data, [])));
        $this->assertSame([], $form->validation(['kanonymity_min' => 6] + $data, []));
    }

    /**
     * The completion rule is switched off with automatic completion, but only if completion is unlocked.
     */
    public function test_completion_rule(): void {
        $form = $this->form();
        $suffix = $form->get_suffix();
        $this->assertTrue($form->completion_rule_enabled(["completionsubmit$suffix" => 1]));
        $this->assertFalse($form->completion_rule_enabled([]));

        $manual = [
            "completion$suffix" => COMPLETION_TRACKING_MANUAL, "completionsubmit$suffix" => 1, 'completionunlocked' => 1,
        ];
        $data = (object) $manual;
        $form->data_postprocessing($data);
        $this->assertSame(0, $data->{"completionsubmit$suffix"});
        $data = (object) (["completion$suffix" => COMPLETION_TRACKING_AUTOMATIC] + $manual);
        $form->data_postprocessing($data);
        $this->assertSame(1, $data->{"completionsubmit$suffix"});
        $data = (object) ['completionunlocked' => 0];
        $form->data_postprocessing($data);
        $this->assertObjectNotHasProperty("completionsubmit$suffix", $data);
    }
}
