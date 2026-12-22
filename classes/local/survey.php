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
 * A survey in a course.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class survey {
    /**
     * Constructor.
     *
     * @param \stdClass $record Record of the academicsurvey table.
     * @param \cm_info $cm Course module.
     * @param \context_module $context Context.
     */
    private function __construct(
        /** @var \stdClass Record of the academicsurvey table. */
        public readonly \stdClass $record,
        /** @var \cm_info Course module. */
        public readonly \cm_info $cm,
        /** @var \context_module Context. */
        public readonly \context_module $context,
    ) {
    }

    /**
     * Load a survey.
     *
     * @param int $cmid ID of the course module.
     * @return self
     */
    public static function from_cmid(int $cmid): self {
        global $DB;
        [, $cm] = get_course_and_cm_from_cmid($cmid, 'academicsurvey');
        $record = $DB->get_record('academicsurvey', ['id' => $cm->instance], '*', MUST_EXIST);
        return new self($record, $cm, \context_module::instance($cm->id));
    }

    /**
     * ID of the survey.
     *
     * @return int
     */
    public function id(): int {
        return (int) $this->record->id;
    }

    /**
     * What is stored about respondents.
     *
     * @return anonymity
     */
    public function anonymity(): anonymity {
        return anonymity::from($this->record->anonymity_mode);
    }

    /**
     * A time as it may be stored. Moodle's log knows when people have submitted, so anonymous surveys only store the day. It
     * is the day in UTC, because midnight in the time zone of the person would say something about them.
     *
     * @param int $time Time.
     * @return int
     */
    public function storable_time(int $time): int {
        return $this->anonymity() === anonymity::STRICT ? $time - $time % DAYSECS : $time;
    }

    /**
     * What the survey offers a person right now.
     *
     * @param int $userid User.
     * @return survey_state
     */
    public function state_for(int $userid): survey_state {
        $now = \core\di::get(\core\clock::class)->time();
        return match (true) {
            !$this->record->active_version_id => survey_state::UNPUBLISHED,
            $this->record->timeopen > $now => survey_state::NOT_OPEN,
            $this->is_answered_by($userid) => survey_state::SUBMITTED,
            $this->record->timeclose && $this->record->timeclose <= $now => survey_state::CLOSED,
            (new quotas($this->record))->has_closed() => survey_state::FULL,
            !$this->is_respondent($userid) => survey_state::NOT_ALLOWED,
            default => survey_state::READY,
        };
    }

    /**
     * Date that belongs to a state.
     *
     * @param survey_state $state State.
     * @return string|null Null if there is none.
     */
    public function state_date(survey_state $state): ?string {
        return match ($state) {
            survey_state::NOT_OPEN => userdate($this->record->timeopen),
            survey_state::CLOSED => userdate($this->record->timeclose),
            default => null,
        };
    }

    /**
     * The response a person can still change.
     *
     * @param int $userid User.
     * @return \stdClass|null Record.
     */
    public function editable_response(int $userid): ?\stdClass {
        $now = \core\di::get(\core\clock::class)->time();
        $isopen = $this->record->timeopen <= $now && (!$this->record->timeclose || $this->record->timeclose > $now);
        $window = (int) $this->record->edit_window_sec;
        if (!$window || !$isopen || $this->anonymity() === anonymity::STRICT || !$this->is_respondent($userid)) {
            return null;
        }
        $response = responses::latest($this->record, $userid, responses::COMPLETED);
        return $response && $now < $response->timesubmitted + $window ? $response : null;
    }

    /**
     * When the time to change a response is over.
     *
     * @param \stdClass $response Record of the response.
     * @return int
     */
    public function editable_until(\stdClass $response): int {
        $end = $response->timesubmitted + $this->record->edit_window_sec;
        return (int) ($this->record->timeclose ? min($end, $this->record->timeclose) : $end);
    }

    /**
     * Whether a person may answer. Guests share one account, so they would all count as the same person.
     *
     * @param int $userid User.
     * @return bool
     */
    public function is_respondent(int $userid): bool {
        return !isguestuser($userid) && has_capability('mod/academicsurvey:submit', $this->context, $userid);
    }

    /**
     * Whether a person has used the only response they have.
     *
     * @param int $userid User.
     * @return bool
     */
    private function is_answered_by(int $userid): bool {
        return !$this->record->allow_multiple && responses::submissions($this->id(), $userid) > 0;
    }
}
