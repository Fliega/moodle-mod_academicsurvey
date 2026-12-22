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

use mod_academicsurvey\local\schema\definition;
use mod_academicsurvey\local\schema\question_type;

/**
 * Images for questions about places on an image.
 *
 * The name of an image comes from its content. So an image that belongs to a published version is never replaced.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class images {
    /** Area of the files. */
    public const AREA = 'image';

    /** @var string Component of the files. */
    private const COMPONENT = 'mod_academicsurvey';

    /** @var string[] Extensions by type. There is no SVG, because it can contain scripts. */
    private const TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp'];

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
     * Largest image.
     *
     * @return int Bytes.
     */
    public function max_bytes(): int {
        global $CFG;
        return (int) get_max_upload_file_size($CFG->maxbytes, $this->survey->cm->get_course()->maxbytes);
    }

    /**
     * Store an image.
     *
     * @param string $path Where the image is now.
     * @return string Name of the image, for the settings of the question.
     * @throws \moodle_exception If it is no image that browsers can show, or too large.
     */
    public function receive(string $path): string {
        if (filesize($path) > $this->max_bytes()) {
            $size = display_size($this->max_bytes(), 0);
            throw new \moodle_exception('maxbytesfile', 'error', '', ['file' => '', 'size' => $size]);
        }
        \core\antivirus\manager::scan_file($path, 'image', true);
        // Says what the content is, whatever the name of the file claims.
        $info = @getimagesize($path);
        $extension = self::TYPES[$info['mime'] ?? ''] ?? null;
        if (!$extension) {
            throw new \moodle_exception('error:image', 'mod_academicsurvey');
        }
        $name = sha1_file($path) . ".$extension";
        if (!$this->exists($name)) {
            $time = \core\di::get(\core\clock::class)->time();
            get_file_storage()->create_file_from_pathname([
                'contextid' => $this->survey->context->id,
                'component' => self::COMPONENT,
                'filearea' => self::AREA,
                'itemid' => 0,
                'filepath' => '/',
                'filename' => $name,
                'timecreated' => $time,
                'timemodified' => $time,
            ], $path);
        }
        return $name;
    }

    /**
     * Whether the survey has an image.
     *
     * @param string $name Name of the image.
     * @return bool
     */
    public function exists(string $name): bool {
        $name = clean_param($name, PARAM_FILE);
        return $name !== ''
            && get_file_storage()->file_exists($this->survey->context->id, self::COMPONENT, self::AREA, 0, '/', $name);
    }

    /**
     * Content of an image.
     *
     * @param string $name Name of the image.
     * @return string|null Null if it does not exist.
     */
    public function content(string $name): ?string {
        $file = get_file_storage()->get_file($this->survey->context->id, self::COMPONENT, self::AREA, 0, '/', $name);
        return $file ? $file->get_content() : null;
    }

    /**
     * Address of an image.
     *
     * @param string $name Name of the image. The address of the folder without it.
     * @return string
     */
    public function url(string $name = ''): string {
        $url = \moodle_url::make_pluginfile_url($this->survey->context->id, self::COMPONENT, self::AREA, 0, '/', $name);
        return $url->out(false);
    }

    /**
     * Delete images that no version has. Those of today stay, because somebody may still be working with them.
     */
    public function delete_unused(): void {
        global $DB;
        $area = [$this->survey->context->id, self::COMPONENT, self::AREA, 0];
        $files = get_file_storage()->get_area_files(...$area, ...['id', false]);
        if (!$files) {
            return;
        }
        $used = [];
        $conditions = ['academicsurveyid' => $this->survey->id()];
        foreach ($DB->get_fieldset('academicsurvey_versions', 'schema_json', $conditions) as $json) {
            $used = array_merge($used, self::names(definition::from_json($json)));
        }
        $limit = \core\di::get(\core\clock::class)->time() - DAYSECS;
        foreach ($files as $file) {
            if ($file->get_timecreated() < $limit && !in_array($file->get_filename(), $used, true)) {
                $file->delete();
            }
        }
    }

    /**
     * Copy the images of questions to a template.
     *
     * @param definition $definition Questions.
     * @param int $templateid ID of the template.
     */
    public function copy_to_template(definition $definition, int $templateid): void {
        $from = [$this->survey->context->id, self::AREA, 0];
        self::copy($definition, $from, [SYSCONTEXTID, template_bank::AREA, $templateid]);
    }

    /**
     * Copy the images of a template to the survey.
     *
     * @param definition $definition Questions of the template.
     * @param int $templateid ID of the template.
     */
    public function copy_from_template(definition $definition, int $templateid): void {
        $to = [$this->survey->context->id, self::AREA, 0];
        self::copy($definition, [SYSCONTEXTID, template_bank::AREA, $templateid], $to);
    }

    /**
     * Copy images from one area to another.
     *
     * @param definition $definition Questions with the images.
     * @param array $from Context, area and item.
     * @param array $to Context, area and item.
     * @throws \moodle_exception If an image is missing.
     */
    private static function copy(definition $definition, array $from, array $to): void {
        $storage = get_file_storage();
        $time = \core\di::get(\core\clock::class)->time();
        foreach (array_unique(self::names($definition)) as $name) {
            $file = $storage->get_file($from[0], self::COMPONENT, $from[1], $from[2], '/', clean_param($name, PARAM_FILE));
            if (!$file) {
                throw new \moodle_exception('error:templateproblems', 'mod_academicsurvey');
            }
            if (!$storage->file_exists($to[0], self::COMPONENT, $to[1], $to[2], '/', $name)) {
                $target = ['contextid' => $to[0], 'filearea' => $to[1], 'itemid' => $to[2]];
                $storage->create_file_from_storedfile($target + ['timecreated' => $time, 'timemodified' => $time], $file);
            }
        }
    }

    /**
     * Images that questions use.
     *
     * @param definition $definition Questions.
     * @return string[] Names by key of the question.
     */
    public static function names(definition $definition): array {
        $names = [];
        foreach ($definition->questions as $key => $question) {
            if ($question['type'] === question_type::HOTSPOT->value && ($question['config']['image'] ?? '') !== '') {
                $names[$key] = $question['config']['image'];
            }
        }
        return $names;
    }
}
