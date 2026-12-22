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
 * Compares the answers of groups.
 *
 * Both sides need enough people: the columns, and the rows as well. If only one person has chosen the option of a row, the row
 * would show what else this person has answered.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class crosstab {
    /** @var string Group of those who did not answer or are in none of the groups. */
    private const NONE = 'none';

    /** @var catalog What the survey asks. */
    private readonly catalog $catalog;

    /** @var answers Answers. */
    private readonly answers $answers;

    /**
     * Constructor.
     *
     * @param survey $survey The survey.
     */
    public function __construct(
        /** @var survey The survey. */
        private readonly survey $survey,
    ) {
        $this->catalog = new catalog($survey);
        $this->answers = new answers($survey);
    }

    /**
     * Compare.
     *
     * @param string $itemid Item to compare, for the rows.
     * @param string $split Item, groups or cohorts, for the columns.
     * @param filter $filter Which responses to use.
     * @return array
     * @throws \invalid_parameter_exception If these cannot be compared.
     */
    public function get(string $itemid, string $split, filter $filter): array {
        $item = $this->catalog->item($itemid);
        if (!$item->kind->can_compare() || $itemid === $split) {
            throw new \invalid_parameter_exception('This cannot be compared.');
        }
        $sample = new sample($this->survey, $filter, true);
        $answers = $this->answers->of($item);
        $result = ['kind' => $item->kind->value, 'limit' => $sample->limit];
        if (!$sample->is_large_enough() || !$sample->is_visible($answers)) {
            return $result + ['status' => 'few', 'groups' => [], 'rows' => [], 'mean' => null, 'answered' => 0];
        }
        $answers = array_intersect_key($answers, $sample->responses);
        [$names, $members, $exclusive] = $this->groups($split, $answers, $sample);
        $visible = $this->visible($members, $exclusive, count($answers), $sample->limit);
        $groups = [];
        foreach ($names as $key => $name) {
            $own = array_intersect_key($answers, $members[$key]);
            $groups[] = [
                'key' => (string) $key,
                'label' => $name,
                'hidden' => !$visible[$key],
                'answered' => $visible[$key] ? count($own) : null,
                'mean' => $visible[$key] ? self::mean($item, $own) : null,
            ];
        }
        return $result + [
            'status' => $answers ? 'ready' : 'empty',
            'groups' => $groups,
            'rows' => $this->rows($item, $answers, array_intersect_key($members, array_filter($visible)), $names, $sample->limit),
            'mean' => self::mean($item, $answers),
            'answered' => count($answers),
        ];
    }

    /**
     * Rows of the table: how many people of each group chose an option.
     *
     * @param item $item The item.
     * @param array[] $answers Its values by ID of the response.
     * @param array[] $groups Members of the groups that can be shown, by key of the group.
     * @param string[] $names Names of all groups by key.
     * @param int $limit Smallest group to show.
     * @return array[]
     */
    private function rows(item $item, array $answers, array $groups, array $names, int $limit): array {
        if ($item->kind === item_kind::NUMBER) {
            return [];
        }
        [$options, $members] = self::split($item, $answers);
        $visible = $this->visible($members, $item->exclusive, count($answers), $limit);
        $rows = [];
        foreach ($options as $key => $label) {
            $cells = array_map(static fn($group): ?int => $visible[$key] && isset($groups[$group])
                ? count(array_intersect_key($members[$key], $groups[$group]))
                : null, array_keys($names));
            $rows[] = [
                'key' => (string) $key,
                'label' => $label,
                'hidden' => !$visible[$key],
                'answered' => $visible[$key] ? count($members[$key]) : null,
                'cells' => $cells,
            ];
        }
        return $rows;
    }

    /**
     * Which groups can be shown.
     *
     * @param array[] $members Responses as keys, by key of the group.
     * @param bool $exclusive Whether every response is in one group only.
     * @param int $total Number of all responses.
     * @param int $limit Smallest group to show.
     * @return bool[] By key of the group.
     */
    private function visible(array $members, bool $exclusive, int $total, int $limit): array {
        $sizes = array_map('count', $members);
        return $exclusive
            ? small_groups::visible($sizes, $limit)
            : small_groups::visible_overlapping($sizes, $total, $limit);
    }

    /**
     * Divide the responses for the columns.
     *
     * @param string $split Item, groups or cohorts.
     * @param array[] $answers Responses that count, by ID.
     * @param sample $sample Responses with their users.
     * @return array Names by key, responses as keys by key, and whether every response is in one group only.
     */
    private function groups(string $split, array $answers, sample $sample): array {
        if (in_array($split, [people::GROUP, people::COHORT], true)) {
            $people = new people($this->survey);
            $names = $people->names($split);
            if (!$names) {
                throw new \invalid_parameter_exception('There are no such groups.');
            }
            $places = $people->members($split, array_keys($names));
            $values = [];
            foreach (array_keys($answers) as $id) {
                $values[$id] = $places[(int) $sample->responses[$id]->userid] ?? [];
            }
            $members = self::sort_in($names, $values);
            $exclusive = false;
        } else {
            $item = $this->catalog->item($split);
            if (!$item->kind->can_split()) {
                throw new \invalid_parameter_exception('This does not make groups.');
            }
            [$names, $members] = self::split($item, array_intersect_key($this->answers->of($item), $answers));
            $exclusive = $item->exclusive;
        }
        $rest = array_diff_key($answers, ...array_values($members));
        if ($rest) {
            $names[self::NONE] = get_string(isset($people) ? 'report:nogroup' : 'report:noanswer', 'mod_academicsurvey');
            $members[self::NONE] = $rest;
        }
        return [$names, $members, $exclusive];
    }

    /**
     * Divide responses by their answer.
     *
     * @param item $item The item.
     * @param array[] $answers Its values by ID of the response.
     * @return array Names by key, and responses as keys by key.
     */
    private static function split(item $item, array $answers): array {
        if ($item->kind === item_kind::SCORE) {
            $names = summary::score_groups();
            $answers = array_map(static fn(array $scores): array => array_map(summary::score_group(...), $scores), $answers);
        } else {
            $names = $item->options;
        }
        return [$names, self::sort_in($names, $answers)];
    }

    /**
     * Put responses into groups.
     *
     * @param string[] $names Names of the groups by key.
     * @param array[] $values Keys of groups by ID of the response.
     * @return array[] Responses as keys, by key of the group.
     */
    private static function sort_in(array $names, array $values): array {
        $members = array_fill_keys(array_keys($names), []);
        foreach ($values as $id => $keys) {
            foreach ($keys as $key) {
                if (isset($members[$key])) {
                    $members[$key][$id] = true;
                }
            }
        }
        return $members;
    }

    /**
     * The number that sums up a group.
     *
     * @param item $item The item.
     * @param array[] $answers Its values by ID of the response.
     * @return float|null Average, or the Net Promoter Score. Null for choices.
     */
    private static function mean(item $item, array $answers): ?float {
        return match ($item->kind) {
            item_kind::NUMBER => summary::mean(array_merge(...array_values($answers))),
            item_kind::SCORE => summary::net_score(array_merge(...array_values($answers))),
            default => null,
        };
    }
}
