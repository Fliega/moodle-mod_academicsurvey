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
 * Keys that stand for the respondents of pseudonymous surveys.
 *
 * A key is the same for all surveys of a panel, or else for one survey only. It needs the secret of the site, so it cannot be
 * computed from a backup or an export.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class respondent {
    /** Name of the setting with the secret. */
    private const SECRET = 'respondentsecret';

    /**
     * Create the secret of the site, unless there is one. Without the old secret, existing keys lead to nobody.
     */
    public static function create_secret(): void {
        if (!get_config('mod_academicsurvey', self::SECRET)) {
            set_config(self::SECRET, bin2hex(random_bytes(32)), 'mod_academicsurvey');
        }
    }

    /**
     * Key of a person in a survey.
     *
     * @param int $userid User.
     * @param int $surveyid ID of the survey.
     * @param string|null $panel Panel of the survey.
     * @return string 64 characters.
     * @throws \coding_exception If the site has no secret.
     */
    public static function hash(int $userid, int $surveyid, ?string $panel): string {
        $secret = get_config('mod_academicsurvey', self::SECRET);
        if (!$secret) {
            throw new \coding_exception('The secret for the keys of respondents is missing.');
        }
        $scope = $panel ? "panel:$panel" : "survey:$surveyid";
        return hash_hmac('sha256', "$scope:$userid", $secret);
    }

    /**
     * Name for a row of the report index that says nothing about its place in the table. Rows of one response are next to each
     * other there.
     *
     * @param int $id ID of the row.
     * @return string 32 characters.
     */
    public static function reference(int $id): string {
        return substr(hash('sha256', 'answer:' . self::hash($id, 0, null)), 0, 32);
    }

    /**
     * Number from which the random order of options is worked out. It stays the same for a person, on every device, without
     * being stored. The key of the person cannot be read from it.
     *
     * @param int $userid User.
     * @param int $surveyid ID of the survey.
     * @return int
     */
    public static function seed(int $userid, int $surveyid): int {
        return (int) hexdec(substr(hash('sha256', 'order:' . self::hash($userid, $surveyid, null)), 0, 7));
    }
}
