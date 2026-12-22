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

use mod_academicsurvey\task\deploy_template;

/**
 * Makes surveys from a template in many courses. Each course is a task of its own, so one failure does not stop the others.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class deployer {
    /** The survey is made by the next run of cron. */
    public const QUEUED = 'queued';

    /** The person may not add surveys to the course. */
    public const FORBIDDEN = 'forbidden';

    /** The course has a survey from this template. */
    public const EXISTS = 'exists';

    /**
     * Prepare the tasks.
     *
     * @param deployment $deployment What to make.
     * @param int[] $courseids Courses.
     * @param int $userid Who does it.
     * @return string[] QUEUED, FORBIDDEN or EXISTS by ID of the course.
     * @throws \moodle_exception If the template does not fit the privacy mode.
     */
    public static function queue(deployment $deployment, array $courseids, int $userid): array {
        $template = template_bank::get(['id' => $deployment->templateid]);
        if (template_bank::problems($template, anonymity::from($deployment->mode))) {
            throw new \moodle_exception('error:templatemode', 'mod_academicsurvey');
        }
        $result = [];
        foreach (array_unique(array_map('intval', $courseids)) as $courseid) {
            $result[$courseid] = match (true) {
                !self::is_allowed($courseid, $userid) => self::FORBIDDEN,
                !$deployment->again && self::exists($template, $courseid) => self::EXISTS,
                default => self::QUEUED,
            };
            if ($result[$courseid] === self::QUEUED) {
                $task = new deploy_template();
                $task->set_component('mod_academicsurvey');
                $task->set_userid($userid);
                $task->set_custom_data(['courseid' => $courseid, 'deployment' => get_object_vars($deployment)]);
                // Clicking twice does not make two surveys.
                \core\task\manager::queue_adhoc_task($task, true);
            }
        }
        return $result;
    }

    /**
     * Number of courses that still wait for their survey.
     *
     * @param int $templateid ID of the template.
     * @return int
     */
    public static function waiting(int $templateid): int {
        $tasks = \core\task\manager::get_adhoc_tasks('\\' . deploy_template::class);
        return count(array_filter(
            $tasks,
            static fn(deploy_template $task): bool => (int) $task->get_custom_data()->deployment->templateid === $templateid
        ));
    }

    /**
     * Make the survey in a course. Either everything is done or nothing, so the task can be repeated.
     *
     * @param deployment $deployment What to make.
     * @param int $courseid Course.
     * @param int $userid Who does it.
     * @return survey|null Null if the course does not get one any more.
     */
    public static function run(deployment $deployment, int $courseid, int $userid): ?survey {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $template = template_bank::get(['id' => $deployment->templateid]);
        if (!self::is_allowed($courseid, $userid) || (!$deployment->again && self::exists($template, $courseid))) {
            return null;
        }
        $transaction = $DB->start_delegated_transaction();
        try {
            $module = create_module((object) [
                'modulename' => 'academicsurvey',
                'course' => $courseid,
                'section' => 0,
                'visible' => (int) $deployment->visible,
                'name' => $deployment->name,
                'introeditor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
                'cmidnumber' => '',
                'grade' => 0,
                'template_uuid' => $template->uuid,
                'panel_uuid' => $deployment->linked ? self::panel($template, $courseid, $deployment->mode) : null,
                'anonymity_mode' => $deployment->mode,
                'kanonymity_min' => $deployment->smallest,
                'timeopen' => $deployment->timeopen,
                'timeclose' => $deployment->timeclose,
            ]);
            $survey = survey::from_cmid((int) $module->coursemodule);
            template_bank::apply($template, $survey, $userid);
            if ($deployment->publish) {
                // Problems that only this course has, such as a role that is missing, leave a draft for the teacher.
                $builder = new builder($survey);
                $builder->save($template->schema_json, $builder->load()['revision'], true, $userid);
            }
            $transaction->allow_commit();
        } catch (\Throwable $exception) {
            if (!$transaction->is_disposed()) {
                $transaction->rollback($exception);
            }
            throw $exception;
        }
        return survey::from_cmid((int) $module->coursemodule);
    }

    /**
     * Whether a person may add surveys to a course.
     *
     * @param int $courseid Course.
     * @param int $userid User.
     * @return bool
     */
    private static function is_allowed(int $courseid, int $userid): bool {
        $context = $courseid === (int) SITEID ? null : \context_course::instance($courseid, IGNORE_MISSING);
        return $context
            && has_all_capabilities(['mod/academicsurvey:addinstance', 'moodle/course:manageactivities'], $context, $userid);
    }

    /**
     * Whether a course has a survey from a template.
     *
     * @param \stdClass $template Record.
     * @param int $courseid Course.
     * @return bool
     */
    private static function exists(\stdClass $template, int $courseid): bool {
        global $DB;
        return $DB->record_exists('academicsurvey', ['course' => $courseid, 'template_uuid' => $template->uuid]);
    }

    /**
     * Panel for the next survey: that of the last one from the template, or a new one.
     *
     * @param \stdClass $template Record.
     * @param int $courseid Course.
     * @param string $mode Privacy mode. Others cannot be compared.
     * @return string
     */
    private static function panel(\stdClass $template, int $courseid, string $mode): string {
        global $DB;
        $select = 'course = ? AND template_uuid = ? AND anonymity_mode = ? AND panel_uuid IS NOT NULL';
        $params = [$courseid, $template->uuid, $mode];
        $panels = $DB->get_records_select_menu('academicsurvey', $select, $params, 'id DESC', 'id, panel_uuid', 0, 1);
        return reset($panels) ?: settings::NEW_PANEL;
    }
}
