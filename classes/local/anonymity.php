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
 * How much a survey stores about the person who answers.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
enum anonymity: string {
    // Responses carry the user ID.
    case IDENTIFIED = 'identified';

    // Responses carry a key that only this site can compute. They are still personal data.
    case PSEUDONYMOUS = 'pseudonymous';

    // Nothing in a response leads to a person.
    case STRICT = 'strict_anonymous';

    /**
     * Names of all modes.
     *
     * @return string[] Names by value.
     */
    public static function menu(): array {
        $menu = [];
        foreach (self::cases() as $mode) {
            $menu[$mode->value] = get_string('anonymity_mode:' . $mode->value, 'mod_academicsurvey');
        }
        return $menu;
    }

    /**
     * What respondents are told before they start.
     *
     * @return string
     */
    public function notice(): string {
        return get_string('anonymitynotice:' . $this->value, 'mod_academicsurvey');
    }

    /**
     * Smallest group size that may be configured for reports.
     *
     * @return int
     */
    public function smallest_group(): int {
        return $this === self::IDENTIFIED ? 1 : 3;
    }
}
