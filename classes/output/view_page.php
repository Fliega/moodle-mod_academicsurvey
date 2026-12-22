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

namespace mod_academicsurvey\output;

use mod_academicsurvey\local\survey;
use mod_academicsurvey\local\survey_state;

/**
 * Start page of a survey.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class view_page implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param survey $survey The survey.
     * @param int $userid Who looks at it.
     */
    public function __construct(
        /** @var survey The survey. */
        private readonly survey $survey,
        /** @var int Who looks at it. */
        private readonly int $userid,
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        $state = $this->survey->state_for($this->userid);
        $ready = $state === survey_state::READY;
        return [
            'cmid' => (int) $this->survey->cm->id,
            'ready' => $ready,
            'message' => $ready ? '' : $this->message($state),
            'notice' => $ready ? $this->survey->anonymity()->notice() : '',
        ];
    }

    /**
     * Explain why there is nothing to answer.
     *
     * @param survey_state $state State of the survey.
     * @return string
     */
    private function message(survey_state $state): string {
        $name = 'state:' . $state->value;
        if ($state === survey_state::UNPUBLISHED && $this->can_build()) {
            $name .= '_build';
        }
        $time = match ($state) {
            survey_state::NOT_OPEN => userdate($this->survey->record->timeopen),
            survey_state::CLOSED => userdate($this->survey->record->timeclose),
            default => null,
        };
        return get_string($name, 'mod_academicsurvey', $time);
    }

    /**
     * Whether the person may edit the questions.
     *
     * @return bool
     */
    private function can_build(): bool {
        return has_capability('mod/academicsurvey:build', $this->survey->context, $this->userid);
    }
}
