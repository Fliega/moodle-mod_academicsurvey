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

use core_form\filetypes_util;
use mod_academicsurvey\local\logic\answer_error;
use mod_academicsurvey\local\schema\definition;
use mod_academicsurvey\local\schema\question_type;

/**
 * Files that people upload as an answer.
 *
 * A file waits in the area "upload" until the answers are saved. Then it moves to the area "answer", with the ID of the
 * response. The answer has its token, which nobody can guess, and its name: 0123456789abcdef0123456789abcdef/essay.pdf.
 *
 * Files never go through the draft area of the user, because the same content there would lead from an anonymous response to
 * the person. Only surveys that store names note who uploaded a file.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class uploads {
    /** Area for files that do not belong to a response yet. */
    public const WAITING = 'upload';

    /** Area for files of responses. The item is the ID of the response. */
    public const STORED = 'answer';

    /** @var string Component of the files. */
    private const COMPONENT = 'mod_academicsurvey';

    /** @var string Pattern of an answer: token and name. */
    private const ENTRY = '~^([0-9a-f]{32})/([^/]+)$~D';

    /** @var int Longest name in characters. The token and the slash have to fit into 255 as well. */
    private const MAX_NAME = 200;

    /** @var int Seconds a file can wait. */
    private const LIFETIME = 2 * DAYSECS;

    /**
     * Constructor.
     *
     * @param survey $survey The survey.
     */
    public function __construct(
        /** @var survey The survey. */
        private readonly survey $survey,
    ) {
    }

    /**
     * Largest file that a question takes.
     *
     * @param array $question Question.
     * @return int Bytes.
     */
    public function max_bytes(array $question): int {
        global $CFG;
        $course = $this->survey->cm->get_course();
        return (int) get_max_upload_file_size($CFG->maxbytes, $course->maxbytes, $question['config']['maxBytes'] ?? 0);
    }

    /**
     * Store an uploaded file until the answers are saved.
     *
     * @param array $question Question.
     * @param string $path Where the file is now.
     * @param string $name Name of the file.
     * @param int $userid Who uploads it.
     * @return string The answer.
     * @throws \moodle_exception If the question does not take the file.
     */
    public function receive(array $question, string $path, string $name, int $userid): string {
        $name = self::clean_name($name);
        if (filesize($path) > $this->max_bytes($question)) {
            throw new \moodle_exception('maxbytesfile', 'error', '', [
                'file' => $name,
                'size' => display_size($this->max_bytes($question), 0),
            ]);
        }
        if (!self::has_right_type($question, $name)) {
            throw new \moodle_exception('error:filetype', 'mod_academicsurvey');
        }
        \core\antivirus\manager::scan_file($path, $name, true);
        $token = bin2hex(random_bytes(16));
        $time = $this->survey->storable_time(\core\di::get(\core\clock::class)->time());
        get_file_storage()->create_file_from_pathname([
            'contextid' => $this->survey->context->id,
            'component' => self::COMPONENT,
            'filearea' => self::WAITING,
            'itemid' => 0,
            'filepath' => "/$token/",
            'filename' => $name,
            'userid' => $this->survey->anonymity() === anonymity::IDENTIFIED ? $userid : null,
            'timecreated' => $time,
            'timemodified' => $time,
        ], $path);
        $this->hide_times(self::WAITING, 0);
        return "$token/$name";
    }

    /**
     * Find answers with files that do not exist, or that another question has let through.
     *
     * @param definition $definition Questions.
     * @param array $answers Answers that count, by key.
     * @param int $responseid ID of the response, 0 if there is none yet.
     * @return answer_error[] By key of the question.
     */
    public function check(definition $definition, array $answers, int $responseid): array {
        $errors = [];
        foreach (self::entries($definition, $answers) as $key => $entries) {
            $question = $definition->questions[$key];
            foreach ($entries as $entry) {
                $file = $this->find($entry, $responseid);
                $limit = $question['config']['maxBytes'] ?? PHP_INT_MAX;
                if (!$file || $file->get_filesize() > $limit || !self::has_right_type($question, $file->get_filename())) {
                    $errors[$key] = new answer_error('nofile');
                }
            }
        }
        return $errors;
    }

    /**
     * Move the files of the answers to the response.
     *
     * @param definition $definition Questions.
     * @param array $answers Answers that count, by key.
     * @param int $responseid ID of the response.
     * @param bool $isfinal Whether to delete files of the response that no answer has any more. A draft keeps them, because
     *     a question can be hidden for a moment.
     */
    public function attach(definition $definition, array $answers, int $responseid, bool $isfinal): void {
        $storage = get_file_storage();
        $time = $this->survey->storable_time(\core\di::get(\core\clock::class)->time());
        $entries = array_merge(...array_values(self::entries($definition, $answers)));
        foreach ($entries as $entry) {
            $file = $this->find($entry, $responseid);
            if ($file && $file->get_filearea() === self::WAITING) {
                $target = ['filearea' => self::STORED, 'itemid' => $responseid, 'timecreated' => $time, 'timemodified' => $time];
                $storage->create_file_from_storedfile($target, $file);
                $this->delete($file);
            }
        }
        if ($entries) {
            $this->hide_times(self::STORED, $responseid);
        }
        if (!$isfinal) {
            return;
        }
        $contextid = $this->survey->context->id;
        foreach ($storage->get_area_files($contextid, self::COMPONENT, self::STORED, $responseid, 'id', false) as $file) {
            if (!in_array(ltrim($file->get_filepath(), '/') . $file->get_filename(), $entries, true)) {
                $this->delete($file);
            }
        }
    }

    /**
     * Delete the files of responses.
     *
     * @param int $surveyid ID of the survey.
     * @param int[]|null $responseids IDs of the responses. Null for everything people have uploaded.
     */
    public static function delete_files(int $surveyid, ?array $responseids = null): void {
        $cm = get_coursemodule_from_instance('academicsurvey', $surveyid);
        $context = $cm ? \context_module::instance($cm->id, IGNORE_MISSING) : false;
        if (!$context) {
            // Moodle deletes the files together with the context.
            return;
        }
        $storage = get_file_storage();
        foreach ($responseids ?? [] as $id) {
            $storage->delete_area_files($context->id, self::COMPONENT, self::STORED, $id);
        }
        if ($responseids === null) {
            $storage->delete_area_files($context->id, self::COMPONENT, self::STORED);
            $storage->delete_area_files($context->id, self::COMPONENT, self::WAITING);
        }
    }

    /**
     * Delete files that have waited too long, in all surveys.
     *
     * @return int How many.
     */
    public static function delete_abandoned(): int {
        global $DB;
        $select = 'component = ? AND filearea = ? AND timecreated < ?';
        $limit = \core\di::get(\core\clock::class)->time() - self::LIFETIME;
        $records = $DB->get_recordset_select('files', $select, [self::COMPONENT, self::WAITING, $limit]);
        $count = 0;
        foreach ($records as $record) {
            get_file_storage()->get_file_instance($record)->delete();
            $count += (int) ($record->filename !== '.');
        }
        $records->close();
        return $count;
    }

    /**
     * Leave only the day in the times of folders, in all anonymous surveys. Earlier versions did not do that.
     *
     * @return int Number of folders.
     */
    public static function hide_old_times(): int {
        global $DB;
        $sql = "SELECT f.id, f.timecreated
                  FROM {files} f
                  JOIN {context} ctx ON ctx.id = f.contextid AND ctx.contextlevel = :level
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid
                  JOIN {academicsurvey} s ON s.id = cm.instance AND s.anonymity_mode = :mode
                 WHERE f.component = :component AND f.filename = '.' AND f.filearea IN (:waiting, :stored)
                       AND " . $DB->sql_modulo('f.timecreated', DAYSECS) . " <> 0";
        $params = ['level' => CONTEXT_MODULE, 'mode' => anonymity::STRICT->value, 'component' => self::COMPONENT]
            + ['waiting' => self::WAITING, 'stored' => self::STORED];
        $folders = $DB->get_records_sql_menu($sql, $params);
        foreach ($folders as $id => $time) {
            $day = $time - $time % DAYSECS;
            $DB->update_record('files', ['id' => $id, 'timecreated' => $day, 'timemodified' => $day]);
        }
        return count($folders);
    }

    /**
     * Leave only the day in the times of new folders. Moodle makes them together with a file and gives them the current time.
     * In the folder of a response, it would say to the second when somebody has submitted, and the log knows who that was.
     *
     * @param string $area Area.
     * @param int $itemid Item.
     */
    private function hide_times(string $area, int $itemid): void {
        global $DB;
        $now = time();
        $day = $this->survey->storable_time($now);
        if ($day === $now) {
            return;
        }
        $select = "contextid = ? AND component = ? AND filearea = ? AND itemid = ? AND filename = '.' AND timecreated > ?";
        $params = [$this->survey->context->id, self::COMPONENT, $area, $itemid, $day];
        foreach (['timemodified', 'timecreated'] as $field) {
            $DB->set_field_select('files', $field, $day, $select, $params);
        }
    }

    /**
     * Files in the answers.
     *
     * @param definition $definition Questions.
     * @param array $answers Answers that count, by key.
     * @return array[] Lists of files by key of the question.
     */
    private static function entries(definition $definition, array $answers): array {
        $isupload = static fn(array $question): bool => $question['type'] === question_type::FILE_UPLOAD->value;
        return array_intersect_key($answers, array_filter($definition->questions, $isupload));
    }

    /**
     * Find a file that waits, or that the response has already.
     *
     * @param string $entry Token and name.
     * @param int $responseid ID of the response, 0 if there is none yet.
     * @return \stored_file|null
     */
    private function find(string $entry, int $responseid): ?\stored_file {
        if (!preg_match(self::ENTRY, $entry, $match)) {
            return null;
        }
        $storage = get_file_storage();
        $place = [$this->survey->context->id, self::COMPONENT];
        $file = $storage->get_file(...$place, ...[self::WAITING, 0, "/$match[1]/", $match[2]]);
        if (!$file && $responseid) {
            $file = $storage->get_file(...$place, ...[self::STORED, $responseid, "/$match[1]/", $match[2]]);
        }
        return $file ?: null;
    }

    /**
     * Delete a file with its folder, which belongs to it alone.
     *
     * @param \stored_file $file File.
     */
    private function delete(\stored_file $file): void {
        $folder = get_file_storage()->get_file(
            $file->get_contextid(),
            self::COMPONENT,
            $file->get_filearea(),
            $file->get_itemid(),
            $file->get_filepath(),
            '.'
        );
        $file->delete();
        if ($folder) {
            $folder->delete();
        }
    }

    /**
     * Whether a question takes files with this name.
     *
     * @param array $question Question.
     * @param string $name Name.
     * @return bool
     */
    private static function has_right_type(array $question, string $name): bool {
        return (new filetypes_util())->is_allowed_file_type($name, $question['config']['types'] ?? []);
    }

    /**
     * Make a name safe, and shorten it without losing the extension.
     *
     * @param string $name Name.
     * @return string
     */
    private static function clean_name(string $name): string {
        $name = clean_param($name, PARAM_FILE);
        if ($name === '') {
            return 'file';
        }
        $length = \core_text::strlen($name);
        if ($length <= self::MAX_NAME) {
            return $name;
        }
        $extension = \core_text::substr(pathinfo($name, PATHINFO_EXTENSION), 0, 20);
        $ending = $extension === '' ? '' : ".$extension";
        return \core_text::substr($name, 0, self::MAX_NAME - \core_text::strlen($ending)) . $ending;
    }
}
