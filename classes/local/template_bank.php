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

use mod_academicsurvey\event\template_created;
use mod_academicsurvey\event\template_deleted;
use mod_academicsurvey\event\template_updated;
use mod_academicsurvey\local\schema\definition;
use mod_academicsurvey\local\schema\problem;
use mod_academicsurvey\local\schema\template_lock;
use mod_academicsurvey\local\schema\validator;

/**
 * Templates of the site.
 *
 * The questions of a template never change, because reports compare the surveys that were made from it. For other questions there
 * is a new template.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class template_bank {
    /** Area of the images, in the context of the site. The item is the ID of the template. */
    public const AREA = 'template';

    /** @var string Table. */
    private const TABLE = 'academicsurvey_templates';

    /**
     * All templates by category and title.
     *
     * @return \stdClass[] Records by ID, with the number of surveys as "surveys".
     */
    public static function all(): array {
        global $DB;
        $sql = 'SELECT t.*, (SELECT COUNT(1) FROM {academicsurvey} s WHERE s.template_uuid = t.uuid) AS surveys
                  FROM {academicsurvey_templates} t
              ORDER BY t.category, t.title, t.id';
        return $DB->get_records_sql($sql);
    }

    /**
     * Find a template.
     *
     * @param array $conditions Its ID or UUID.
     * @return \stdClass Record.
     */
    public static function get(array $conditions): \stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, $conditions, '*', MUST_EXIST);
    }

    /**
     * Whether surveys were made from a template.
     *
     * @param \stdClass $template Record.
     * @return bool
     */
    public static function is_used(\stdClass $template): bool {
        global $DB;
        return $DB->record_exists('academicsurvey', ['template_uuid' => $template->uuid]);
    }

    /**
     * What the template of a survey does not allow to change.
     *
     * @param string|null $uuid Template of the survey.
     * @return template_lock
     */
    public static function lock(?string $uuid): template_lock {
        global $DB;
        $json = $uuid ? $DB->get_field(self::TABLE, 'schema_json', ['uuid' => $uuid, 'is_locked' => 1]) : false;
        return new template_lock($json ? definition::from_json($json) : null);
    }

    /**
     * Why surveys with a privacy mode cannot use a template.
     *
     * @param \stdClass $template Record.
     * @param anonymity $mode Privacy mode.
     * @return problem[]
     */
    public static function problems(\stdClass $template, anonymity $mode): array {
        return validator::check($template->schema_json, $mode);
    }

    /**
     * Make a template from the questions of a survey.
     *
     * @param survey $survey The survey.
     * @param \stdClass $data Title, category and whether the questions are locked.
     * @param int $userid Who does it.
     * @return int ID of the template.
     * @throws \moodle_exception If the questions have problems.
     */
    public static function create(survey $survey, \stdClass $data, int $userid): int {
        global $DB;
        $version = (new builder($survey))->version();
        if (!$version || validator::check($version->schema_json, $survey->anonymity())) {
            throw new \moodle_exception('error:templateproblems', 'mod_academicsurvey');
        }
        $now = self::now();
        $transaction = $DB->start_delegated_transaction();
        $id = (int) $DB->insert_record(self::TABLE, self::settings($data) + [
            'uuid' => \core\uuid::generate(),
            'schema_json' => $version->schema_json,
            'translations_json' => translations::encode(translations::of_version((int) $version->id)),
            'owner_userid' => $userid,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        (new images($survey))->copy_to_template(definition::from_json($version->schema_json), $id);
        $transaction->allow_commit();
        self::announce(template_created::class, $id, $userid);
        return $id;
    }

    /**
     * Change title, category and lock of a template.
     *
     * @param \stdClass $template Record.
     * @param \stdClass $data Title, category and whether the questions are locked.
     * @param int $userid Who does it.
     * @throws \moodle_exception If surveys that may differ from the template would be locked.
     */
    public static function update(\stdClass $template, \stdClass $data, int $userid): void {
        global $DB;
        $settings = self::settings($data);
        if ($settings['is_locked'] && !$template->is_locked && self::is_used($template)) {
            throw new \moodle_exception('error:templatelock', 'mod_academicsurvey');
        }
        $DB->update_record(self::TABLE, ['id' => $template->id, 'timemodified' => self::now()] + $settings);
        self::announce(template_updated::class, (int) $template->id, $userid);
    }

    /**
     * Delete a template that no survey uses.
     *
     * @param \stdClass $template Record.
     * @param int $userid Who does it.
     * @throws \moodle_exception If surveys were made from it.
     */
    public static function delete(\stdClass $template, int $userid): void {
        global $DB;
        if (self::is_used($template)) {
            throw new \moodle_exception('error:templateused', 'mod_academicsurvey');
        }
        $DB->delete_records(self::TABLE, ['id' => $template->id]);
        get_file_storage()->delete_area_files(SYSCONTEXTID, 'mod_academicsurvey', self::AREA, $template->id);
        self::announce(template_deleted::class, (int) $template->id, $userid);
    }

    /**
     * Whether a survey can still start from a template. Published questions would lose their meaning.
     *
     * @param survey $survey The survey.
     * @return bool
     */
    public static function is_possible(survey $survey): bool {
        return !$survey->record->active_version_id && !responses::exist($survey->id());
    }

    /**
     * Give a survey the questions of a template, as a draft. A draft it has is replaced.
     *
     * @param \stdClass $template Record.
     * @param survey $survey The survey.
     * @param int $userid Who does it.
     * @throws \moodle_exception If the survey has published questions, or its privacy mode does not fit.
     */
    public static function apply(\stdClass $template, survey $survey, int $userid): void {
        global $DB;
        if (!self::is_possible($survey)) {
            throw new \moodle_exception('error:templatelate', 'mod_academicsurvey');
        }
        if (self::problems($template, $survey->anonymity())) {
            throw new \moodle_exception('error:templatemode', 'mod_academicsurvey');
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->set_field('academicsurvey', 'template_uuid', $template->uuid, ['id' => $survey->id()]);
        $survey->record->template_uuid = $template->uuid;
        (new images($survey))->copy_from_template(definition::from_json($template->schema_json), (int) $template->id);
        $all = json_decode($template->translations_json ?? '{}', true, 16, JSON_THROW_ON_ERROR);
        (new builder($survey))->start($template->schema_json, $all, $userid);
        $transaction->allow_commit();
    }

    /**
     * Columns that can be changed.
     *
     * @param \stdClass $data Data of the form.
     * @return array
     */
    private static function settings(\stdClass $data): array {
        return [
            'title' => trim($data->title),
            'category' => trim($data->category ?? ''),
            'is_locked' => (int) !empty($data->is_locked),
        ];
    }

    /**
     * Write to the log.
     *
     * @param string $event Class of the event.
     * @param int $id ID of the template.
     * @param int $userid Who did it.
     */
    private static function announce(string $event, int $id, int $userid): void {
        $event::create(['context' => \context_system::instance(), 'objectid' => $id, 'userid' => $userid])->trigger();
    }

    /**
     * Current time.
     *
     * @return int
     */
    private static function now(): int {
        return \core\di::get(\core\clock::class)->time();
    }
}
