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

namespace mod_academicsurvey\local\export;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use mod_academicsurvey\local\report\comments;
use mod_academicsurvey\local\report\filter;
use mod_academicsurvey\local\survey;
use mod_academicsurvey\local\report\overview;
use mod_academicsurvey\local\report\people;
use mod_academicsurvey\local\answer_input;
use mod_academicsurvey\survey_testcase;

#[CoversClass(tables::class)]
#[CoversClass(table::class)]
#[CoversClass(column::class)]
#[CoversClass(content::class)]
#[CoversClass(values::class)]
#[CoversClass(respondents::class)]
#[CoversClass(response_columns::class)]
/**
 * Tests for the tables of an export.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\export\tables
 * @covers     \mod_academicsurvey\local\export\table
 * @covers     \mod_academicsurvey\local\export\column
 * @covers     \mod_academicsurvey\local\export\content
 * @covers     \mod_academicsurvey\local\export\values
 * @covers     \mod_academicsurvey\local\export\respondents
 * @covers     \mod_academicsurvey\local\export\response_columns
 */
final class tables_test extends survey_testcase {
    /** @var array Answers of somebody who is happy. */
    private const HAPPY = ['q_nps' => 9, 'q_content' => 8, 'q_support' => 7.5, 'q_grid' => ['room' => 'good', 'time' => 'bad']];

    /** @var array Answers of somebody who is not. */
    private const SAD = [
        'q_nps' => 3, 'q_improve' => ['pacing', 'other'], 'q_improve:other' => 'Food', 'q_why' => 'Too fast',
        'q_grid' => ['room' => 'bad', 'time' => 'bad'],
    ];

    /**
     * Rows of the responses, with the names of the columns.
     *
     * @param survey $survey The survey.
     * @param values $mode How options are written.
     * @param filter $filter Which responses to use.
     * @return array[]
     */
    private function rows(survey $survey, values $mode = values::CODES, filter $filter = new filter()): array {
        $table = (new tables($survey, $filter, $mode))->get(content::RESPONSES);
        return array_map(static fn(array $row): array => array_combine($table->header, $row), $table->rows);
    }

    /**
     * List of questions by name of the variable.
     *
     * @param survey $survey The survey.
     * @return array[][]
     */
    private function questions(survey $survey): array {
        $questions = [];
        foreach ((new tables($survey, new filter(), values::CODES))->get(content::QUESTIONS)->rows as $row) {
            $questions[$row[0]][] = array_slice($row, 1);
        }
        return $questions;
    }

    /**
     * With names, every answer is there, next to who gave it.
     */
    public function test_named(): void {
        global $DB;
        $this->setAdminUser();
        $data = $this->getDataGenerator();
        $survey = $this->create_survey(['kanonymity_min' => 1]);
        [$first, $second] = $this->submit_all($survey, [self::HAPPY, self::SAD]);
        $group = $data->create_group(['courseid' => $this->course->id, 'name' => 'Lab & more']);
        $data->create_group_member(['groupid' => $group->id, 'userid' => $second]);

        [$happy, $sad] = $this->rows($survey);
        $this->assertSame(fullname($DB->get_record('user', ['id' => $first])), $happy['NAME']);
        $this->assertSame($DB->get_field('user', 'email', ['id' => $second]), $sad['EMAIL']);
        $this->assertSame([null, 'Lab & more'], [$happy['GROUPS'], $sad['GROUPS']]);
        $this->assertSame([100, 1, 'none'], [$happy['SECONDS'], $happy['VERSION'], $happy['QUALITY']]);
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d$/', $happy['SUBMITTED']);
        $this->assertSame([9.0, 7.5, 15.5], [$happy['q_nps'], $happy['q_support'], $happy['satisfaction_index']]);
        $this->assertSame([null, null, null], [$happy['q_improve.pacing'], $happy['q_why'], $sad['q_content']]);
        $options = [$sad['q_improve.pacing'], $sad['q_improve.grading'], $sad['q_improve.other']];
        $this->assertSame([1, 0, 1], $options);
        $this->assertSame(['Food', 'Too fast', 'bad'], [$sad['q_improve.other.text'], $sad['q_why'], $sad['q_grid.room']]);
        $this->assertSame('moodle', $sad['source']);

        $sad = $this->rows($survey, values::LABELS)[1];
        $this->assertSame('Yes', $sad['What should we improve first?: Weekly pacing']);
        $this->assertSame('Bad', $sad['Rate: Room']);
        $sad = $this->rows($survey, values::BOTH)[1];
        $this->assertSame(['Bad', 'bad'], [$sad['Rate: Room [q_grid.room]'], $sad['q_grid.room']]);
        $this->assertSame('Too fast', $sad['You chose [q_improve]. Why? [q_why]']);
        $this->assertArrayNotHasKey('q_why', $sad);
        $this->assertCount(1, $this->rows($survey, values::CODES, new filter(group: (int) $group->id)));
    }

    /**
     * Ways to set separate groups in a course.
     *
     * @return array[]
     */
    public static function group_modes(): array {
        return ['forced' => [true], 'not forced' => [false]];
    }

    /**
     * Teachers who see only their own groups get only the responses of these.
     *
     * @param bool $isforced Whether the course forces separate groups on its activities.
     * @dataProvider group_modes
     */
    #[DataProvider('group_modes')]
    public function test_separate_groups(bool $isforced): void {
        $data = $this->getDataGenerator();
        $this->separate_groups($isforced);
        $survey = $this->create_survey(['kanonymity_min' => 1]);
        $users = $this->submit_all($survey, [self::HAPPY, self::SAD, self::SAD]);
        $group = $data->create_group(['courseid' => $this->course->id]);
        $this->assertCount(3, $this->rows($survey));
        $tutor = $data->create_and_enrol($this->course, 'teacher');
        $this->setUser($tutor);
        try {
            $this->rows($survey);
            $this->fail('Nobody is in a group.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:fewresponses', $e->errorcode);
        }
        $data->create_group_member(['groupid' => $group->id, 'userid' => $tutor->id]);
        $data->create_group_member(['groupid' => $group->id, 'userid' => $users[1]]);
        $rows = $this->rows($survey);
        $this->assertSame([3.0], array_column($rows, 'q_nps'));
    }

    /**
     * Without names, rows say nothing about the person, and hide rare answers. The order does not show who was first.
     */
    public function test_anonymous(): void {
        foreach (['pseudonymous', 'strict_anonymous'] as $mode) {
            $survey = $this->create_survey(['kanonymity_min' => 3, 'anonymity_mode' => $mode]);
            $rare = ['q_nps' => 9, 'q_content' => 1, 'q_support' => 1, 'q_grid' => ['room' => 'bad', 'time' => 'bad']];
            $this->submit_all($survey, [$rare, ...array_fill(0, 4, self::HAPPY), ...array_fill(0, 3, self::SAD)]);
            $table = (new tables($survey, new filter(), values::CODES))->get(content::RESPONSES);
            $this->assertSame([
                'QUALITY', 'q_nps', 'q_improve.pacing', 'q_improve.grading', 'q_improve.other', 'q_content', 'q_support',
                'q_grid.room', 'q_grid.time', 'source', 'satisfaction_index', 'level',
            ], $table->header, $mode);
            $this->assertStringNotContainsString('Too fast', json_encode($table));
            $sorted = $table->rows;
            usort($sorted, static fn(array $a, array $b): int => strcmp(json_encode($a), json_encode($b)));
            $this->assertSame($sorted, $table->rows);

            // One more person with another answer to the matrix, who would be easy to find.
            $this->submit_all($survey, [['q_grid' => ['room' => 'good', 'time' => 'good']] + $rare]);
            $rows = $this->rows($survey);
            $this->assertCount(9, $rows);
            $this->assertSame(['hidden' => 9], array_count_values(array_column($rows, 'q_grid.time')));
            $this->assertEquals(['good' => 5, 'bad' => 4], array_count_values(array_column($rows, 'q_grid.room')));
            $this->assertArrayNotHasKey('satisfaction_index', $rows[0]);
            $questions = $this->questions($survey);
            $this->assertStringContainsString('Left out', $questions['satisfaction_index'][0][3]);
            $this->assertSame(['hidden', 'Hidden'], array_slice($questions['q_grid.time'][2], 1, 2));
        }
    }

    /**
     * Rare options of a question with several answers become one column, together with those who did not answer.
     */
    public function test_rare_options(): void {
        $survey = $this->create_survey(['kanonymity_min' => 3, 'anonymity_mode' => 'strict_anonymous']);
        $answers = static fn(array $options): array => ['q_nps' => 3, 'q_improve' => $options];
        $this->submit_all($survey, [
            ...array_fill(0, 4, $answers(['pacing'])), ...array_fill(0, 2, $answers(['grading'])), $answers(['other']),
            ['q_nps' => 9],
        ]);
        $rows = $this->rows($survey);
        $this->assertEquals([1 => 4, 0 => 4], array_count_values(array_column($rows, 'q_improve.pacing')));
        $this->assertSame(4, array_sum(array_column($rows, 'q_improve.HIDDEN')));
        $this->assertArrayNotHasKey('q_improve.grading', $rows[0]);
        $this->assertArrayNotHasKey('q_improve.other', $rows[0]);
        $note = $this->questions($survey)['q_improve.HIDDEN'][0][3];
        foreach (['Assignment feedback speed', 'Other', 'No answer'] as $label) {
            $this->assertStringContainsString($label, $note);
        }
    }

    /**
     * Too few people for a table, or for a question.
     */
    public function test_few(): void {
        $survey = $this->create_survey(['kanonymity_min' => 3]);
        $this->submit_all($survey, [self::HAPPY, self::HAPPY, self::HAPPY, self::SAD]);
        $this->assertArrayNotHasKey('q_why', $this->rows($survey)[0]);
        $this->assertStringContainsString('Fewer than 3 people', $this->questions($survey)['q_why'][0][3]);
        $texts = (new tables($survey, new filter(), values::LABELS))->get(content::TEXTS);
        $this->assertSame([], $texts->rows);
        $survey = $this->create_survey(['kanonymity_min' => 3, 'anonymity_mode' => 'strict_anonymous']);
        $this->submit_all($survey, [self::HAPPY, self::HAPPY]);
        $this->expectExceptionMessage(get_string('error:fewresponses', 'mod_academicsurvey', 3));
        $this->rows($survey);
    }

    /**
     * Rows of surveys without names cannot be filtered.
     */
    public function test_anonymous_filter(): void {
        $survey = $this->create_survey(['kanonymity_min' => 3, 'anonymity_mode' => 'strict_anonymous']);
        $this->submit_all($survey, array_fill(0, 4, self::HAPPY));
        $this->expectException(\invalid_parameter_exception::class);
        $this->rows($survey, values::CODES, new filter(quality: filter::GOOD));
    }

    /**
     * Texts come with their tags, but without the person.
     */
    public function test_texts(): void {
        $survey = $this->create_survey(['kanonymity_min' => 1]);
        $this->submit_all($survey, [self::SAD]);
        $comments = new comments($survey);
        $reference = $comments->get('q_why', new filter())['comments'][0]['reference'];
        $comments->tag('q_why', $reference, ['Pace', 'Labs']);
        $table = (new tables($survey, new filter(), values::LABELS))->get(content::TEXTS);
        $this->assertSame(['Variable', 'Question', 'Text or file', 'Tags'], $table->header);
        $this->assertSame([
            ['q_improve.other.text', 'What should we improve first?: Texts for "Other"', 'Food', ''],
            ['q_why', 'You chose [q_improve]. Why?', 'Too fast', 'Pace; Labs'],
        ], $table->rows);
        $this->assertSame('Texts', $table->title);
    }

    /**
     * Rankings, tables, points and files.
     */
    public function test_types(): void {
        $survey = $this->create_survey_with_types(['kanonymity_min' => 1]);
        $answers = [
            'q_rank' => ['labs', 'other'],
            'q_rank:other' => 'Naps',
            'q_jobs' => [
                ['place' => 'Library', 'hours' => '7.5', 'start' => '2026-02-01', 'kind' => 'paid'],
                ['place' => 'Lab', 'kind' => 'unpaid'],
            ],
            'q_spot' => [['x' => 25, 'y' => 50]],
            'q_files' => [$this->upload($survey, 0)],
        ];
        $this->assertSame([], $this->attempt($survey, 0, 'submit', [$this->answers($survey, $answers)]));
        $row = $this->rows($survey)[0];
        $this->assertSame([1.0, null, 2.0, 'Naps'], [
            $row['q_rank.labs'], $row['q_rank.talks'], $row['q_rank.other'], $row['q_rank.other.text'],
        ]);
        $this->assertSame(['Library', 'Lab', 7.5, null], [
            $row['q_jobs.place.1'], $row['q_jobs.place.2'], $row['q_jobs.hours.1'], $row['q_jobs.hours.2'] ?? null,
        ]);
        $this->assertSame([1, 2, '2026-02-01'], [$row['q_jobs.kind.1'], $row['q_jobs.kind.2'], $row['q_jobs.start.1']]);
        $this->assertSame([25.0, 50.0, 'notes.txt'], [$row['q_spot.1.x'], $row['q_spot.1.y'], $row['q_files.1']]);
        $this->assertSame(['Where do you work?: Kind 1', 1, 'Paid', null], $this->questions($survey)['q_jobs.kind.1'][0]);
        $row = $this->rows($survey, values::LABELS)[0];
        $this->assertSame('Unpaid', $row['Where do you work?: Kind 2']);
    }

    /**
     * Without names, a table with rare choices is left out, and texts in it are only in the list of texts.
     */
    public function test_types_anonymous(): void {
        $survey = $this->create_survey_with_types(['kanonymity_min' => 3, 'anonymity_mode' => 'strict_anonymous']);
        $answers = static fn(string $kind): array => [
            'q_rank' => ['labs', 'talks'], 'q_jobs' => [['place' => 'Library', 'hours' => '5', 'kind' => $kind]],
        ];
        $this->submit_all($survey, [$answers('paid'), $answers('paid'), $answers('paid')]);
        $row = $this->rows($survey)[0];
        $this->assertSame([5.0, 1], [$row['q_jobs.hours.1'], $row['q_jobs.kind.1']]);
        $this->assertArrayNotHasKey('q_jobs.place.1', $row);
        $this->submit_all($survey, [$answers('unpaid')]);
        $this->assertArrayNotHasKey('q_jobs.kind.1', $this->rows($survey)[0]);
        $texts = (new tables($survey, new filter(), values::LABELS))->get(content::TEXTS)->rows;
        $this->assertSame(['q_jobs.place', 'Where do you work?: Place', 'Library', ''], $texts[0]);
    }

    /**
     * What the current version does not ask any more is marked.
     */
    public function test_removed(): void {
        $survey = $this->create_survey(['kanonymity_min' => 1]);
        $this->submit_all($survey, [self::HAPPY]);
        $definition = json_decode(file_get_contents(__DIR__ . '/../../fixtures/survey.json'), true);
        unset($definition['pages'][1]['questions'][2]);
        $this->generator->create_version($survey->id(), 'published', $definition);
        $questions = $this->questions(survey::from_cmid((int) $survey->cm->id));
        $this->assertStringContainsString('does not ask this any more', $questions['q_grid.room'][0][3]);
        $this->assertNull($questions['q_nps'][0][3]);
    }

    /**
     * A group that only exists for messages does not make somebody the teacher of its members.
     *
     * @param bool $isforced Whether the course forces separate groups on its activities.
     * @dataProvider group_modes
     */
    #[DataProvider('group_modes')]
    public function test_group_for_messages_only(bool $isforced): void {
        $data = $this->getDataGenerator();
        $this->separate_groups($isforced);
        $survey = $this->create_survey(['kanonymity_min' => 1]);
        [$anna, $ben] = $this->submit_all($survey, [self::HAPPY, self::SAD]);
        $tutor = $data->create_and_enrol($this->course, 'teacher');
        $lab = $data->create_group(['courseid' => $this->course->id, 'name' => 'Lab A & B']);
        $chat = $data->create_group([
            'courseid' => $this->course->id, 'name' => 'Lunch', 'participation' => 0, 'visibility' => GROUPS_VISIBILITY_MEMBERS,
        ]);
        foreach ([[$lab, $tutor->id], [$lab, $anna], [$chat, $tutor->id], [$chat, $anna], [$chat, $ben]] as [$group, $userid]) {
            $data->create_group_member(['groupid' => $group->id, 'userid' => $userid]);
        }
        $this->setUser($tutor);
        $rows = $this->rows($survey);
        $this->assertSame([[9.0, 'Lab A & B']], array_map(static fn(array $row): array => [$row['q_nps'], $row['GROUPS']], $rows));
        $this->assertSame([(int) $lab->id => 'Lab A & B'], (new people($survey))->names(people::GROUP));
        $this->assertFalse((new people($survey))->can_see((int) $tutor->id, $ben));
        $this->expectException(\invalid_parameter_exception::class);
        $this->rows($survey, values::CODES, new filter(group: (int) $chat->id));
    }

    /**
     * Texts with signs that HTML uses arrive as they were written, in all tables and reports.
     */
    public function test_special_signs(): void {
        $survey = $this->create_survey(['kanonymity_min' => 1], false);
        $this->generator->create_version($survey->id(), 'published', ['schemaVersion' => 1, 'pages' => [
            ['id' => 'p1', 'questions' => [
                ['key' => 'q_a', 'type' => 'single_choice', 'label' => 'Is p<0.05 enough for A & B?', 'options' => [
                    ['key' => 'yes', 'label' => 'Yes, if p<0.05'], ['key' => 'no', 'label' => '<b>No</b>'],
                ]],
                ['key' => 'q_b', 'type' => 'long_text', 'label' => 'Why?'],
            ]],
        ]]);
        $survey = survey::from_cmid((int) $survey->cm->id);
        $this->submit_all($survey, [['q_a' => 'yes', 'q_b' => "p<0.05 & n>30\n<b>Ann</b>"]]);
        [$row] = $this->rows($survey, values::LABELS);
        $this->assertSame('Yes, if p<0.05', $row['Is p<0.05 enough for A & B?']);
        $this->assertSame("p<0.05 & n>30\n<b>Ann</b>", $row['Why?']);
        $texts = (new tables($survey, new filter(), values::LABELS))->get(content::TEXTS)->rows;
        $this->assertSame("p<0.05 & n>30\n<b>Ann</b>", $texts[0][2]);
        [$question] = (new overview($survey))->get(new filter())['questions'];
        $this->assertSame('Is p<0.05 enough for A & B?', $question['label']);
        $this->assertSame(['Yes, if p<0.05', '<b>No</b>'], array_column($question['items'][0]['options'], 'label'));
    }

    /**
     * What somebody has only started is in no table, no text and no number.
     */
    public function test_drafts_are_not_results(): void {
        $survey = $this->create_survey(['kanonymity_min' => 1]);
        $this->submit_all($survey, [self::HAPPY]);
        $draft = new answer_input((int) $survey->record->active_version_id, json_encode(self::SAD));
        $this->attempt($survey, 0, 'save', [$draft, 'page_1']);
        $this->assertCount(1, $this->rows($survey));
        $this->assertSame([], (new comments($survey))->all('q_why', new filter()));
        $this->assertSame(1, (new overview($survey))->get(new filter())['total']);
    }
}
