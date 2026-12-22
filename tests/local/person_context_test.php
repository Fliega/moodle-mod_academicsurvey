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
use mod_academicsurvey\local\schema\definition;
use mod_academicsurvey\survey_testcase;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/../survey_testcase.php');
require_once($CFG->dirroot . '/cohort/lib.php');
require_once($CFG->dirroot . '/group/lib.php');

#[CoversClass(person_context::class)]
/**
 * Tests for what a survey may know about the course and the person.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\person_context
 */
final class person_context_test extends survey_testcase {
    /**
     * Definition with all fields as hidden variables and in a text.
     *
     * @return definition
     */
    private function definition(): definition {
        $fields = array_column(schema\context_field::cases(), 'value');
        $hidden = [['key' => 'src', 'source' => 'url_param', 'param' => 'from', 'default' => 'none']];
        foreach ($fields as $field) {
            $hidden[] = ['key' => str_replace('.', '_', $field), 'source' => 'moodle_context', 'field' => $field];
        }
        $label = '{{' . implode('}} {{ ', $fields) . '}} {{q1}}';
        $question = ['key' => 'q1', 'type' => 'short_text', 'label' => $label];
        return new definition(['hiddenVariables' => $hidden, 'pages' => [['id' => 'p1', 'questions' => [$question]]]]);
    }

    /**
     * The privacy mode decides which fields have a value.
     */
    public function test_modes(): void {
        global $DB;
        $data = $this->getDataGenerator();
        $student = $this->students[0];
        $DB->set_field('course', 'fullname', 'Art & <b>Design</b>', ['id' => $this->course->id]);
        rebuild_course_cache($this->course->id);
        foreach (['Late', 'Early'] as $name) {
            cohort_add_member($data->create_cohort(['name' => $name])->id, $student->id);
            groups_add_member($data->create_group(['courseid' => $this->course->id, 'name' => "$name group"])->id, $student->id);
        }
        cohort_add_member($data->create_cohort(['name' => 'Secret', 'visible' => 0])->id, $student->id);
        $secret = ['courseid' => $this->course->id, 'name' => 'Secret group', 'visibility' => GROUPS_VISIBILITY_NONE];
        groups_add_member($data->create_group($secret)->id, $student->id);

        $surveys = [];
        foreach (anonymity::cases() as $mode) {
            $surveys[$mode->value] = $this->create_survey(['anonymity_mode' => $mode->value]);
        }
        // Who asks decides which groups are visible, and that is always the person.
        $this->setUser($student);
        $course = ['course.shortname' => $this->course->shortname, 'course.fullname' => 'Art & Design'];
        $group = [
            'user.cohort' => 'Early, Late', 'user.group' => 'Early group, Late group',
            'user.role' => 'Student', 'user.lang' => 'en',
        ];
        $names = ['user.firstname' => $student->firstname, 'user.fullname' => fullname($student)];
        $expected = [
            'identified' => $course + $group + $names,
            'pseudonymous' => $course + $group,
            'strict_anonymous' => $course,
        ];
        foreach ($expected as $mode => $values) {
            $survey = $surveys[$mode];
            $person = new person_context($survey, (int) $student->id);
            $this->assertEquals($values, array_filter($person->placeholders($this->definition())), $mode);
            $hidden = $person->hidden($this->definition(), ['from' => 'mail']);
            $source = $mode === 'strict_anonymous' ? 'none' : 'mail';
            $this->assertEqualsCanonicalizing([$source, ...array_values($values)], array_values($hidden), $mode);
        }
    }

    /**
     * Values from the address are short texts on one line. A stored value counts if there is none.
     */
    public function test_params(): void {
        $person = new person_context($this->create_survey(), (int) $this->students[0]->id);
        $read = fn(array $params, array $stored = []): ?string => $person->hidden($this->definition(), $params, $stored)['src'];
        $this->assertSame('none', $read([]));
        $this->assertSame('none', $read(['from' => "a\nb"]));
        $this->assertSame('none', $read(['from' => ' ']));
        $this->assertSame('old', $read([], ['src' => 'old']));
        $this->assertSame('new', $read(['from' => ' new '], ['src' => 'old']));
        $this->assertSame(str_repeat('ü', 255), $read(['from' => str_repeat('ü', 300)]));
    }

    /**
     * Only placeholders that are used are filled.
     */
    public function test_unused(): void {
        $survey = $this->create_survey();
        $definition = new definition(['pages' => []]);
        $this->assertSame([], (new person_context($survey, (int) $this->students[0]->id))->placeholders($definition));
    }
}
