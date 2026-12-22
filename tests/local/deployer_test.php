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

use core_external\external_api;
use mod_academicsurvey\form\deploy_form;
use mod_academicsurvey\survey_testcase;
use mod_academicsurvey\task\deploy_template;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../survey_testcase.php');

#[CoversClass(\mod_academicsurvey\local\deployer::class)]
#[CoversClass(\mod_academicsurvey\local\deployment::class)]
#[CoversClass(\mod_academicsurvey\task\deploy_template::class)]
#[CoversClass(\mod_academicsurvey\external\bulk_deploy::class)]
#[CoversClass(\mod_academicsurvey\form\deploy_form::class)]
/**
 * Tests for making surveys in many courses.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\deployer
 * @covers     \mod_academicsurvey\local\deployment
 * @covers     \mod_academicsurvey\task\deploy_template
 * @covers     \mod_academicsurvey\external\bulk_deploy
 * @covers     \mod_academicsurvey\form\deploy_form
 */
final class deployer_test extends survey_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->setAdminUser();
    }

    /**
     * Create a template that every privacy mode can use.
     *
     * @param string $label Text of its question.
     * @return \stdClass Record.
     */
    private function create_short_template(string $label = 'How was it?'): \stdClass {
        $questions = [['key' => 'a', 'type' => 'short_text', 'label' => $label]];
        return $this->create_template([], ['schemaVersion' => 1, 'pages' => [['id' => 'p', 'questions' => $questions]]]);
    }

    /**
     * Make the surveys and return the one of a course.
     *
     * @param int $courseid Course.
     * @return \stdClass[] Records of the surveys of the course.
     */
    private function run_tasks(int $courseid): array {
        global $DB;
        $this->runAdhocTasks(deploy_template::class);
        return array_values($DB->get_records('academicsurvey', ['course' => $courseid], 'id'));
    }

    /**
     * Each course gets its survey, unless it has one or the person may not add any.
     */
    public function test_queue(): void {
        global $USER;
        $template = $this->create_short_template();
        $courses = [
            $this->getDataGenerator()->create_course(), $this->getDataGenerator()->create_course(),
        ];
        $ids = array_map(static fn(\stdClass $course): int => (int) $course->id, $courses);
        $deployment = new deployment((int) $template->id, 'Evaluation', 'strict_anonymous', 4, 100, 200, false);
        $result = deployer::queue($deployment, [$ids[0], $ids[0], SITEID, 999999], (int) $USER->id);
        $this->assertSame([$ids[0] => 'queued', SITEID => 'forbidden', 999999 => 'forbidden'], $result);
        deployer::queue($deployment, [$ids[0]], (int) $USER->id);
        $this->assertSame(1, deployer::waiting((int) $template->id));
        $this->assertSame(0, deployer::waiting(0));

        $surveys = $this->run_tasks($ids[0]);
        $this->assertCount(1, $surveys);
        $survey = $surveys[0];
        $this->assertSame(['Evaluation', 'strict_anonymous', $template->uuid, null], [
            $survey->name, $survey->anonymity_mode, $survey->template_uuid, $survey->panel_uuid,
        ]);
        $this->assertEquals([4, 100, 200], [$survey->kanonymity_min, $survey->timeopen, $survey->timeclose]);
        $this->assertGreaterThan(0, $survey->active_version_id);
        $cm = get_coursemodule_from_instance('academicsurvey', $survey->id);
        $this->assertEquals(0, $cm->visible);
        $this->assertSame(0, deployer::waiting((int) $template->id));

        $this->assertSame('exists', deployer::queue($deployment, [$ids[0]], (int) $USER->id)[$ids[0]]);
        $teacher = $this->getDataGenerator()->create_and_enrol($courses[1], 'editingteacher');
        $result = deployer::queue($deployment, $ids, (int) $teacher->id);
        $this->assertSame([$ids[0] => 'forbidden', $ids[1] => 'queued'], $result);
        // Whoever has lost the right by then does not add surveys.
        role_unassign_all(['userid' => $teacher->id]);
        $this->assertSame([], $this->run_tasks($ids[1]));
    }

    /**
     * Later surveys of a course can be linked to the ones before.
     */
    public function test_linked(): void {
        global $USER;
        $template = $this->create_short_template();
        $id = (int) $this->getDataGenerator()->create_course()->id;
        $args = ['templateid' => (int) $template->id, 'name' => 'E', 'mode' => 'pseudonymous', 'linked' => true, 'again' => true];
        foreach (['A', 'B'] as $name) {
            deployer::queue(new deployment(...['name' => $name] + $args), [$id], (int) $USER->id);
            $surveys = $this->run_tasks($id);
        }
        deployer::queue(new deployment(...['mode' => 'identified'] + $args), [$id], (int) $USER->id);
        $surveys = $this->run_tasks($id);
        $this->assertCount(3, $surveys);
        $this->assertNotEmpty($surveys[0]->panel_uuid);
        $this->assertSame($surveys[0]->panel_uuid, $surveys[1]->panel_uuid);
        $this->assertNotSame($surveys[0]->panel_uuid, $surveys[2]->panel_uuid);
    }

    /**
     * Teachers can get a draft.
     */
    public function test_draft(): void {
        global $USER;
        $template = $this->create_template();
        $id = (int) $this->getDataGenerator()->create_course()->id;
        deployer::queue(new deployment((int) $template->id, 'E', 'identified', publish: false), [$id], (int) $USER->id);
        $survey = $this->run_tasks($id)[0];
        $this->assertEquals(0, $survey->active_version_id);
        $cm = get_coursemodule_from_instance('academicsurvey', $survey->id);
        $this->assertSame('draft', (new builder(survey::from_cmid((int) $cm->id)))->version()->status);
    }

    /**
     * A task whose template is gone ends without an error.
     */
    public function test_deleted_template(): void {
        global $USER;
        $template = $this->create_template();
        $id = (int) $this->getDataGenerator()->create_course()->id;
        deployer::queue(new deployment((int) $template->id, 'E', 'identified'), [$id], (int) $USER->id);
        template_bank::delete($template, (int) $USER->id);
        $this->assertSame([], $this->run_tasks($id));
        $this->assertNotEmpty((new deploy_template())->get_name());
    }

    /**
     * Impossible settings are found before there are tasks.
     */
    public function test_impossible(): void {
        $possible = ['templateid' => 1, 'name' => 'E', 'mode' => 'strict_anonymous'];
        $this->assertSame(5, (new deployment(...$possible))->smallest);
        $wrong = [
            ['name' => ' '], ['name' => str_repeat('a', 256)], ['mode' => 'other'], ['smallest' => 2], ['linked' => true],
            ['timeopen' => 5, 'timeclose' => 5], ['timeopen' => -1],
        ];
        foreach ($wrong as $values) {
            try {
                new deployment(...$values + $possible);
                $this->fail(json_encode($values));
            } catch (\invalid_parameter_exception $exception) {
                $this->assertNotEmpty($exception->getMessage());
            }
        }
    }

    /**
     * Other systems can do the same with a service.
     */
    public function test_service(): void {
        global $PAGE;
        $template = $this->create_template();
        $_POST['sesskey'] = sesskey();
        $args = [
            'template' => $template->uuid, 'courseids' => [$this->course->id], 'name' => 'E', 'mode' => 'identified',
            'again' => true,
        ];
        $result = external_api::call_external_function('mod_academicsurvey_bulk_deploy', $args);
        $this->assertFalse($result['error'], json_encode($result));
        $this->assertSame([['courseid' => (int) $this->course->id, 'status' => 'queued']], $result['data']);

        $this->setUser($this->teacher);
        $PAGE = new \moodle_page();
        $_POST['sesskey'] = sesskey();
        $result = external_api::call_external_function('mod_academicsurvey_bulk_deploy', $args);
        $this->assertSame('nopermissions', $result['exception']->errorcode);
    }

    /**
     * The form finds mistakes and collects the courses.
     */
    public function test_form(): void {
        $template = $this->create_short_template('Hello {{user.fullname}}');
        $form = new deploy_form(null, ['template' => $template]);
        $wrong = [
            'courseids' => [], 'categoryid' => 0, 'name' => ' ', 'timeopen' => 5, 'timeclose' => 4, 'mode' => 'strict_anonymous',
            'smallest' => 1,
        ];
        $this->assertSame(['courseids', 'name', 'timeclose', 'smallest', 'mode'], array_keys($form->validation($wrong, [])));
        $right = [
            'courseids' => [1], 'name' => 'E', 'timeopen' => 0, 'timeclose' => 0, 'mode' => 'identified', 'smallest' => 5,
        ];
        $this->assertSame([], $form->validation($right, []));

        $parent = $this->getDataGenerator()->create_category();
        $child = $this->getDataGenerator()->create_category(['parent' => $parent->id]);
        $inside = (int) $this->getDataGenerator()->create_course(['category' => $child->id])->id;
        $data = (object) ['courseids' => [(string) $this->course->id, (string) $inside], 'categoryid' => $parent->id];
        $this->assertEqualsCanonicalizing([(int) $this->course->id, $inside], deploy_form::courses($data));
        $this->assertSame([], deploy_form::courses((object) []));
    }
}
