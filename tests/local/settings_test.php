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

use mod_academicsurvey\survey_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../survey_testcase.php');

#[CoversClass(settings::class)]
#[CoversClass(anonymity::class)]
/**
 * Tests for the settings of a survey.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\settings
 * @covers     \mod_academicsurvey\local\anonymity
 */
final class settings_test extends survey_testcase {
    /**
     * Strictly anonymous surveys have no panel and no time to edit, whatever was sent.
     */
    public function test_strict(): void {
        $data = (object) [
            'anonymity_mode' => 'strict_anonymous', 'panel_uuid' => 'new', 'edit_window_sec' => 60, 'kanonymity_min' => 1,
        ];
        settings::prepare($data);
        $this->assertNull($data->panel_uuid);
        $this->assertSame([0, 3], [$data->edit_window_sec, $data->kanonymity_min]);
    }

    /**
     * A new panel gets an ID that other surveys of the course can choose.
     */
    public function test_panels(): void {
        $first = $this->create_survey(['name' => 'Before', 'panel_uuid' => 'new', 'anonymity_mode' => 'pseudonymous']);
        $uuid = $first->record->panel_uuid;
        $this->assertMatchesRegularExpression('~^[0-9a-f-]{36}$~', $uuid);
        $second = $this->create_survey(['name' => 'After', 'panel_uuid' => $uuid]);
        $this->assertSame($uuid, $second->record->panel_uuid);
        $this->create_survey();
        $this->assertSame([$uuid => 'Before, After'], settings::panels((int) $this->course->id));
        $this->assertSame([], settings::panels((int) SITEID));
    }

    /**
     * The promise about names holds once somebody has started to answer, even for data that bypasses the form.
     */
    public function test_locked(): void {
        $survey = $this->create_survey(['anonymity_mode' => 'pseudonymous']);
        $change = ['anonymity_mode' => 'identified', 'panel_uuid' => 'new'];
        $data = (object) $change;
        settings::prepare($data, $survey->record);
        $this->assertSame('identified', $data->anonymity_mode);

        $this->respond($survey, 0, 'Draft', responses::IN_PROGRESS);
        $data = (object) $change;
        settings::prepare($data, $survey->record);
        $this->assertSame('pseudonymous', $data->anonymity_mode);
        $this->assertNull($data->panel_uuid);
    }

    /**
     * Without names, the smallest group cannot shrink once people have answered. With names it can.
     */
    public function test_smallest_group(): void {
        $cases = [['identified', 1, 1], ['pseudonymous', 3, 8], ['strict_anonymous', 3, 8]];
        foreach ($cases as [$mode, $before, $after]) {
            $survey = $this->create_survey(['anonymity_mode' => $mode, 'kanonymity_min' => 8]);
            $prepare = static function (int $smallest) use ($survey): int {
                $data = (object) ['kanonymity_min' => $smallest];
                settings::prepare($data, $survey->record);
                return $data->kanonymity_min;
            };
            $this->assertSame($before, $prepare(1), $mode);
            $this->respond($survey, 0);
            $this->assertSame($after, $prepare(1), $mode);
            $this->assertSame(9, $prepare(9), $mode);
        }
    }

    /**
     * A reminder needs an end. Another date or time starts it again, other changes do not.
     */
    public function test_reminder(): void {
        $data = (object) ['remindbefore' => 100];
        settings::prepare($data);
        $this->assertSame([0, 0], [$data->remindbefore, $data->timereminded]);

        $old = $this->create_survey(['timeclose' => 5000, 'remindbefore' => 100])->record;
        $this->assertEquals(100, $old->remindbefore);
        $old->timereminded = 4900;
        $cases = [[[], 4900], [['timeclose' => 5000], 4900], [['timeclose' => 6000], 0], [['remindbefore' => 200], 0]];
        foreach ($cases as [$changes, $expected]) {
            $data = (object) $changes;
            settings::prepare($data, $old);
            $this->assertEquals($expected, $data->timereminded, json_encode($changes));
        }
    }

    /**
     * Every mode has a name and a notice.
     */
    public function test_texts(): void {
        $this->assertSame(array_column(anonymity::cases(), 'value'), array_keys(anonymity::menu()));
        foreach (anonymity::cases() as $mode) {
            $this->assertNotEmpty($mode->notice());
        }
        $this->assertDebuggingNotCalled();
    }
}
