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

namespace mod_academicsurvey\event;

use mod_academicsurvey\local\export\content;
use mod_academicsurvey\local\export\format;
use mod_academicsurvey\survey_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../survey_testcase.php');

#[CoversClass(course_module_viewed::class)]
#[CoversClass(course_module_instance_list_viewed::class)]
#[CoversClass(response_submitted::class)]
#[CoversClass(report_exported::class)]
#[CoversClass(report_viewed::class)]
#[CoversClass(template_created::class)]
#[CoversClass(template_deleted::class)]
#[CoversClass(template_event::class)]
#[CoversClass(template_report_viewed::class)]
#[CoversClass(template_updated::class)]
#[CoversClass(translation_updated::class)]
#[CoversClass(version_published::class)]
/**
 * Tests for the events.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\event\course_module_viewed
 * @covers     \mod_academicsurvey\event\course_module_instance_list_viewed
 * @covers     \mod_academicsurvey\event\response_submitted
 * @covers     \mod_academicsurvey\event\report_exported
 * @covers     \mod_academicsurvey\event\report_viewed
 * @covers     \mod_academicsurvey\event\template_created
 * @covers     \mod_academicsurvey\event\template_deleted
 * @covers     \mod_academicsurvey\event\template_event
 * @covers     \mod_academicsurvey\event\template_report_viewed
 * @covers     \mod_academicsurvey\event\template_updated
 * @covers     \mod_academicsurvey\event\translation_updated
 * @covers     \mod_academicsurvey\event\version_published
 */
final class events_test extends survey_testcase {
    /**
     * Trigger an event and return it as observers see it.
     *
     * @param \core\event\base $event The event.
     * @return \core\event\base
     */
    private function trigger(\core\event\base $event): \core\event\base {
        $sink = $this->redirectEvents();
        $event->trigger();
        $events = $sink->get_events();
        $sink->close();
        $this->assertCount(1, $events);
        $this->assertDebuggingNotCalled();
        return $events[0];
    }

    /**
     * Only surveys with names say which response was submitted.
     */
    public function test_response_submitted(): void {
        $userid = (int) $this->students[0]->id;
        foreach (['identified' => 77, 'pseudonymous' => null, 'strict_anonymous' => null] as $mode => $expected) {
            $survey = $this->create_survey(['anonymity_mode' => $mode]);
            $event = $this->trigger(response_submitted::create_for($survey, $userid, 77));
            $this->assertEquals([$survey->id(), $userid], [$event->objectid, $event->userid]);
            $this->assertSame($expected, $event->other['responseid'] ?? null, $mode);
            $this->assertStringNotContainsString('77', json_encode($expected ? [] : $event->get_data()['other']));
        }
        $this->assertNotEmpty(response_submitted::get_name());
        $this->assertStringContainsString("'$userid'", $event->get_description());
        $this->assertStringContainsString('/mod/academicsurvey/view.php', $event->get_url()->out(false));
        $this->assertArrayHasKey('responseid', response_submitted::get_other_mapping());
        $this->assertSame('academicsurvey', response_submitted::get_objectid_mapping()['restore']);
    }

    /**
     * Publishing names the version.
     */
    public function test_version_published(): void {
        $survey = $this->create_survey();
        $id = $survey->record->active_version_id;
        $event = $this->trigger(version_published::create(['context' => $survey->context, 'objectid' => $id]));
        $this->assertStringContainsString("'$id'", $event->get_description());
        $this->assertNotEmpty(version_published::get_name());
        $this->assertStringContainsString('/mod/academicsurvey/view.php', $event->get_url()->out(false));
        $this->assertSame('academicsurvey_version', version_published::get_objectid_mapping()['restore']);
    }

    /**
     * Downloads are logged, with what was in the file.
     */
    public function test_report_exported(): void {
        $survey = $this->create_survey();
        $event = $this->trigger(report_exported::create_for($survey, format::CSV, content::TEXTS));
        $this->assertSame(['format' => 'csv', 'content' => 'texts'], $event->other);
        $this->assertStringContainsString("'texts'", $event->get_description());
        $this->assertStringContainsString('/mod/academicsurvey/report.php', $event->get_url()->out(false));
        $this->assertNotEmpty(report_exported::get_name());
        $this->assertSame('academicsurvey', report_exported::get_objectid_mapping()['restore']);
        $this->assertFalse(report_exported::get_other_mapping());
        $event = $this->trigger(report_exported::create_for($survey, format::PDF, content::RESPONSES));
        $this->assertSame('all', $event->other['content']);
    }

    /**
     * Views are logged.
     */
    public function test_views(): void {
        $survey = $this->create_survey();
        $viewed = course_module_viewed::create(['context' => $survey->context, 'objectid' => $survey->id()]);
        $this->assertSame('r', $this->trigger($viewed)->crud);
        $this->assertSame('academicsurvey', course_module_viewed::get_objectid_mapping()['db']);
        $report = $this->trigger(report_viewed::create(['context' => $survey->context, 'objectid' => $survey->id()]));
        $this->assertSame('r', $report->crud);
        $this->assertStringContainsString("'" . $survey->cm->id . "'", $report->get_description());
        $this->assertStringContainsString('/mod/academicsurvey/report.php', $report->get_url()->out(false));
        $this->assertNotEmpty(report_viewed::get_name());
        $this->assertSame('academicsurvey', report_viewed::get_objectid_mapping()['restore']);
        $context = \context_course::instance($this->course->id);
        $list = $this->trigger(course_module_instance_list_viewed::create(['context' => $context]));
        $this->assertEquals($this->course->id, $list->courseid);
    }

    /**
     * Changes of templates are logged, and who looks at results of all courses.
     */
    public function test_templates(): void {
        $data = ['context' => \context_system::instance(), 'objectid' => 7];
        $classes = [template_created::class, template_updated::class, template_deleted::class, template_report_viewed::class];
        foreach ($classes as $class) {
            $event = $this->trigger($class::create($data));
            $this->assertNotEmpty($class::get_name());
            $this->assertStringContainsString("'7'", $event->get_description());
            $this->assertStringContainsString('/mod/academicsurvey/template', $event->get_url()->out(false));
        }
        $this->assertSame('r', $event->crud);
    }

    /**
     * Changes of translations name the language.
     */
    public function test_translation_updated(): void {
        $data = ['context' => $this->create_survey()->context, 'objectid' => 7, 'other' => ['lang' => 'de']];
        $event = $this->trigger(translation_updated::create($data));
        $this->assertNotEmpty(translation_updated::get_name());
        $this->assertStringContainsString("'de'", $event->get_description());
        $this->assertStringContainsString('/mod/academicsurvey/translate.php', $event->get_url()->out(false));
        $this->assertFalse(translation_updated::get_other_mapping());
    }
}
