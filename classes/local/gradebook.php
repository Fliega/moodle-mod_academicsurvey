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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/gradelib.php');

/**
 * Grades of a survey. Whoever submits gets the full grade.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class gradebook {
    /**
     * Constructor.
     *
     * @param \stdClass $survey Record of the academicsurvey table, with cmidnumber if known.
     */
    public function __construct(
        /** @var \stdClass Record of the academicsurvey table. */
        private readonly \stdClass $survey,
    ) {
    }

    /**
     * Create or update the grade item.
     *
     * @param \stdClass[]|string|null $grades Grades by user, or the word reset to delete all of them.
     * @return int GRADE_UPDATE_OK or GRADE_UPDATE_FAILED.
     */
    public function update_item(array|string|null $grades = null): int {
        $grade = (int) $this->survey->grade;
        $item = ['itemname' => $this->survey->name, 'gradetype' => GRADE_TYPE_NONE];
        if (isset($this->survey->cmidnumber)) {
            $item['idnumber'] = $this->survey->cmidnumber;
        }
        if ($grade > 0) {
            $item = ['gradetype' => GRADE_TYPE_VALUE, 'grademax' => $grade, 'grademin' => 0] + $item;
        } else if ($grade < 0) {
            $item = ['gradetype' => GRADE_TYPE_SCALE, 'scaleid' => -$grade] + $item;
        }
        if ($grades === 'reset') {
            $item['reset'] = true;
            $grades = null;
        }
        return $this->send($grades, $item);
    }

    /**
     * Send the grades of all respondents, or of one person, to the gradebook.
     *
     * @param int $userid User, 0 for all.
     */
    public function update_grades(int $userid = 0): void {
        global $DB;
        if (!$this->survey->grade) {
            $this->update_item();
            return;
        }
        $select = 'academicsurveyid = ? AND submissions > 0' . ($userid ? ' AND userid = ?' : '');
        $params = $userid ? [$this->survey->id, $userid] : [$this->survey->id];
        $userids = $DB->get_fieldset_select('academicsurvey_participants', 'userid', $select, $params);
        $full = $this->full_grade();
        $grades = [];
        foreach ($userids as $id) {
            $grades[$id] = (object) ['userid' => (int) $id, 'rawgrade' => $full];
        }
        if ($userid && !$grades) {
            $grades[$userid] = (object) ['userid' => $userid, 'rawgrade' => null];
        }
        $this->update_item($grades ?: null);
    }

    /**
     * Delete the grade item.
     */
    public function delete_item(): void {
        $this->send(null, ['deleted' => 1]);
    }

    /**
     * Highest grade: the points, or the last item of the scale.
     *
     * @return int
     */
    private function full_grade(): int {
        $grade = (int) $this->survey->grade;
        if ($grade > 0) {
            return $grade;
        }
        $scale = \grade_scale::fetch(['id' => -$grade]);
        return $scale ? count($scale->load_items()) : 0;
    }

    /**
     * Call the gradebook.
     *
     * @param \stdClass[]|null $grades Grades.
     * @param array $item Settings of the grade item.
     * @return int GRADE_UPDATE_OK or GRADE_UPDATE_FAILED.
     */
    private function send(?array $grades, array $item): int {
        $survey = $this->survey;
        return grade_update('mod/academicsurvey', $survey->course, 'mod', 'academicsurvey', $survey->id, 0, $grades, $item);
    }
}
