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

use mod_academicsurvey\local\survey;

/**
 * Decides which groups are large enough to be shown.
 *
 * Hiding only the small groups is not enough: whoever knows the total and all other groups can work out the hidden one. So the
 * hidden groups are always at least two, and together as large as a group that may be shown.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class small_groups {
    /**
     * Smallest group a survey shows.
     *
     * @param survey $survey The survey.
     * @return int
     */
    public static function limit(survey $survey): int {
        return max((int) $survey->record->kanonymity_min, $survey->anonymity()->smallest_group());
    }

    /**
     * Which groups can be shown, if everybody is in exactly one of them. Empty groups can always be.
     *
     * @param int[] $sizes Number of people by key of the group.
     * @param int $limit Smallest group to show.
     * @return bool[] By key of the group.
     */
    public static function visible(array $sizes, int $limit): array {
        $hidden = array_filter($sizes, static fn(int $size): bool => $size > 0 && $size < $limit);
        if ($hidden) {
            $others = array_filter(array_diff_key($sizes, $hidden));
            asort($others);
            foreach ($others as $key => $size) {
                if (count($hidden) > 1 && array_sum($hidden) >= $limit) {
                    break;
                }
                $hidden[$key] = $size;
            }
        }
        $visible = [];
        foreach (array_keys($sizes) as $key) {
            $visible[$key] = !isset($hidden[$key]);
        }
        return $visible;
    }

    /**
     * Which groups can be shown, if people can be in several of them. Then everybody outside of a group is a group as well.
     *
     * @param int[] $sizes Number of people by key of the group.
     * @param int $total Number of people in total.
     * @param int $limit Smallest group to show.
     * @return bool[] By key of the group.
     */
    public static function visible_overlapping(array $sizes, int $total, int $limit): array {
        return array_map(
            static fn(int $size): bool => self::visible(['in' => $size, 'out' => $total - $size], $limit)['in'],
            $sizes
        );
    }
}
