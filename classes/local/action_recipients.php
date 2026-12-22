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

use mod_academicsurvey\local\report\people;
use mod_academicsurvey\local\schema\field;

/**
 * Who can get messages about responses: people with a certain role who can also see the results.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class action_recipients {
    /** @var string Capability to see results. */
    private const CAPABILITY = 'mod/academicsurvey:viewreports';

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
     * Roles that can be chosen.
     *
     * @return string[] Names by short name of the role.
     */
    public function roles(): array {
        $roles = get_roles_with_capability(self::CAPABILITY, CAP_ALLOW, $this->survey->context);
        $names = role_fix_names($roles, $this->survey->context->get_course_context(), ROLENAME_ALIAS, true);
        $menu = [];
        foreach ($roles as $id => $role) {
            if (preg_match(field::KEY, $role->shortname)) {
                $menu[$role->shortname] = $names[$id];
            }
        }
        return $menu;
    }

    /**
     * People with a role in the course or above.
     *
     * @param string $role Short name.
     * @param int $respondent Whose response it is about, 0 if it is about several.
     * @return \stdClass[] Records of the users.
     */
    public function with_role(string $role, int $respondent = 0): array {
        global $DB;
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => $role]);
        if (!$roleid) {
            return [];
        }
        $people = new people($this->survey);
        $found = [];
        $fields = 'u.id, u.lastname, u.firstname';
        foreach (array_keys(get_role_users($roleid, $this->survey->context, true, $fields, 'u.id')) as $id) {
            $user = \core_user::get_user($id);
            $canread = $user && !$user->suspended && has_capability(self::CAPABILITY, $this->survey->context, $user);
            if ($canread && (!$respondent || $people->can_see($id, $respondent))) {
                $found[] = $user;
            }
        }
        return $found;
    }
}
