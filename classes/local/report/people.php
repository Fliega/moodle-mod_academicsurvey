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

namespace mod_academicsurvey\local\report;

use mod_academicsurvey\local\anonymity;
use mod_academicsurvey\local\persona;
use mod_academicsurvey\local\survey;

/**
 * Groups and cohorts by which responses can be compared. Only for surveys that store names: in all others, reports never look up
 * who has written a response, even where the site could.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class people {
    /** Groups of the course. */
    public const GROUP = 'user.group';

    /** Cohorts. */
    public const COHORT = 'user.cohort';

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
     * Groups or cohorts that the current user may see.
     *
     * @param string $dimension GROUP or COHORT.
     * @return string[] Names by ID. Empty for surveys that do not store names.
     */
    public function names(string $dimension): array {
        global $CFG;
        if ($this->survey->anonymity() !== anonymity::IDENTIFIED) {
            return [];
        }
        if ($dimension === self::GROUP) {
            return persona::groups($this->survey);
        }
        require_once($CFG->dirroot . '/cohort/lib.php');
        $context = $this->survey->context->get_course_context();
        $names = array_column(cohort_get_available_cohorts($context, COHORT_WITH_ENROLLED_MEMBERS_ONLY, 0, 0), 'name', 'id');
        return array_map(static fn(string $name): string => format_string($name, true, [
            'context' => $context,
            'escape' => false,
        ]), $names);
    }

    /**
     * People whose answers the current user may see with their names.
     *
     * @return array|null Users as keys. Null for everybody.
     */
    public function visible_users(): ?array {
        global $USER;
        return $this->visible_to((int) $USER->id);
    }

    /**
     * Whether somebody may see the answers of a person with the name.
     *
     * @param int $viewer Who wants to see them.
     * @param int $respondent Who has answered.
     * @return bool
     */
    public function can_see(int $viewer, int $respondent): bool {
        $visible = $this->visible_to($viewer);
        return $visible === null || isset($visible[$respondent]);
    }

    /**
     * Who is in which of the groups or cohorts.
     *
     * @param string $dimension GROUP or COHORT.
     * @param int[] $ids Groups or cohorts.
     * @return int[][] Groups or cohorts by user.
     */
    public function members(string $dimension, array $ids): array {
        global $DB;
        if (!$ids) {
            return [];
        }
        [$table, $field] = $dimension === self::GROUP ? ['groups_members', 'groupid'] : ['cohort_members', 'cohortid'];
        [$insql, $params] = $DB->get_in_or_equal($ids);
        $members = [];
        foreach ($DB->get_records_select($table, "$field $insql", $params, 'id', "id, userid, $field AS place") as $member) {
            $members[(int) $member->userid][] = (int) $member->place;
        }
        return $members;
    }

    /**
     * People whose answers a user may see with their names.
     *
     * @param int $viewer User.
     * @return array|null Users as keys. Null for everybody.
     */
    private function visible_to(int $viewer): ?array {
        // The activity has no group mode of its own, so the one of the course counts, whether it is forced or not.
        $isseparate = groups_get_course_groupmode($this->survey->cm->get_course()) == SEPARATEGROUPS;
        if (!$isseparate || has_capability('moodle/site:accessallgroups', $this->survey->context, $viewer)) {
            return null;
        }
        // Groups that are only used for messages do not separate anybody.
        $groups = groups_get_all_groups($this->survey->cm->course, $viewer, $this->survey->cm->groupingid, 'g.*', false, true);
        return $this->members(self::GROUP, array_keys($groups));
    }
}
