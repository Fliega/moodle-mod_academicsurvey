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

namespace mod_academicsurvey;

use mod_academicsurvey\local\survey;

/**
 * Base for tests that need a survey in a course.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class survey_testcase extends \advanced_testcase {
    /** @var \stdClass Course. */
    protected \stdClass $course;

    /** @var \stdClass[] Three students. */
    protected array $students;

    /** @var \stdClass Teacher. */
    protected \stdClass $teacher;

    /** @var \mod_academicsurvey_generator Generator. */
    protected \mod_academicsurvey_generator $generator;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $data = $this->getDataGenerator();
        $this->course = $data->create_course(['enablecompletion' => 1]);
        $this->students = [];
        for ($i = 0; $i < 3; $i++) {
            $this->students[] = $data->create_and_enrol($this->course, 'student');
        }
        $this->teacher = $data->create_and_enrol($this->course, 'editingteacher');
        $this->generator = $data->get_plugin_generator('mod_academicsurvey');
        $this->setUser($this->teacher);
    }

    /**
     * Create a survey.
     *
     * @param array $settings Settings.
     * @param bool $publish Whether to publish a version.
     * @return survey
     */
    protected function create_survey(array $settings = [], bool $publish = true): survey {
        $record = $this->generator->create_instance($settings + ['course' => $this->course->id, 'name' => 'My survey']);
        if ($publish) {
            $this->generator->create_version((int) $record->id);
        }
        return survey::from_cmid((int) $record->cmid);
    }

    /**
     * Create a response of a student.
     *
     * @param survey $survey The survey.
     * @param int $student Index of the student.
     * @param string $text Answer.
     * @param string $status Status.
     * @return \stdClass Record.
     */
    protected function respond(survey $survey, int $student, string $text = 'Fine', string $status = 'completed'): \stdClass {
        return $this->generator->create_response($survey->id(), (int) $this->students[$student]->id, $text, $status);
    }
}
