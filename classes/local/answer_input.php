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
 * What the browser sends when answers are saved or submitted. Nothing in it can be trusted.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class answer_input {
    /** @var int Largest size of the answers in bytes. */
    private const MAX_BYTES = 2000000;

    /** @var array Answers by key. */
    public readonly array $answers;

    /**
     * Constructor.
     *
     * @param int $versionid Version that was answered.
     * @param string $json Answers by key, as JSON.
     * @param int $duration Seconds the person has spent so far.
     * @param string[] $params Parameters in the address of the page, by name.
     * @throws \invalid_parameter_exception If the answers are no JSON object, or too large.
     */
    public function __construct(
        /** @var int Version that was answered. */
        public readonly int $versionid,
        string $json,
        /** @var int Seconds the person has spent so far. */
        public readonly int $duration = 0,
        /** @var string[] Parameters in the address of the page, by name. */
        public readonly array $params = [],
    ) {
        $answers = strlen($json) > self::MAX_BYTES ? null : json_decode($json, true, 16);
        if (!is_array($answers)) {
            throw new \invalid_parameter_exception('The answers cannot be read.');
        }
        $this->answers = $answers;
    }
}
