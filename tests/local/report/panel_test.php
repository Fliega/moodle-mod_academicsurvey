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

namespace mod_academicsurvey\local\report;

use mod_academicsurvey\local\survey;
use mod_academicsurvey\survey_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../../survey_testcase.php');

#[CoversClass(\mod_academicsurvey\local\report\panel::class)]
/**
 * Tests for comparing the same people over time.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\report\panel
 */
final class panel_test extends survey_testcase {
    /**
     * Create two linked surveys.
     *
     * @param string $mode Privacy mode.
     * @param int $smallest Smallest group.
     * @return survey[]
     */
    private function create_panel(string $mode = 'pseudonymous', int $smallest = 3): array {
        $settings = ['anonymity_mode' => $mode, 'kanonymity_min' => $smallest];
        $first = $this->create_survey($settings + ['name' => 'Before', 'panel_uuid' => 'new', 'timeopen' => 100]);
        $settings += ['name' => 'After', 'panel_uuid' => $first->record->panel_uuid, 'timeopen' => 200];
        return [$first, $this->create_survey($settings)];
    }

    /**
     * Answer both surveys.
     *
     * @param survey[] $surveys The surveys.
     * @param array[] $entries Values for "Content" before and after, null for no response.
     */
    private function answer(array $surveys, array $entries): void {
        foreach ($entries as $values) {
            $userid = (int) $this->getDataGenerator()->create_and_enrol($this->course, 'student')->id;
            foreach ($surveys as $i => $survey) {
                if ($values[$i] !== null) {
                    $answers = ['q_nps' => 9, 'q_content' => $values[$i]];
                    $answers['q_grid'] = ['room' => $values[$i] > 4 ? 'good' : 'bad'];
                    $this->generator->create_submission($survey, $userid, $answers);
                }
            }
        }
    }

    /**
     * Result of a question.
     *
     * @param array $result Results.
     * @param string $label Label.
     * @return array
     */
    private function find(array $result, string $label): array {
        foreach ($result['items'] as $item) {
            if ($item['item']->label === $label) {
                return $item;
            }
        }
        $this->fail("$label is missing.");
    }

    /**
     * Surveys are in the order of their opening. Others do not belong to the panel.
     */
    public function test_surveys(): void {
        [$first, $second] = $this->create_panel();
        $other = $this->create_survey(['anonymity_mode' => 'pseudonymous']);
        $expected = [(int) $first->cm->id, (int) $second->cm->id];
        $this->assertSame($expected, array_keys((new panel($second))->surveys()));
        $this->assertSame([], (new panel($other))->surveys());
        $this->setUser($this->students[0]);
        $this->assertSame([], (new panel($second))->surveys());
    }

    /**
     * People are matched with names and with pseudonyms.
     */
    public function test_compare(): void {
        foreach (['identified', 'pseudonymous'] as $mode) {
            $surveys = $this->create_panel($mode);
            $this->answer($surveys, [[2, 6], [3, 7], [4, 8], [4, 5], [5, 5], [5, 5], [5, 5]]);
            $result = panel::compare(...$surveys);
            $this->assertSame([3, 7], [$result['limit'], $result['people']], $mode);
            $content = $this->find($result, 'Content');
            $this->assertSame(['up' => 4, 'same' => 3, 'down' => 0], $content['directions']);
            $this->assertSame([4.0, 41 / 7], [$content['before'], $content['after']]);
            $rooms = array_filter($result['items'], static fn(array $item): bool => isset($item['options']));
            $this->assertContains([
                ['label' => 'Good', 'before' => 3, 'after' => 7], ['label' => 'Bad', 'before' => 4, 'after' => 0],
            ], array_column($rooms, 'options'));
        }
    }

    /**
     * Few people stay hidden: those who answered both, those who answered one, and those who changed in one direction.
     */
    public function test_small_groups(): void {
        $surveys = $this->create_panel();
        $this->answer($surveys, [[2, 6], [3, 7]]);
        $this->assertNull(panel::compare(...$surveys)['people']);
        $this->answer($surveys, [[4, 1], [4, 6]]);
        $directions = $this->find(panel::compare(...$surveys), 'Content')['directions'];
        $this->assertSame(['up' => null, 'same' => 0, 'down' => null], $directions);
        // One more person in one survey would be the difference between two reports.
        $this->answer($surveys, [[4, null]]);
        $this->assertNull(panel::compare(...$surveys)['people']);
        $this->answer($surveys, [[4, null], [4, null]]);
        $this->assertSame(4, panel::compare(...$surveys)['people']);
    }
}
