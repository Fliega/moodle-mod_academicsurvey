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

use mod_academicsurvey\local\schema\definition;

/**
 * Questions as respondents get them.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class browser_definition {
    /**
     * Leave out what respondents should not see, and clean the HTML.
     *
     * @param definition $definition Questions.
     * @param \context $context Context of the survey.
     * @return array
     */
    public static function export(definition $definition, \context $context): array {
        $data = $definition->data;
        // These say who gets a message about which answers.
        unset($data['actions']);
        foreach ($data['pages'] as &$page) {
            foreach ($page['questions'] as &$question) {
                if (isset($question['content'])) {
                    $question['content'] = format_text($question['content'], FORMAT_HTML, ['context' => $context]);
                }
            }
        }
        return $data;
    }
}
