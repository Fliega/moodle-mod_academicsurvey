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

use mod_academicsurvey\event\template_created;
use mod_academicsurvey\event\template_deleted;
use mod_academicsurvey\event\template_updated;
use mod_academicsurvey\survey_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../survey_testcase.php');

#[CoversClass(\mod_academicsurvey\local\template_bank::class)]
#[CoversClass(\mod_academicsurvey\local\images::class)]
#[CoversClass(\mod_academicsurvey\local\builder::class)]
#[CoversClass(\mod_academicsurvey\event\template_event::class)]
#[CoversClass(\mod_academicsurvey\event\template_created::class)]
#[CoversClass(\mod_academicsurvey\event\template_updated::class)]
#[CoversClass(\mod_academicsurvey\event\template_deleted::class)]
/**
 * Tests for templates.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\template_bank
 * @covers     \mod_academicsurvey\local\images
 * @covers     \mod_academicsurvey\local\builder
 * @covers     \mod_academicsurvey\event\template_event
 * @covers     \mod_academicsurvey\event\template_created
 * @covers     \mod_academicsurvey\event\template_updated
 * @covers     \mod_academicsurvey\event\template_deleted
 */
final class template_bank_test extends survey_testcase {
    /**
     * Expect an error.
     *
     * @param string $code Code of the error.
     * @param \Closure $action What fails.
     */
    private function assert_error(string $code, \Closure $action): void {
        try {
            $action();
            $this->fail("There has to be an error: $code");
        } catch (\moodle_exception $exception) {
            $this->assertSame($code, $exception->errorcode);
        }
    }

    /**
     * A template takes questions, images and translations along, and so does a survey that starts from it.
     */
    public function test_journey(): void {
        global $DB;
        $sink = $this->redirectEvents();
        $survey = $this->create_survey_with_types();
        $version = (new builder($survey))->version();
        $all = ['de' => ['page.p.title' => ['source' => 'A', 'text' => 'B']]];
        translations::replace((int) $version->id, $all);
        $data = (object) ['title' => ' End of term ', 'category' => 'Courses', 'is_locked' => 0];
        $id = template_bank::create($survey, $data, (int) $this->teacher->id);
        $template = template_bank::get(['id' => $id]);
        $this->assertSame(['End of term', 'Courses', '0'], [$template->title, $template->category, (string) $template->is_locked]);
        $this->assertSame($version->schema_json, $template->schema_json);

        $target = $this->create_survey([], false);
        $this->assertTrue(template_bank::is_possible($target));
        template_bank::apply($template, $target, (int) $this->teacher->id);
        $draft = (new builder($target))->version();
        $this->assertSame(['draft', $version->schema_json], [$draft->status, $draft->schema_json]);
        $this->assertSame($all, translations::of_version((int) $draft->id));
        $names = images::names($this->published_questions($survey));
        $this->assertNotEmpty($names);
        foreach ($names as $name) {
            $this->assertTrue((new images($target))->exists($name));
        }
        $this->assertSame($template->uuid, $DB->get_field('academicsurvey', 'template_uuid', ['id' => $target->id()]));
        $this->assertEquals(1, template_bank::all()[$id]->surveys);

        // Used templates stay, others leave nothing behind.
        $this->assert_error('error:templateused', fn() => template_bank::delete($template, (int) $this->teacher->id));
        $this->delete_activity($target);
        template_bank::delete($template, (int) $this->teacher->id);
        $this->assertSame([], template_bank::all());
        $files = get_file_storage()->get_area_files(SYSCONTEXTID, 'mod_academicsurvey', template_bank::AREA);
        $this->assertSame([], $files);
        $names = array_map(get_class(...), $sink->get_events());
        $this->assertContains(template_created::class, $names);
        $this->assertContains(template_deleted::class, $names);
    }

    /**
     * Only finished questions make a template.
     */
    public function test_problems(): void {
        $data = (object) ['title' => 'T'];
        $survey = $this->create_survey([], false);
        $this->assert_error('error:templateproblems', fn() => template_bank::create($survey, $data, 2));
        $questions = [['key' => 'a', 'type' => 'single_choice', 'label' => 'A', 'options' => []]];
        $this->generator->create_version($survey->id(), 'draft', [
            'schemaVersion' => 1, 'pages' => [['id' => 'p', 'questions' => $questions]],
        ]);
        $this->assert_error('error:templateproblems', fn() => template_bank::create($survey, $data, 2));
    }

    /**
     * Surveys with published questions cannot change to a template, and the privacy mode has to fit.
     */
    public function test_apply_errors(): void {
        $template = $this->create_template([], ['schemaVersion' => 1, 'pages' => [['id' => 'p', 'questions' => [
            ['key' => 'a', 'type' => 'short_text', 'label' => 'Hello {{user.fullname}}'],
        ]]]]);
        $published = $this->create_survey();
        $this->assertFalse(template_bank::is_possible($published));
        $this->assert_error('error:templatelate', fn() => template_bank::apply($template, $published, 2));
        $strict = $this->create_survey(['anonymity_mode' => 'strict_anonymous'], false);
        $this->assert_error('error:templatemode', fn() => template_bank::apply($template, $strict, 2));
        $this->assertNull(survey::from_cmid((int) $strict->cm->id)->record->template_uuid);
    }

    /**
     * Title and category can always change. Locking is only possible before surveys use the template.
     */
    public function test_update(): void {
        $sink = $this->redirectEvents();
        $template = $this->create_template();
        template_bank::apply($template, $this->create_survey([], false), (int) $this->teacher->id);
        $data = (object) ['title' => 'New', 'category' => 'Other'];
        template_bank::update($template, $data, (int) $this->teacher->id);
        $this->assertSame('New', template_bank::get(['id' => $template->id])->title);
        $this->assertContains(template_updated::class, array_map(get_class(...), $sink->get_events()));
        $data->is_locked = 1;
        $this->assert_error('error:templatelock', fn() => template_bank::update($template, $data, 2));

        $locked = $this->create_template(['is_locked' => 1]);
        $this->assertNotEmpty(template_bank::lock($locked->uuid)->keys());
        template_bank::apply($locked, $this->create_survey([], false), (int) $this->teacher->id);
        template_bank::update($locked, (object) ['title' => 'Open'], (int) $this->teacher->id);
        $this->assertSame([], template_bank::lock($locked->uuid)->keys());
    }
}
