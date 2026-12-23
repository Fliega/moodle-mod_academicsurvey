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

use core_courseformat\formatactions;
use mod_academicsurvey\local\answer_input;
use mod_academicsurvey\local\attempt;
use mod_academicsurvey\local\schema\definition;
use mod_academicsurvey\local\survey;
use mod_academicsurvey\local\template_bank;
use mod_academicsurvey\local\uploads;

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
     * Create a survey with rankings, tables, points and files, see tests/fixtures/types.json.
     *
     * @param array $settings Settings.
     * @return survey
     */
    protected function create_survey_with_types(array $settings = []): survey {
        $survey = $this->create_survey($settings, false);
        $this->generator->create_version($survey->id(), 'published', $this->generator->read_questions($survey->id(), 'types'));
        return survey::from_cmid((int) $survey->cm->id);
    }

    /**
     * Create a survey with two short pages, for testing what happens around the questions.
     *
     * @param array $parts Other parts of the questions, such as quotas and actions.
     * @param array $settings Settings.
     * @return survey
     */
    protected function create_automated_survey(array $parts, array $settings = []): survey {
        return $this->publish_automation($this->create_survey($settings, false), $parts);
    }

    /**
     * Publish a version with the same two pages and other parts.
     *
     * @param survey $survey The survey.
     * @param array $parts Other parts of the questions, such as quotas and actions.
     * @return survey The survey with its new version.
     */
    protected function publish_automation(survey $survey, array $parts): survey {
        $options = [['key' => 'a', 'label' => 'A'], ['key' => 'b', 'label' => 'B']];
        $this->generator->create_version($survey->id(), 'published', $parts + ['schemaVersion' => 1, 'pages' => [
            ['id' => 'p1', 'questions' => [
                ['key' => 'q_group', 'type' => 'single_choice', 'label' => 'Group', 'options' => $options],
            ]],
            ['id' => 'p2', 'questions' => [['key' => 'q_more', 'type' => 'short_text', 'label' => 'More']]],
        ]]);
        return survey::from_cmid((int) $survey->cm->id);
    }

    /**
     * Delete the activity of a survey, in the way the version of Moodle has for it.
     *
     * @param survey $survey The survey.
     */
    protected function delete_activity(survey $survey): void {
        $actions = formatactions::cm((int) $survey->cm->course);
        if (method_exists($actions, 'delete')) {
            $actions->delete((int) $survey->cm->id);
        } else {
            course_delete_module($survey->cm->id);
        }
    }

    /**
     * Published questions of a survey.
     *
     * @param survey $survey The survey.
     * @return definition
     */
    protected function published_questions(survey $survey): definition {
        global $DB;
        $id = $survey->record->active_version_id;
        return definition::from_json($DB->get_field('academicsurvey_versions', 'schema_json', ['id' => $id], MUST_EXIST));
    }

    /**
     * Do something as a student who answers.
     *
     * @param survey $survey The survey.
     * @param int $student Index of the student.
     * @param string $method Method of the attempt: data, save, submit or upload.
     * @param array $args Arguments.
     * @param bool $editing Whether to change the submitted response.
     * @return mixed
     */
    protected function attempt(survey $survey, int $student, string $method, array $args = [], bool $editing = false): mixed {
        $action = static fn(attempt $attempt): mixed => $attempt->$method(...$args);
        return attempt::run($survey, (int) $this->students[$student]->id, $editing, $action);
    }

    /**
     * Upload a file as a student.
     *
     * @param survey $survey The survey.
     * @param int $student Index of the student.
     * @param string $name Name of the file.
     * @param string $content Content.
     * @param string $question Key of the question.
     * @param bool $editing Whether to change the submitted response.
     * @return string The answer.
     */
    protected function upload(
        survey $survey,
        int $student,
        string $name = 'notes.txt',
        string $content = 'Notes',
        string $question = 'q_files',
        bool $editing = false
    ): string {
        $path = make_request_directory() . '/file';
        file_put_contents($path, $content);
        $args = [(int) $survey->record->active_version_id, $question, $path, $name];
        return $this->attempt($survey, $student, 'upload', $args, $editing);
    }

    /**
     * Answers as the browser sends them.
     *
     * @param survey $survey The survey.
     * @param array $answers Answers by key.
     * @return answer_input
     */
    protected function answers(survey $survey, array $answers): answer_input {
        return new answer_input((int) $survey->record->active_version_id, json_encode($answers), 100, []);
    }

    /**
     * Create a template.
     *
     * @param array $data Title, category and is_locked.
     * @param array|null $definition Questions, or null for those in tests/fixtures/survey.json.
     * @return \stdClass Record.
     */
    protected function create_template(array $data = [], ?array $definition = null): \stdClass {
        global $USER;
        $survey = $this->create_survey(['name' => 'Source'], false);
        $this->generator->create_version($survey->id(), 'draft', $definition);
        $data = (object) ($data + ['title' => 'Evaluation', 'category' => 'Courses', 'is_locked' => 0]);
        return template_bank::get(['id' => template_bank::create($survey, $data, (int) $USER->id)]);
    }

    /**
     * Add an empty language to the site.
     *
     * @param string $code Code of the language.
     */
    protected function install_language(string $code): void {
        global $CFG;
        check_dir_exists("$CFG->langotherroot/$code");
        $content = '<?php $string[\'thislanguage\'] = \'' . $code . '\';';
        file_put_contents("$CFG->langotherroot/$code/langconfig.php", $content);
        get_string_manager()->reset_caches();
    }

    /**
     * Submit a response for each entry, each as a new student.
     *
     * @param survey $survey The survey.
     * @param array[] $entries Answers by key.
     * @return int[] The students.
     */
    protected function submit_all(survey $survey, array $entries): array {
        $ids = [];
        foreach ($entries as $answers) {
            $ids[] = $id = (int) $this->getDataGenerator()->create_and_enrol($this->course, 'student')->id;
            $this->generator->create_submission($survey, $id, $answers);
        }
        return $ids;
    }

    /**
     * Let the teachers of the course see only their own groups.
     *
     * @param bool $isforced Whether the course forces this on its activities.
     */
    protected function separate_groups(bool $isforced): void {
        global $DB;
        $settings = ['id' => $this->course->id, 'groupmode' => SEPARATEGROUPS, 'groupmodeforce' => (int) $isforced];
        $DB->update_record('course', $settings);
        rebuild_course_cache((int) $this->course->id, true);
    }

    /**
     * Files that people have uploaded.
     *
     * @param survey $survey The survey.
     * @param string $area Area, see {@see uploads}.
     * @return string[] Names by ID, each with the ID of the response in front.
     */
    protected function files(survey $survey, string $area): array {
        $files = get_file_storage()->get_area_files($survey->context->id, 'mod_academicsurvey', $area, false, 'id', false);
        return array_values(array_map(fn(\stored_file $file): string => $file->get_itemid() . '/' . $file->get_filename(), $files));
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
