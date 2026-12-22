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
use mod_academicsurvey\local\responses;
use mod_academicsurvey\local\survey;

/**
 * The responses a report uses, and whether something about them can be shown.
 *
 * A filter divides the responses. What is left out can be worked out from the results with and without the filter, so it has to
 * be large enough too. In surveys without names, a report uses one property of the responses at a time and only periods that
 * the server has made. Several properties together would lead to small groups that no single report shows.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class sample {
    /** @var string Part of the responses that the filter leaves out. */
    private const REST = 'rest';

    /** @var \stdClass[] All submitted responses by ID. */
    private readonly array $all;

    /** @var string[] Part to which a response belongs, by ID of the response. */
    private readonly array $parts;

    /** @var string The part that the report uses. */
    private readonly string $chosen;

    /** @var \stdClass[] The responses that the report uses, by ID. */
    public readonly array $responses;

    /** @var int Smallest group to show. */
    public readonly int $limit;

    /**
     * Constructor.
     *
     * @param survey $survey The survey.
     * @param filter $filter Which responses to use.
     * @param bool $splits Whether the report also divides the responses into groups.
     * @throws \invalid_parameter_exception If the survey does not allow this filter.
     */
    public function __construct(
        /** @var survey The survey. */
        private readonly survey $survey,
        filter $filter,
        bool $splits = false,
    ) {
        global $DB;
        $isnamed = $survey->anonymity() === anonymity::IDENTIFIED;
        if (!$isnamed && ($filter->has_people() || $filter->count() + (int) $splits > 1)) {
            throw new \invalid_parameter_exception('This survey allows only one filter or comparison at a time.');
        }
        $this->limit = small_groups::limit($survey);
        $this->all = $DB->get_records(
            'academicsurvey_responses',
            ['academicsurveyid' => $survey->id(), 'status' => responses::COMPLETED],
            'id',
            'id, version_id, userid, duration_sec, quality_flags, timesubmitted'
        );
        $this->chosen = "$filter->from-$filter->until";
        $this->parts = !$isnamed && $filter->has_period() ? $this->by_period() : $this->by_filter($filter);
        $this->responses = array_filter($this->all, fn(\stdClass $response): bool => $this->parts[$response->id] === $this->chosen);
    }

    /**
     * Number of all submitted responses, whatever the filter is.
     *
     * @return int
     */
    public function total(): int {
        return count($this->all);
    }

    /**
     * Whether results about some responses can be shown. Nothing can be if too few are in the sample, or if too few are left
     * out by the filter.
     *
     * @param array $ids Responses as keys, also those that are not in the sample.
     * @return bool
     */
    public function is_visible(array $ids): bool {
        $sizes = array_count_values(array_intersect_key($this->parts, $ids));
        return small_groups::visible($sizes, $this->limit)[$this->chosen] ?? true;
    }

    /**
     * Whether results about the whole sample can be shown.
     *
     * @return bool
     */
    public function is_large_enough(): bool {
        return $this->is_visible($this->all);
    }

    /**
     * Periods with enough responses. Each starts where the last one ends.
     *
     * @return int[][] Start of the first and of the last day of each.
     */
    public function periods(): array {
        $days = [];
        foreach ($this->all as $response) {
            $day = self::day((int) $response->timesubmitted);
            $days[$day] = ($days[$day] ?? 0) + 1;
        }
        ksort($days);
        $periods = [];
        $count = 0;
        $from = null;
        foreach ($days as $day => $responses) {
            $from ??= $day;
            $count += $responses;
            if ($count >= $this->limit) {
                $periods[] = [$from, $day];
                $count = 0;
                $from = null;
            }
        }
        // The days after the last period belong to it until there are enough responses.
        if ($from !== null && $periods) {
            $periods[array_key_last($periods)][1] = array_key_last($days);
        }
        return $periods;
    }

    /**
     * Divide the responses into periods.
     *
     * @return string[] Period by ID of the response.
     * @throws \invalid_parameter_exception If the period of the filter is none of them.
     */
    private function by_period(): array {
        $periods = $this->periods();
        $names = array_map(static fn(array $period): string => "$period[0]-$period[1]", $periods);
        if (!in_array($this->chosen, $names, true)) {
            throw new \invalid_parameter_exception('This period is not possible.');
        }
        $parts = [];
        foreach ($this->all as $id => $response) {
            $day = self::day((int) $response->timesubmitted);
            $parts[$id] = self::REST;
            foreach ($periods as $i => [$from, $until]) {
                if ($day >= $from && $day <= $until) {
                    $parts[$id] = $names[$i];
                }
            }
        }
        return $parts;
    }

    /**
     * Divide the responses into those that pass the filter and the rest.
     *
     * @param filter $filter The filter.
     * @return string[] Part by ID of the response.
     */
    private function by_filter(filter $filter): array {
        $allowed = [];
        foreach ([people::GROUP => $filter->group, people::COHORT => $filter->cohort] as $dimension => $id) {
            if ($id) {
                $people = new people($this->survey);
                if (!isset($people->names($dimension)[$id])) {
                    throw new \invalid_parameter_exception('This group is not possible.');
                }
                $allowed[] = $people->members($dimension, [$id]);
            }
        }
        $parts = [];
        foreach ($this->all as $id => $response) {
            $isin = $filter->accepts($response);
            foreach ($allowed as $members) {
                $isin = $isin && isset($members[(int) $response->userid]);
            }
            $parts[$id] = $isin ? $this->chosen : self::REST;
        }
        return $parts;
    }

    /**
     * Start of a day in UTC. Anonymous surveys store nothing more exact.
     *
     * @param int $time Time.
     * @return int
     */
    private static function day(int $time): int {
        return $time - $time % DAYSECS;
    }
}
