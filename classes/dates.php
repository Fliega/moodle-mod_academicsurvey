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

declare(strict_types=1);

namespace mod_academicsurvey;

use core\activity_dates;

/**
 * Dates shown on the course page and above the survey.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class dates extends activity_dates {
    #[\Override]
    protected function get_dates(): array {
        $now = \core\di::get(\core\clock::class)->time();
        $labels = ['timeopen' => ['opens', 'opened'], 'timeclose' => ['closes', 'closed']];
        $dates = [];
        foreach ($labels as $field => [$future, $past]) {
            $time = (int) ($this->cm->customdata[$field] ?? 0);
            if ($time) {
                $dates[] = [
                    'dataid' => $field,
                    'label' => get_string('activitydate:' . ($time > $now ? $future : $past), 'course'),
                    'timestamp' => $time,
                ];
            }
        }
        return $dates;
    }
}
