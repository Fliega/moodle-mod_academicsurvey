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

namespace mod_academicsurvey\completion;

use mod_academicsurvey\survey_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/../survey_testcase.php');
require_once($CFG->libdir . '/completionlib.php');

#[CoversClass(custom_completion::class)]
/**
 * Tests for completion.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\completion\custom_completion
 */
final class custom_completion_test extends survey_testcase {
    /**
     * Submitting completes the survey in every privacy mode. Starting it does not.
     */
    public function test_state(): void {
        foreach (['identified', 'pseudonymous', 'strict_anonymous'] as $mode) {
            $survey = $this->create_survey([
                'anonymity_mode' => $mode, 'completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionsubmit' => 1,
            ]);
            $completion = new custom_completion($survey->cm, (int) $this->students[0]->id);
            $this->respond($survey, 0, 'Draft', 'in_progress');
            $this->assertSame(COMPLETION_INCOMPLETE, $completion->get_state('completionsubmit'), $mode);
            $this->respond($survey, 0);
            $this->assertSame(COMPLETION_COMPLETE, $completion->get_state('completionsubmit'), $mode);
        }
    }

    /**
     * The rule is described and sorted.
     */
    public function test_rule(): void {
        $survey = $this->create_survey(['completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionsubmit' => 1]);
        $completion = new custom_completion($survey->cm, (int) $this->students[0]->id);
        $this->assertSame(['completionsubmit'], custom_completion::get_defined_custom_rules());
        $this->assertSame(['completionsubmit'], $completion->get_available_custom_rules());
        $this->assertSame(['completionsubmit'], array_keys($completion->get_custom_rule_descriptions()));
        $this->assertContains('completionsubmit', $completion->get_sort_order());
    }
}
