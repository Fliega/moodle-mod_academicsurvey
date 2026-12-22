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

namespace mod_academicsurvey\local\export;

use mod_academicsurvey\local\report\crosstab;
use mod_academicsurvey\local\report\item;
use mod_academicsurvey\local\report\small_groups;

/**
 * Finds answers of few people to a question with choices.
 *
 * A row shows everything somebody has answered. Who knows that a person gave a rare answer would find the row, and with it all
 * other answers. So rows hide the same groups as a comparison does. People without an answer are a group as well.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class rare_answers {
    /** Key of the group without an answer. */
    public const NONE = '';

    /** @var array[] Responses as keys, by key of the option or of the group of scores. */
    private readonly array $members;

    /** @var string[] Keys of the groups to hide. */
    public readonly array $hidden;

    /**
     * Constructor.
     *
     * @param item $item Item with choices or scores.
     * @param array[] $answers Its values by ID of the response.
     * @param array $responses All responses by ID.
     * @param int $limit Smallest group to show.
     */
    public function __construct(
        item $item,
        array $answers,
        /** @var array All responses by ID. */
        private readonly array $responses,
        /** @var int Smallest group to show. */
        private readonly int $limit,
    ) {
        [, $members] = crosstab::split($item, $answers);
        $members[self::NONE] = array_diff_key($responses, ...array_values($members));
        $this->members = $members;
        $sizes = array_map('count', $members);
        $visible = $item->exclusive
            ? small_groups::visible($sizes, $limit)
            : small_groups::visible_overlapping($sizes, count($responses), $limit);
        $this->hidden = array_map('strval', array_keys(array_filter($visible, static fn(bool $isvisible): bool => !$isvisible)));
    }

    /**
     * Put hidden options together, for questions with several answers. A single one would be easy to guess, because the others
     * are shown. So there are at least two, and together they are of enough people.
     *
     * @return array|null Keys of the options, and responses as keys that have any of them. Null if there is no such group.
     */
    public function together(): ?array {
        $sizes = array_filter(array_map('count', $this->members));
        asort($sizes);
        $keys = array_values(array_filter($this->hidden, static fn(string $key): bool => isset($sizes[$key])));
        $union = array_replace([], ...array_values(array_intersect_key($this->members, array_flip($keys))));
        foreach (array_keys($sizes) as $key) {
            if (count($keys) > 1 && count($union) >= $this->limit) {
                break;
            }
            if (!in_array((string) $key, $keys, true)) {
                $keys[] = (string) $key;
                $union += $this->members[$key];
            }
        }
        $others = count($this->responses) - count($union);
        return count($keys) > 1 && count($union) >= $this->limit && $others >= $this->limit
            ? [$keys, $union]
            : null;
    }
}
