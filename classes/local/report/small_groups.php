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
     * @param int|int[] $limit Smallest group to show, for all or by key of the group.
     * @return bool[] By key of the group.
     */
    public static function visible(array $sizes, int|array $limit): array {
        $limits = is_array($limit) ? $limit : array_fill_keys(array_keys($sizes), $limit);
        $hidden = array_filter(
            $sizes,
            static fn(int $size, int|string $key): bool => $size > 0 && $size < $limits[$key],
            ARRAY_FILTER_USE_BOTH
        );
        if ($hidden) {
            $others = array_filter(array_diff_key($sizes, $hidden));
            asort($others);
            foreach ($others as $key => $size) {
                if (self::is_enough($hidden, $limits)) {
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
     * Whether the total of all groups can be shown next to the visible ones. If not even all groups together are enough to hide
     * the small ones, the total would show them.
     *
     * @param int[] $sizes Number of people by key of the group.
     * @param int[] $limits Smallest group to show by key of the group.
     * @return bool
     */
    public static function is_total_visible(array $sizes, array $limits): bool {
        $hidden = array_diff_key($sizes, array_filter(self::visible($sizes, $limits)));
        return !$hidden || self::is_enough($hidden, $limits);
    }

    /**
     * Whether hidden groups protect each other.
     *
     * @param int[] $hidden Number of people by key of the group.
     * @param int[] $limits Smallest group to show by key of the group.
     * @return bool
     */
    private static function is_enough(array $hidden, array $limits): bool {
        return count($hidden) > 1 && array_sum($hidden) >= max(array_intersect_key($limits, $hidden));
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
