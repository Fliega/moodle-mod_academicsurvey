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

namespace mod_academicsurvey\local\report;

use mod_academicsurvey\event\comment_tagged;
use mod_academicsurvey\local\survey;
use mod_academicsurvey\survey_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(comments::class)]
#[CoversClass(comment_tagged::class)]
/**
 * Tests for reading and tagging texts.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\report\comments
 * @covers     \mod_academicsurvey\event\comment_tagged
 */
final class comments_test extends survey_testcase {
    /**
     * Create a survey with texts.
     *
     * @param array $settings Settings.
     * @param int $count Number of texts.
     * @return survey
     */
    private function create_texts(array $settings, int $count = 4): survey {
        $survey = $this->create_survey($settings + ['kanonymity_min' => 3]);
        $this->submit_all($survey, array_map(static fn(int $i): array => [
            'q_nps' => 3, 'q_improve' => ['other'], 'q_improve:other' => "Other $i", 'q_why' => "Why $i",
        ], range(1, $count)));
        return $survey;
    }

    /**
     * Texts have no IDs, and their order is not that of the submissions.
     */
    public function test_references(): void {
        global $DB;
        $survey = $this->create_texts(['anonymity_mode' => 'strict_anonymous'], 30);
        $comments = new comments($survey);
        $first = $comments->get('q_why', new filter());
        $second = $comments->get('q_why', new filter(), '', 1);
        $this->assertSame(['ready', 2, 30, [25, 5]], [
            $first['status'], $first['pages'], $first['count'], [count($first['comments']), count($second['comments'])],
        ]);
        $texts = array_column([...$first['comments'], ...$second['comments']], 'text');
        $records = $DB->get_records_menu('academicsurvey_ans_items', ['question_key' => 'q_why'], 'id', 'id, text_val');
        $stored = array_values($records);
        $this->assertEqualsCanonicalizing($stored, $texts);
        $this->assertNotSame($stored, $texts);
        $this->assertSame(['reference', 'text', 'url', 'tags'], array_keys($first['comments'][0]));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $first['comments'][0]['reference']);
        // The texts of a person cannot be matched by their places.
        $others = array_column($comments->get('q_improve:other', new filter())['comments'], 'text');
        $this->assertStringStartsWith('Other ', $others[0]);
        $this->assertNotSame(array_slice($texts, 0, 25), str_replace('Other', 'Why', $others));
    }

    /**
     * Tags are cleaned, counted and can be used as a filter.
     */
    public function test_tags(): void {
        $survey = $this->create_texts([]);
        $comments = new comments($survey);
        [$one, $two] = array_column($comments->get('q_why', new filter())['comments'], 'reference');
        $sink = $this->redirectEvents();
        $this->assertSame(['Labs', 'Pace'], $comments->tag('q_why', $one, [' Labs ', 'labs', '', "a\nb", 'Pace']));
        $event = $sink->get_events()[0];
        $sink->close();
        $this->assertInstanceOf(comment_tagged::class, $event);
        $this->assertSame(['item' => 'q_why'], $event->other);
        $this->assertStringNotContainsString($one, json_encode($event->get_data()));
        $this->assertStringContainsString("'q_why'", $event->get_description());
        $this->assertStringContainsString('/mod/academicsurvey/report.php', $event->get_url()->out(false));
        $this->assertNotEmpty(comment_tagged::get_name());
        $this->assertFalse(comment_tagged::get_other_mapping());
        $this->assertSame('academicsurvey', comment_tagged::get_objectid_mapping()['db']);

        $comments->tag('q_why', $two, ['Pace']);
        $result = $comments->get('q_why', new filter());
        $this->assertSame(['Pace' => 2, 'Labs' => 1], array_column($result['tags'], 'count', 'name'));
        $result = $comments->get('q_why', new filter(), 'Labs');
        $this->assertSame([1, [$one]], [$result['count'], array_column($result['comments'], 'reference')]);
        $this->assertSame([], $comments->tag('q_why', $one, []));
        $long = $comments->tag('q_why', $one, [str_repeat('x', 80), ...array_map('strval', range(1, 30))]);
        $this->assertSame([comments::MAX_TAG_LENGTH, comments::MAX_TAGS], [strlen($long[0]), count($long)]);
        $this->expectExceptionMessage(get_string('error:nocomment', 'mod_academicsurvey'));
        $comments->tag('q_improve:other', $one, ['x']);
    }

    /**
     * Tags stay if somebody changes their response, but not this text.
     */
    public function test_tags_after_change(): void {
        $survey = $this->create_survey(['kanonymity_min' => 1, 'edit_window_sec' => 3600]);
        $answers = ['q_nps' => 3, 'q_improve' => ['other'], 'q_improve:other' => 'Food', 'q_why' => 'Slow'];
        $this->attempt($survey, 0, 'submit', [$this->answers($survey, $answers)]);
        $comments = new comments($survey);
        foreach (['q_why', 'q_improve:other'] as $item) {
            $comments->tag($item, $comments->get($item, new filter())['comments'][0]['reference'], ['Pace']);
        }
        $input = $this->answers($survey, ['q_nps' => 4, 'q_why' => 'Too slow'] + $answers);
        $this->assertSame([], $this->attempt($survey, 0, 'submit', [$input], true));
        $this->assertSame([], $comments->get('q_why', new filter())['comments'][0]['tags']);
        $this->assertSame(['Pace'], $comments->get('q_improve:other', new filter())['comments'][0]['tags']);
    }

    /**
     * Texts of few people are hidden, and cannot be tagged.
     */
    public function test_few(): void {
        $survey = $this->create_texts(['anonymity_mode' => 'pseudonymous'], 2);
        $this->submit_all($survey, array_fill(0, 3, ['q_nps' => 9]));
        $comments = new comments($survey);
        $result = $comments->get('q_why', new filter());
        $this->assertSame(['few', []], [$result['status'], $result['comments']]);
        try {
            $comments->tag('q_why', str_repeat('0', 32), ['x']);
            $this->fail();
        } catch (\moodle_exception $e) {
            $this->assertSame('error:nocomment', $e->errorcode);
        }
        $this->expectException(\invalid_parameter_exception::class);
        $comments->get('q_nps', new filter());
    }

    /**
     * Files have an address without the ID of the response.
     */
    public function test_files(): void {
        $survey = $this->create_survey_with_types(['kanonymity_min' => 3, 'anonymity_mode' => 'strict_anonymous']);
        foreach ([0, 1, 2] as $student) {
            $file = $this->upload($survey, $student, "n$student.txt");
            $input = $this->answers($survey, ['q_rank' => ['labs', 'books'], 'q_files' => [$file]]);
            $this->assertSame([], $this->attempt($survey, $student, 'submit', [$input]));
        }
        $comments = new comments($survey);
        $entry = $comments->get('q_files', new filter())['comments'][0];
        $this->assertMatchesRegularExpression('/^n[0-2]\.txt$/', $entry['text']);
        $path = "/mod_academicsurvey/comment/0/q_files/{$entry['reference']}/{$entry['text']}";
        $this->assertStringContainsString($path, $entry['url']);
        $this->assertSame($entry['text'], $comments->file('q_files', $entry['reference'])->get_filename());
        $this->assertNull($comments->file('q_why', $entry['reference']));

        $this->setUser($this->students[0]);
        $args = ['0', 'q_files', $entry['reference'], $entry['text']];
        $this->assertFalse(academicsurvey_pluginfile($this->course, $survey->cm, $survey->context, comments::AREA, $args, false));
        $this->setUser($this->teacher);
        $this->assertFalse(academicsurvey_pluginfile($this->course, $survey->cm, $survey->context, comments::AREA, ['0'], false));
    }
}
