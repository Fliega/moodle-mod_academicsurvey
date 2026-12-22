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

namespace mod_academicsurvey\local;

use mod_academicsurvey\output\view_page;
use mod_academicsurvey\survey_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../survey_testcase.php');

#[CoversClass(survey::class)]
#[CoversClass(view_page::class)]
/**
 * Tests for what people find when they open a survey.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\survey
 * @covers     \mod_academicsurvey\output\view_page
 */
final class survey_test extends survey_testcase {
    /**
     * State of a survey for the first student.
     *
     * @param survey $survey The survey.
     * @return survey_state
     */
    private function state(survey $survey): survey_state {
        return $survey->state_for((int) $this->students[0]->id);
    }

    /**
     * A survey opens and closes on time.
     */
    public function test_times(): void {
        $clock = $this->mock_clock_with_frozen(1000);
        $this->assertSame(survey_state::UNPUBLISHED, $this->state($this->create_survey([], false)));
        $this->assertSame(survey_state::READY, $this->state($this->create_survey()));
        $survey = $this->create_survey(['timeopen' => 1001, 'timeclose' => 1002]);
        $this->assertSame(survey_state::NOT_OPEN, $this->state($survey));
        $clock->bump(1);
        $this->assertSame(survey_state::READY, $this->state($survey));
        $clock->bump(1);
        $this->assertSame(survey_state::CLOSED, $this->state($survey));
    }

    /**
     * One response is the limit unless the survey allows more. This also works without names.
     */
    public function test_submitted(): void {
        foreach (anonymity::cases() as $mode) {
            $once = $this->create_survey(['anonymity_mode' => $mode->value]);
            $this->respond($once, 0);
            $this->assertSame(survey_state::SUBMITTED, $this->state($once), $mode->value);
            $this->assertSame(survey_state::READY, $once->state_for((int) $this->students[1]->id));
        }
        $often = $this->create_survey(['allow_multiple' => 1]);
        $this->respond($often, 0);
        $this->assertSame(survey_state::READY, $this->state($often));
    }

    /**
     * Who may not submit can still look.
     */
    public function test_not_allowed(): void {
        $guest = (int) guest_user()->id;
        $this->assertSame(survey_state::NOT_ALLOWED, $this->create_survey()->state_for($guest));
    }

    /**
     * The page shows either a reason or the privacy notice and the area for the questions.
     */
    public function test_page(): void {
        global $PAGE;
        $output = $PAGE->get_renderer('core');
        $student = (int) $this->students[0]->id;
        $teacher = (int) $this->teacher->id;

        $empty = $this->create_survey([], false);
        $data = (new view_page($empty, $student))->export_for_template($output);
        $this->assertSame([false, ''], [$data['ready'], $data['notice']]);
        $this->assertSame(get_string('state:unpublished', 'mod_academicsurvey'), $data['message']);
        $this->assertSame('', $data['buildurl']);
        $data = (new view_page($empty, $teacher))->export_for_template($output);
        $this->assertSame(get_string('state:unpublished_build', 'mod_academicsurvey'), $data['message']);
        $this->assertStringContainsString('/mod/academicsurvey/build.php', $data['buildurl']);

        $closed = $this->create_survey(['timeclose' => 1000]);
        $data = (new view_page($closed, $student))->export_for_template($output);
        $this->assertSame(get_string('state:closed', 'mod_academicsurvey', userdate(1000)), $data['message']);

        $later = $this->create_survey(['timeopen' => time() + WEEKSECS]);
        $data = (new view_page($later, $student))->export_for_template($output);
        $this->assertStringContainsString(userdate($later->record->timeopen), $data['message']);

        $ready = $this->create_survey(['anonymity_mode' => 'strict_anonymous']);
        $data = (new view_page($ready, $student))->export_for_template($output);
        $this->assertSame([true, ''], [$data['ready'], $data['message']]);
        $html = $output->render_from_template('mod_academicsurvey/view', $data);
        $this->assertStringContainsString(anonymity::STRICT->notice(), $html);
        $this->assertStringContainsString('data-academicsurvey-cmid="' . $ready->cm->id . '"', $html);
    }

    /**
     * After submitting, the page thanks and offers what is possible next.
     */
    public function test_page_after_submitting(): void {
        global $PAGE;
        $output = $PAGE->get_renderer('core');
        $student = (int) $this->students[0]->id;
        $thanks = get_string('state:submitted', 'mod_academicsurvey');
        $export = fn(survey $survey, bool $editing, bool $done): array =>
            (new view_page($survey, $student, $editing, $done))->export_for_template($output);

        $once = $this->create_survey(['edit_window_sec' => HOURSECS]);
        $this->assertTrue($export($once, true, true)['ready']);
        $this->respond($once, 0);
        $data = $export($once, false, false);
        $this->assertSame([false, true, $thanks, ''], [$data['ready'], $data['submitted'], $data['message'], $data['againurl']]);
        $this->assertStringContainsString('edit=1', $data['editurl']);
        $html = $output->render_from_template('mod_academicsurvey/view', $data);
        $this->assertStringContainsString(get_string('editanswers', 'mod_academicsurvey'), $html);
        $data = $export($once, true, false);
        $this->assertSame([true, true, ''], [$data['ready'], $data['editing'], $data['editurl']]);

        $often = $this->create_survey(['allow_multiple' => 1]);
        $this->assertTrue($export($often, false, true)['ready']);
        $this->respond($often, 0);
        $this->assertSame([true, '', ''], array_values(array_intersect_key(
            $export($often, true, false),
            ['ready' => 1, 'message' => 1, 'againurl' => 1]
        )));
        $data = $export($often, false, true);
        $this->assertSame([false, true, $thanks, ''], [$data['ready'], $data['submitted'], $data['message'], $data['editurl']]);
        $this->assertStringContainsString('/mod/academicsurvey/view.php', $data['againurl']);
    }
}
