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

use mod_academicsurvey\local\quality_checker;

/**
 * Which responses a report uses.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class filter {
    /** Only responses without a quality flag. */
    public const GOOD = 'good';

    /** Only responses with a quality flag. */
    public const FLAGGED = 'flagged';

    /**
     * Constructor.
     *
     * @param string $quality GOOD, FLAGGED or empty for all.
     * @param int $group Group of the course, 0 for all.
     * @param int $cohort Cohort, 0 for all.
     * @param int $from Start of the first day in UTC, 0 for no limit.
     * @param int $until Start of the last day in UTC, 0 for no limit.
     * @throws \invalid_parameter_exception If a value is not possible.
     */
    public function __construct(
        /** @var string GOOD, FLAGGED or empty for all. */
        public readonly string $quality = '',
        /** @var int Group of the course, 0 for all. */
        public readonly int $group = 0,
        /** @var int Cohort, 0 for all. */
        public readonly int $cohort = 0,
        /** @var int Start of the first day in UTC, 0 for no limit. */
        public readonly int $from = 0,
        /** @var int Start of the last day in UTC, 0 for no limit. */
        public readonly int $until = 0,
    ) {
        if (!in_array($quality, ['', self::GOOD, self::FLAGGED], true) || $from % DAYSECS || $until % DAYSECS) {
            throw new \invalid_parameter_exception('This filter is not possible.');
        }
    }

    /**
     * Whether it is limited to some days.
     *
     * @return bool
     */
    public function has_period(): bool {
        return $this->from || $this->until;
    }

    /**
     * Whether it asks who the respondents are.
     *
     * @return bool
     */
    public function has_people(): bool {
        return $this->group || $this->cohort;
    }

    /**
     * How many properties of the responses it uses.
     *
     * @return int
     */
    public function count(): int {
        return count(array_filter([$this->quality !== '', $this->group, $this->cohort, $this->has_period()]));
    }

    /**
     * Whether a response passes the parts that need nothing but its record.
     *
     * @param \stdClass $response Record.
     * @return bool
     */
    public function accepts(\stdClass $response): bool {
        $isgood = $response->quality_flags === quality_checker::NONE;
        return ($this->quality === '' || $isgood === ($this->quality === self::GOOD))
            && $response->timesubmitted >= $this->from
            && (!$this->until || $response->timesubmitted < $this->until + DAYSECS);
    }
}
