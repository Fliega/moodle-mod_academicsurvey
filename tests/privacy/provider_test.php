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

namespace mod_academicsurvey\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_academicsurvey\local\responses;
use mod_academicsurvey\survey_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../survey_testcase.php');

#[CoversClass(provider::class)]
#[CoversClass(responses::class)]
/**
 * Tests for the privacy provider.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\privacy\provider
 * @covers     \mod_academicsurvey\local\responses
 */
final class provider_test extends survey_testcase {
    /**
     * Contexts with data of a student.
     *
     * @param int $student Index of the student.
     * @return int[]
     */
    private function contexts(int $student): array {
        $list = provider::get_contexts_for_userid((int) $this->students[$student]->id);
        return array_map('intval', $list->get_contextids());
    }

    /**
     * People with data in a context.
     *
     * @param \context $context Context.
     * @return int[]
     */
    private function users(\context $context): array {
        $list = new userlist($context, 'mod_academicsurvey');
        provider::get_users_in_context($list);
        return array_map('intval', $list->get_userids());
    }

    /**
     * Every described field has a text and exists.
     */
    public function test_metadata(): void {
        global $DB;
        $items = provider::get_metadata(new collection('mod_academicsurvey'))->get_collection();
        $this->assertCount(9, $items);
        foreach ($items as $item) {
            foreach ([$item->get_summary(), ...array_values($item->get_privacy_fields())] as $string) {
                $this->assertTrue(get_string_manager()->string_exists($string, 'mod_academicsurvey'), $string);
            }
            if ($item instanceof \core_privacy\local\metadata\types\database_table) {
                $columns = array_keys($DB->get_columns($item->get_name()));
                $this->assertSame([], array_diff(array_keys($item->get_privacy_fields()), $columns));
            }
        }
    }

    /**
     * People are found in every mode, and in surveys with pseudonyms even if they have not submitted yet.
     */
    public function test_discovery(): void {
        foreach (['identified', 'pseudonymous', 'strict_anonymous'] as $mode) {
            $survey = $this->create_survey(['anonymity_mode' => $mode]);
            $this->respond($survey, 0);
            $this->assertContains((int) $survey->context->id, $this->contexts(0), $mode);
            $this->assertNotContains((int) $survey->context->id, $this->contexts(1), $mode);
            $expected = [(int) $this->students[0]->id, (int) $this->teacher->id];
            $this->assertEqualsCanonicalizing($expected, $this->users($survey->context), $mode);
            if ($mode !== 'strict_anonymous') {
                $this->respond($survey, 1, 'Draft', responses::IN_PROGRESS);
                $this->assertContains((int) $survey->context->id, $this->contexts(1), $mode);
                $this->assertContains((int) $this->students[1]->id, $this->users($survey->context), $mode);
            }
        }
        $this->assertSame([], $this->contexts(2));
        $this->assertSame([], $this->users(\context_course::instance($this->course->id)));
    }

    /**
     * Answers are exported if they can be found. Otherwise only the participation is.
     */
    public function test_export(): void {
        $user = $this->students[0];
        foreach (['identified' => ['Good'], 'pseudonymous' => ['Good'], 'strict_anonymous' => []] as $mode => $expected) {
            $survey = $this->create_survey(['anonymity_mode' => $mode]);
            $this->respond($survey, 0, 'Good');
            $this->respond($survey, 1, 'Bad');
            provider::export_user_data(new approved_contextlist($user, 'mod_academicsurvey', [$survey->context->id]));
            $data = writer::with_context($survey->context)->get_data([]);
            $this->assertSame(1, $data->submissions, $mode);
            $this->assertSame($expected, array_column(array_column($data->responses, 'answers'), 'q1'), $mode);
            $this->assertSame([], $data->versions);
        }
        provider::export_user_data(new approved_contextlist($this->teacher, 'mod_academicsurvey', [$survey->context->id]));
        $this->assertSame(1, writer::with_context($survey->context)->get_data([])->versions[0]['version']);
    }

    /**
     * Files of a person are exported, those of others are not.
     */
    public function test_export_files(): void {
        $survey = $this->create_survey_with_types();
        foreach ([0, 1] as $student) {
            $files = [$this->upload($survey, $student, "$student.txt")];
            $input = $this->answers($survey, ['q_rank' => ['labs', 'books'], 'q_files' => $files]);
            $this->assertSame([], $this->attempt($survey, $student, 'submit', [$input]));
        }
        $list = new approved_contextlist($this->students[0], 'mod_academicsurvey', [$survey->context->id]);
        provider::export_user_data($list);
        $files = writer::with_context($survey->context)->get_files([]);
        $this->assertSame(['0.txt'], array_values(array_map(fn(\stored_file $file): string => $file->get_filename(), $files)));
    }

    /**
     * Deleting one person keeps the others. Anonymous responses stay, because nobody knows whose they are.
     */
    public function test_delete_one(): void {
        global $DB;
        foreach (['identified' => 1, 'pseudonymous' => 1, 'strict_anonymous' => 2] as $mode => $left) {
            $survey = $this->create_survey(['anonymity_mode' => $mode]);
            $this->respond($survey, 0);
            $this->respond($survey, 1);
            $list = new approved_contextlist($this->students[0], 'mod_academicsurvey', [$survey->context->id]);
            provider::delete_data_for_user($list);
            $conditions = ['academicsurveyid' => $survey->id()];
            $this->assertSame($left, $DB->count_records('academicsurvey_responses', $conditions), $mode);
            $this->assertSame($left, $DB->count_records('academicsurvey_ans_items', $conditions), $mode);
            $participants = $DB->get_fieldset('academicsurvey_participants', 'userid', $conditions);
            $this->assertEquals([$this->students[1]->id], $participants, $mode);
        }
    }

    /**
     * Several people, among them the author of the questions, are deleted. The questions stay.
     */
    public function test_delete_several(): void {
        global $DB;
        $survey = $this->create_survey();
        $this->respond($survey, 0);
        $this->respond($survey, 1);
        $users = [(int) $this->students[0]->id, (int) $this->teacher->id];
        provider::delete_data_for_users(new approved_userlist($survey->context, 'mod_academicsurvey', $users));
        $this->assertSame(1, $DB->count_records('academicsurvey_responses'));
        $this->assertEquals([0], $DB->get_fieldset('academicsurvey_versions', 'created_by'));
    }

    /**
     * Deleting everybody leaves the questions.
     */
    public function test_delete_all(): void {
        global $DB;
        $survey = $this->create_survey();
        $other = $this->create_survey();
        $this->respond($survey, 0);
        $this->respond($other, 0);
        provider::delete_data_for_all_users_in_context($survey->context);
        $this->assertFalse(responses::exist($survey->id()));
        $this->assertTrue(responses::exist($other->id()));
        $this->assertSame(2, $DB->count_records('academicsurvey_versions'));
        provider::delete_data_for_all_users_in_context(\context_course::instance($this->course->id));
        $this->assertTrue(responses::exist($other->id()));
    }

    /**
     * Templates belong to the site. They lose their owner, but are not deleted.
     */
    public function test_templates(): void {
        global $DB;
        $system = \context_system::instance();
        foreach ([$this->teacher, $this->students[0], $this->students[1]] as $user) {
            $DB->insert_record('academicsurvey_templates', [
                'uuid' => \core\uuid::generate(), 'title' => 'By ' . $user->id, 'category' => 'Research', 'schema_json' => '{}',
                'owner_userid' => $user->id,
            ]);
        }
        $this->assertSame([(int) $system->id], $this->contexts(0));
        $this->assertCount(3, $this->users($system));

        $list = new approved_contextlist($this->students[0], 'mod_academicsurvey', [$system->id]);
        provider::export_user_data($list);
        $path = [get_string('modulenameplural', 'mod_academicsurvey'), get_string('templates', 'mod_academicsurvey')];
        $titles = array_column(writer::with_context($system)->get_data($path)->templates, 'title');
        $this->assertSame(['By ' . $this->students[0]->id], $titles);

        provider::delete_data_for_user($list);
        $this->assertSame(1, $DB->count_records('academicsurvey_templates', ['owner_userid' => 0]));
        provider::delete_data_for_all_users_in_context($system);
        $this->assertSame(3, $DB->count_records('academicsurvey_templates', ['owner_userid' => 0]));
    }
}
