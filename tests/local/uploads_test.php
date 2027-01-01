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
use mod_academicsurvey\task\delete_abandoned_uploads;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../survey_testcase.php');

#[CoversClass(uploads::class)]
#[CoversClass(attempt::class)]
#[CoversClass(delete_abandoned_uploads::class)]
/**
 * Tests for files that people upload as an answer.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\uploads
 * @covers     \mod_academicsurvey\local\attempt
 * @covers     \mod_academicsurvey\task\delete_abandoned_uploads
 */
final class uploads_test extends survey_testcase {
    /** @var array An answer to the only question that is required. */
    private const REQUIRED = ['q_rank' => ['labs', 'books']];

    /**
     * Files move to the response. Only surveys with names know who has uploaded them.
     */
    public function test_modes(): void {
        global $DB;
        $now = 10 * DAYSECS + 50;
        $this->mock_clock_with_frozen($now);
        foreach (anonymity::cases() as $mode) {
            $survey = $this->create_survey_with_types(['anonymity_mode' => $mode->value]);
            $expected = [
                'userid' => $mode === anonymity::IDENTIFIED ? $this->students[0]->id : null,
                'timecreated' => $mode === anonymity::STRICT ? 10 * DAYSECS : $now,
                'timemodified' => $mode === anonymity::STRICT ? 10 * DAYSECS : $now,
                'author' => null,
            ];
            $first = $this->upload($survey, 0);
            $second = $this->upload($survey, 0, 'notes.txt', 'Other notes');
            $this->assertMatchesRegularExpression('~^[0-9a-f]{32}/notes\.txt$~', $first);
            $this->assertNotSame($first, $second);
            $conditions = ['contextid' => $survey->context->id, 'component' => 'mod_academicsurvey', 'filename' => 'notes.txt'];
            $check = function (string $area) use ($DB, $conditions, $expected): void {
                $records = $DB->get_records('files', $conditions + ['filearea' => $area]);
                $this->assertCount(2, $records);
                foreach ($records as $record) {
                    $this->assertEquals($expected, array_intersect_key((array) $record, $expected));
                }
            };
            $check(uploads::WAITING);

            $input = $this->answers($survey, self::REQUIRED + ['q_files' => [$first, $second], 'q_why' => 'x']);
            $this->assertSame([], $this->attempt($survey, 0, 'submit', [$input]));
            $check(uploads::STORED);
            $this->assertSame([], $this->files($survey, uploads::WAITING));
            $id = $DB->get_field('academicsurvey_responses', 'id', ['academicsurveyid' => $survey->id()]);
            $this->assertSame(["$id/notes.txt", "$id/notes.txt"], $this->files($survey, uploads::STORED));
            $rows = $DB->get_records_menu('academicsurvey_ans_items', [
                'response_id' => $id, 'question_key' => 'q_files',
            ], 'row_index', 'row_index, text_val');
            $this->assertSame([1 => $first, 2 => $second], $rows);
        }
    }

    /**
     * What the question does not take is refused at once.
     */
    public function test_refused(): void {
        global $SESSION;
        $survey = $this->create_survey_with_types();
        $cases = [
            ['error:filetype', 'virus.exe', 'x', 'q_files'],
            ['error:filetype', 'txt', 'x', 'q_files'],
            ['maxbytesfile', 'notes.txt', str_repeat('x', 1001), 'q_files'],
            ['invalidparameter', 'notes.txt', 'x', 'q_rank'],
            ['invalidparameter', 'notes.txt', 'x', 'q_none'],
        ];
        foreach ($cases as [$code, $name, $content, $question]) {
            try {
                $this->upload($survey, 0, $name, $content, $question);
                $this->fail("$name is possible.");
            } catch (\moodle_exception $exception) {
                $this->assertSame($code, $exception->errorcode);
            }
        }
        $this->assertSame([], $this->files($survey, uploads::WAITING));

        $SESSION->mod_academicsurvey_uploads = [$survey->id() => 200];
        $this->expectExceptionMessage(get_string('error:manyuploads', 'mod_academicsurvey'));
        $this->upload($survey, 0);
    }

    /**
     * Names become safe, and long ones keep their extension.
     */
    public function test_names(): void {
        $survey = $this->create_survey_with_types();
        $this->assertStringEndsWith('/..ab.txt', $this->upload($survey, 0, '../a/b.txt'));
        $entry = $this->upload($survey, 0, str_repeat('ü', 240) . '.txt');
        $this->assertSame(233, \core_text::strlen($entry));
        $this->assertStringEndsWith('ü.txt', $entry);
    }

    /**
     * Answers can only have files that are there, and not those of somebody else's response.
     */
    public function test_check(): void {
        $survey = $this->create_survey_with_types(['anonymity_mode' => 'strict_anonymous']);
        $submit = fn(int $student, string $entry): array => array_map(
            static fn($error): string => $error->code,
            $this->attempt($survey, $student, 'submit', [
                $this->answers($survey, self::REQUIRED + ['q_files' => [$entry], 'q_why' => 'x']),
            ])
        );
        $entry = $this->upload($survey, 0);
        $token = substr($entry, 0, 32);
        foreach (['notes.txt', "$token/other.txt", str_repeat('0', 32) . '/notes.txt', "$token/../notes.txt"] as $wrong) {
            $this->assertSame(['q_files' => 'nofile'], $submit(0, $wrong));
        }
        // The rules of the question count as well when the file has come through another question.
        foreach (['notes.exe' => 'x', 'large.txt' => str_repeat('x', 1001)] as $name => $content) {
            get_file_storage()->create_file_from_string([
                'contextid' => $survey->context->id, 'component' => 'mod_academicsurvey', 'filearea' => uploads::WAITING,
                'itemid' => 0, 'filepath' => "/$token/", 'filename' => $name,
            ], $content);
            $this->assertSame(['q_files' => 'nofile'], $submit(0, "$token/$name"));
        }
        $this->assertSame([], $submit(0, $entry));
        $this->assertSame(['q_files' => 'nofile'], $submit(1, $entry));
    }

    /**
     * A draft keeps its files until it is submitted, even if the question was hidden in between.
     */
    public function test_draft_and_editing(): void {
        global $DB;
        $clock = $this->mock_clock_with_frozen(time() + 60);
        $survey = $this->create_survey_with_types(['edit_window_sec' => 3600]);
        $first = $this->upload($survey, 0);
        $second = $this->upload($survey, 0, 'more.txt');
        $lost = $this->upload($survey, 0, 'lost.txt');
        $save = fn(array $files) => $this->attempt($survey, 0, 'save', [
            $this->answers($survey, self::REQUIRED + ['q_files' => $files]), 'page_2',
        ]);
        $save([$first, $second]);
        $save([$first]);
        $id = $DB->get_field('academicsurvey_responses', 'id', ['academicsurveyid' => $survey->id()]);
        $this->assertSame(["$id/notes.txt", "$id/more.txt"], $this->files($survey, uploads::STORED));
        $this->assertSame(['0/lost.txt'], $this->files($survey, uploads::WAITING));

        $task = new delete_abandoned_uploads();
        $folders = "Folders without their time: 0\n";
        $this->expectOutputString("Deleted files: 0\n{$folders}Deleted files: 1\n$folders");
        $task->execute();
        $clock->bump(2 * DAYSECS + 1);
        $task->execute();
        $this->assertSame([], $this->files($survey, uploads::WAITING));
        $this->assertFalse($DB->record_exists('files', ['component' => 'mod_academicsurvey', 'filearea' => uploads::WAITING]));

        $submit = fn(array $files, bool $editing): array => $this->attempt($survey, 0, 'submit', [
            $this->answers($survey, self::REQUIRED + ['q_files' => $files]),
        ], $editing);
        $this->assertSame(['q_files'], array_keys($submit([$first, $lost], false)));
        $this->assertSame([], $submit([$first, $second], false));
        // Changing the answers takes files away for good.
        $third = $this->upload($survey, 0, 'new.txt', 'New', 'q_files', true);
        $this->assertSame([], $submit([$second, $third], true));
        $this->assertSame(["$id/more.txt", "$id/new.txt"], $this->files($survey, uploads::STORED));
    }

    /**
     * Files are deleted with their responses, and never those of others.
     */
    public function test_delete(): void {
        global $DB;
        $survey = $this->create_survey_with_types();
        foreach ([0, 1] as $student) {
            $input = $this->answers($survey, self::REQUIRED + ['q_files' => [$this->upload($survey, $student, "$student.txt")]]);
            $this->assertSame([], $this->attempt($survey, $student, 'submit', [$input]));
        }
        $this->upload($survey, 2);
        responses::delete_of_user($survey->record, (int) $this->students[2]->id);
        $this->assertCount(2, $this->files($survey, uploads::STORED));
        responses::delete_of_user($survey->record, (int) $this->students[0]->id);
        $id = $DB->get_field('academicsurvey_responses', 'id', ['academicsurveyid' => $survey->id()]);
        $this->assertSame(["$id/1.txt"], $this->files($survey, uploads::STORED));
        responses::delete_all($survey->id());
        $this->assertSame([], $this->files($survey, uploads::STORED));
        $this->assertSame([], $this->files($survey, uploads::WAITING));
    }
}
