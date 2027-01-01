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

/**
 * Somebody a teacher pretends to be while they test a survey.
 *
 * Only roles that can answer, and groups the teacher may see, can be chosen.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class persona {
    /**
     * Constructor.
     *
     * @param string $role Name of the role, empty for none.
     * @param string $group Name of the group, empty for none.
     */
    private function __construct(
        /** @var string Name of the role, empty for none. */
        public readonly string $role,
        /** @var string Name of the group, empty for none. */
        public readonly string $group,
    ) {
    }

    /**
     * Create a persona.
     *
     * @param survey $survey The survey.
     * @param int $roleid Role, 0 for none.
     * @param int $groupid Group, 0 for none.
     * @return self
     * @throws \invalid_parameter_exception If the role or the group cannot be chosen.
     */
    public static function create(survey $survey, int $roleid, int $groupid): self {
        $role = $roleid ? self::roles($survey)[$roleid] ?? null : '';
        $group = $groupid ? self::groups($survey)[$groupid] ?? null : '';
        if ($role === null || $group === null) {
            throw new \invalid_parameter_exception('This role or group cannot be used for testing.');
        }
        return new self($role, $group);
    }

    /**
     * Roles that can answer the survey.
     *
     * @param survey $survey The survey.
     * @return string[] Names by ID.
     */
    public static function roles(survey $survey): array {
        $roles = get_roles_with_capability('mod/academicsurvey:submit', CAP_ALLOW, $survey->context);
        return role_fix_names($roles, $survey->context->get_course_context(), ROLENAME_ALIAS, true);
    }

    /**
     * Groups of the course that the current user may see.
     *
     * @param survey $survey The survey.
     * @return string[] Names by ID.
     */
    public static function groups(survey $survey): array {
        global $USER;
        $course = $survey->cm->get_course();
        $seesall = groups_get_course_groupmode($course) != SEPARATEGROUPS
            || has_capability('moodle/site:accessallgroups', $survey->context);
        // Groups that are only used for messages do not separate anybody.
        $groups = $seesall
            ? groups_get_all_groups($course->id)
            : groups_get_all_groups($course->id, $USER->id, 0, 'g.*', false, true);
        $names = array_column($groups, 'name', 'id');
        $options = ['context' => $survey->context, 'escape' => false];
        return array_map(static fn(string $name): string => format_string($name, true, $options), $names);
    }
}
