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
use mod_academicsurvey\local\schema\question_type;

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
     * Leave out what respondents should not see, clean the HTML, and add what only the server knows about files.
     *
     * @param definition $definition Questions.
     * @param survey $survey The survey.
     * @return array
     */
    public static function export(definition $definition, survey $survey): array {
        $data = $definition->data;
        // These say who gets a message about which answers, and whom the survey has enough of.
        unset($data['actions'], $data['quotas']);
        foreach ($data['pages'] as &$page) {
            foreach ($page['questions'] as &$question) {
                $question = self::prepare($question, $survey);
            }
        }
        return $data;
    }

    /**
     * Prepare a question.
     *
     * @param array $question Question.
     * @param survey $survey The survey.
     * @return array
     */
    private static function prepare(array $question, survey $survey): array {
        switch (question_type::from($question['type'])) {
            case question_type::SECTION_INFO:
                if (isset($question['content'])) {
                    $question['content'] = format_text($question['content'], FORMAT_HTML, ['context' => $survey->context]);
                }
                break;
            case question_type::HOTSPOT:
                $image = $question['config']['image'] ?? '';
                if ($image !== '') {
                    $question['config']['image'] = (new images($survey))->url($image);
                }
                break;
            case question_type::FILE_UPLOAD:
                $question['config']['maxBytes'] = (new uploads($survey))->max_bytes($question);
                $types = (new \core_form\filetypes_util())->expand($question['config']['types'] ?? []);
                // Browsers know extensions, but not Moodle's groups of types.
                $question['config']['types'] = $types === ['*'] ? [] : array_values($types);
                break;
        }
        return $question;
    }
}
