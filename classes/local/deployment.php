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
 * How surveys are made from a template in many courses at once.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class deployment {
    /**
     * Constructor.
     *
     * @param int $templateid ID of the template.
     * @param string $name Name of the surveys.
     * @param string $mode Privacy mode.
     * @param int $smallest Smallest group in reports.
     * @param int $timeopen When the surveys open, 0 for at once.
     * @param int $timeclose When they close, 0 for never.
     * @param bool $visible Whether students see them.
     * @param bool $publish Whether people can answer without a teacher publishing the questions.
     * @param bool $linked Whether the same people are to be compared with the survey before from this template.
     * @param bool $again Whether courses that have a survey from this template get another one.
     * @throws \invalid_parameter_exception If a value is not possible.
     */
    public function __construct(
        /** @var int ID of the template. */
        public readonly int $templateid,
        /** @var string Name of the surveys. */
        public readonly string $name,
        /** @var string Privacy mode. */
        public readonly string $mode,
        /** @var int Smallest group in reports. */
        public readonly int $smallest = 5,
        /** @var int When the surveys open, 0 for at once. */
        public readonly int $timeopen = 0,
        /** @var int When they close, 0 for never. */
        public readonly int $timeclose = 0,
        /** @var bool Whether students see them. */
        public readonly bool $visible = true,
        /** @var bool Whether people can answer without a teacher publishing the questions. */
        public readonly bool $publish = true,
        /** @var bool Whether the same people are to be compared with the survey before from this template. */
        public readonly bool $linked = false,
        /** @var bool Whether courses that have a survey from this template get another one. */
        public readonly bool $again = false,
    ) {
        $anonymity = anonymity::tryFrom($mode);
        $isvalid = trim($name) !== '' && \core_text::strlen($name) <= 255
            && $anonymity && $smallest >= $anonymity->smallest_group()
            && !($linked && $anonymity === anonymity::STRICT)
            && $timeopen >= 0 && $timeclose >= 0 && (!$timeclose || $timeclose > $timeopen);
        if (!$isvalid) {
            throw new \invalid_parameter_exception('These settings are not possible.');
        }
    }
}
