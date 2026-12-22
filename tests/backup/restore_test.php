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

namespace mod_academicsurvey\backup;

use mod_academicsurvey\local\images;
use mod_academicsurvey\local\respondent;
use mod_academicsurvey\local\responses;
use mod_academicsurvey\local\survey;
use mod_academicsurvey\local\uploads;
use mod_academicsurvey\survey_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/../survey_testcase.php');
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/backup/moodle2/backup_plan_builder.class.php');
require_once($CFG->dirroot . '/backup/moodle2/restore_plan_builder.class.php');
require_once($CFG->dirroot . '/mod/academicsurvey/backup/moodle2/backup_academicsurvey_activity_task.class.php');
require_once($CFG->dirroot . '/mod/academicsurvey/backup/moodle2/restore_academicsurvey_activity_task.class.php');

#[CoversClass(\backup_academicsurvey_activity_task::class)]
#[CoversClass(\backup_academicsurvey_activity_structure_step::class)]
#[CoversClass(\restore_academicsurvey_activity_task::class)]
#[CoversClass(\restore_academicsurvey_activity_structure_step::class)]
/**
 * Tests for backup, restore and duplication.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_academicsurvey_activity_task
 * @covers     \backup_academicsurvey_activity_structure_step
 * @covers     \restore_academicsurvey_activity_task
 * @covers     \restore_academicsurvey_activity_structure_step
 */
final class restore_test extends survey_testcase {
    /** @var string Contents of the last academicsurvey.xml. */
    private string $xml = '';

    /**
     * Create a survey with an archived and a published version, a draft, a translation, a quota and responses.
     *
     * @param array $settings Settings.
     * @return survey
     */
    private function prepare(array $settings): survey {
        global $CFG, $DB;
        $survey = $this->create_survey($settings + ['grade' => 7, 'kanonymity_min' => 4, 'timeopen' => 1000000]);
        $this->respond($survey, 1, 'Old');
        $version = $this->generator->create_version($survey->id());
        $this->generator->create_version($survey->id(), 'draft');
        $this->respond($survey, 0, 'New');
        $DB->insert_record('academicsurvey_translations', [
            'version_id' => $version->id, 'lang' => 'de', 'translations_json' => '{"q1":"Frage"}',
        ]);
        $DB->insert_record('academicsurvey_quotas', [
            'academicsurveyid' => $survey->id(), 'quota_key' => 'all', 'label' => 'All', 'rule_json' => 'null', 'target_count' => 9,
            'current_count' => 2, 'action_on_full' => 'close_survey',
        ]);
        $intro = "$CFG->wwwroot/mod/academicsurvey/view.php?id={$survey->cm->id}";
        $DB->set_field('academicsurvey', 'intro', $intro, ['id' => $survey->id()]);
        return survey::from_cmid((int) $survey->cm->id);
    }

    /**
     * Back up the course and restore it as a new one.
     *
     * @param bool $users Whether to include users.
     * @param callable|null $between Runs after the backup and before the restore.
     * @return survey The survey of the new course.
     */
    private function copy_course(bool $users, ?callable $between = null): survey {
        global $USER;
        $this->setAdminUser();
        $mode = $users ? \backup::MODE_GENERAL : \backup::MODE_IMPORT;
        $backup = new \backup_controller(
            \backup::TYPE_1COURSE,
            $this->course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            $mode,
            $USER->id
        );
        $id = $backup->get_backupid();
        $backup->execute_plan();
        $results = $backup->get_results();
        $backup->destroy();
        $path = make_backup_temp_directory($id);
        if (isset($results['backup_destination'])) {
            $results['backup_destination']->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), $path);
        }
        $this->xml = file_get_contents(glob("$path/activities/academicsurvey_*/academicsurvey.xml")[0]);
        if ($between) {
            $between();
        }

        $newid = \restore_dbops::create_new_course('Copy', 'copy', $this->course->category);
        $target = \backup::TARGET_NEW_COURSE;
        $restore = new \restore_controller($id, $newid, \backup::INTERACTIVE_NO, $mode, $USER->id, $target);
        $this->assertTrue($restore->execute_precheck());
        $restore->execute_plan();
        $restore->destroy();
        $cms = get_fast_modinfo($newid)->get_instances_of('academicsurvey');
        return survey::from_cmid((int) reset($cms)->id);
    }

    /**
     * With users, everything is restored and belongs together again.
     */
    public function test_with_users(): void {
        global $DB;
        $survey = $this->prepare([]);
        $copy = $this->copy_course(true);

        foreach (['name', 'anonymity_mode', 'grade', 'kanonymity_min', 'allow_multiple', 'timeclose'] as $field) {
            $this->assertSame($survey->record->$field, $copy->record->$field, $field);
        }
        $this->assertSame($copy->cm->url->out(false), $copy->record->intro);

        $conditions = ['academicsurveyid' => $copy->id()];
        $versions = $DB->get_records('academicsurvey_versions', $conditions, 'version_num');
        $this->assertSame(['archived', 'published', 'draft'], array_column($versions, 'status'));
        $this->assertEquals($this->teacher->id, reset($versions)->created_by);
        $active = $versions[$copy->record->active_version_id];
        $this->assertSame('published', $active->status);
        $this->assertTrue($DB->record_exists('academicsurvey_translations', ['version_id' => $active->id, 'lang' => 'de']));
        $this->assertEquals(2, $DB->get_field('academicsurvey_quotas', 'current_count', $conditions));

        $mine = responses::of_user($copy->record, (int) $this->students[0]->id);
        $this->assertCount(1, $mine);
        $response = reset($mine);
        $this->assertSame('{"q1":"New"}', $response->answers_json);
        $this->assertEquals($active->id, $response->version_id);
        $answer = $DB->get_record('academicsurvey_ans_items', ['response_id' => $response->id], '*', MUST_EXIST);
        $this->assertSame('New', $answer->text_val);
        $this->assertEquals([$copy->id(), $copy->record->course], [$answer->academicsurveyid, $answer->course_id]);
        $this->assertSame(1, responses::submissions($copy->id(), (int) $this->students[1]->id));
    }

    /**
     * Images are always copied, files of respondents only with them. Without names they belong to nobody in the copy as well.
     */
    public function test_files(): void {
        global $DB;
        $survey = $this->create_survey_with_types(['anonymity_mode' => 'pseudonymous']);
        $entry = $this->upload($survey, 0);
        $input = $this->answers($survey, ['q_rank' => ['labs', 'books'], 'q_files' => [$entry]]);
        $this->assertSame([], $this->attempt($survey, 0, 'submit', [$input]));
        $this->upload($survey, 1, 'waiting.txt');

        $copy = $this->copy_course(true);
        $image = array_values(images::names($this->published_questions($copy)))[0];
        $this->assertTrue((new images($copy))->exists($image));
        $id = $DB->get_field('academicsurvey_responses', 'id', ['academicsurveyid' => $copy->id()]);
        [$token, $name] = explode('/', $entry);
        $place = [$copy->context->id, 'mod_academicsurvey', uploads::STORED, $id, "/$token/", $name];
        $file = get_file_storage()->get_file(...$place);
        $this->assertSame('Notes', $file->get_content());
        $this->assertNull($file->get_userid());
        $this->assertSame([], $this->files($copy, uploads::WAITING));
    }

    /**
     * Without users, only the images come along.
     */
    public function test_files_without_users(): void {
        $survey = $this->create_survey_with_types();
        $input = $this->answers($survey, ['q_rank' => ['labs', 'books'], 'q_files' => [$this->upload($survey, 0)]]);
        $this->assertSame([], $this->attempt($survey, 0, 'submit', [$input]));
        $copy = $this->copy_course(false);
        $image = array_values(images::names($this->published_questions($copy)))[0];
        $this->assertTrue((new images($copy))->exists($image));
        $this->assertSame([], $this->files($copy, uploads::STORED));
    }

    /**
     * Pseudonyms work in the copy, so people can still be found.
     */
    public function test_pseudonyms(): void {
        global $DB;
        $survey = $this->prepare(['anonymity_mode' => 'pseudonymous']);
        $this->respond($survey, 2, 'Draft', responses::IN_PROGRESS);
        $copy = $this->copy_course(true);
        $student = (int) $this->students[0]->id;
        $mine = responses::of_user($copy->record, $student);
        $this->assertSame(['{"q1":"New"}'], array_column($mine, 'answers_json'));
        $this->assertSame([respondent::hash($student, $copy->id(), null)], array_column($mine, 'respondent_hash'));
        $this->assertEquals([0], array_column($mine, 'userid'));
        $this->assertSame(2, $DB->count_records('academicsurvey_responses', ['academicsurveyid' => $copy->id()]));
    }

    /**
     * Pseudonyms of another site, which has another secret, are removed.
     */
    public function test_pseudonyms_of_another_site(): void {
        global $DB;
        $this->prepare(['anonymity_mode' => 'pseudonymous', 'panel_uuid' => 'new']);
        $copy = $this->copy_course(true, function (): void {
            set_config('respondentsecret', str_repeat('0', 64), 'mod_academicsurvey');
        });
        $hashes = $DB->get_fieldset('academicsurvey_responses', 'respondent_hash', ['academicsurveyid' => $copy->id()]);
        $this->assertSame([null, null], $hashes);
        $this->assertSame(1, responses::submissions($copy->id(), (int) $this->students[0]->id));
    }

    /**
     * The file of an anonymous survey does not show in which order people took part.
     */
    public function test_strict_file(): void {
        $survey = $this->prepare(['anonymity_mode' => 'strict_anonymous']);
        $copy = $this->copy_course(true);
        $document = new \SimpleXMLElement($this->xml);
        $participants = $document->academicsurvey->participants->participant;
        $userids = [];
        foreach ($participants as $participant) {
            $this->assertCount(0, $participant->attributes());
            $userids[] = (int) $participant->userid;
        }
        // The second student answered first.
        $this->assertSame([(int) $this->students[0]->id, (int) $this->students[1]->id], $userids);
        foreach ($document->academicsurvey->responses->response as $response) {
            $this->assertSame('0', (string) $response->userid);
            $this->assertSame('$@NULL@$', (string) $response->respondent_hash);
        }
        $this->assertSame([], responses::of_user($copy->record, (int) $this->students[0]->id));
        $this->assertSame($survey->record->anonymity_mode, $copy->record->anonymity_mode);
    }

    /**
     * Without users, only the settings and the current questions are restored.
     */
    public function test_without_users(): void {
        global $DB;
        $this->prepare(['panel_uuid' => 'new', 'anonymity_mode' => 'pseudonymous']);
        $copy = $this->copy_course(false);
        $conditions = ['academicsurveyid' => $copy->id()];
        $statuses = array_column($DB->get_records('academicsurvey_versions', $conditions, 'version_num'), 'status');
        $this->assertSame(['published', 'draft'], $statuses);
        $this->assertGreaterThan(0, $copy->record->active_version_id);
        $this->assertEquals(0, $DB->get_field('academicsurvey_quotas', 'current_count', $conditions));
        $this->assertFalse(responses::exist($copy->id()));
    }

    /**
     * Responses of people who are not restored are left out with their answers.
     */
    public function test_missing_user(): void {
        global $DB;
        $survey = $this->prepare([]);
        // An ID that belongs to nobody, as after an incomplete deletion.
        $DB->set_field('academicsurvey_responses', 'userid', 999999, ['userid' => $this->students[0]->id]);
        $DB->set_field('academicsurvey_participants', 'userid', 999999, ['userid' => $this->students[0]->id]);
        $copy = $this->copy_course(true);
        $conditions = ['academicsurveyid' => $copy->id()];
        $this->assertSame(['Old'], $DB->get_fieldset('academicsurvey_ans_items', 'text_val', $conditions));
        $this->assertSame(1, $DB->count_records('academicsurvey_responses', $conditions));
        $this->assertSame(1, $DB->count_records('academicsurvey_participants', $conditions));
        $this->assertNotEquals($survey->id(), $copy->id());
    }

    /**
     * A duplicate has the questions, but no responses.
     */
    public function test_duplicate(): void {
        $survey = $this->prepare([]);
        $this->setAdminUser();
        $actions = \core_courseformat\formatactions::cm($survey->cm->get_course());
        // The global function is deprecated since Moodle 5.2, its replacement is new there.
        $cm = method_exists($actions, 'duplicate')
            ? $actions->duplicate((int) $survey->cm->id)
            : duplicate_module($survey->cm->get_course(), $survey->cm);
        $copy = survey::from_cmid((int) $cm->id);
        $this->assertGreaterThan(0, $copy->record->active_version_id);
        $this->assertFalse(responses::exist($copy->id()));
    }

    /**
     * Links are encoded.
     */
    public function test_links(): void {
        global $CFG;
        $base = $CFG->wwwroot . '/mod/academicsurvey/';
        $this->assertSame(
            '$@ACADEMICSURVEYVIEWBYID*5@$ $@ACADEMICSURVEYINDEX*7@$',
            \backup_academicsurvey_activity_task::encode_content_links("{$base}view.php?id=5 {$base}index.php?id=7")
        );
        $this->assertSame([], \restore_academicsurvey_activity_task::define_restore_log_rules());
    }
}
