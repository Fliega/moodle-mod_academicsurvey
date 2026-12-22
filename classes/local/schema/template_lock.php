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

namespace mod_academicsurvey\local\schema;

/**
 * Keeps the questions of a locked template as they are. More questions can be added around them.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class template_lock {
    /** @var array[] Questions of the template by key, each with the condition of its page. */
    private readonly array $questions;

    /**
     * Constructor.
     *
     * @param definition|null $template Questions of the template, null if nothing is locked.
     */
    public function __construct(?definition $template) {
        $this->questions = $template ? self::read($template) : [];
    }

    /**
     * Keys of the locked questions.
     *
     * @return string[]
     */
    public function keys(): array {
        return array_keys($this->questions);
    }

    /**
     * Find locked questions that were changed or removed.
     *
     * @param definition $definition Questions of the survey.
     * @return problem[]
     */
    public function check(definition $definition): array {
        $problems = [];
        $found = self::read($definition);
        foreach ($this->questions as $key => $question) {
            if (!isset($found[$key])) {
                $problems[] = new problem('pages', 'lockedmissing');
            } else if (json_encode($found[$key]['content']) !== json_encode($question['content'])) {
                // Compared as JSON, because 1 and 1.0 are the same there.
                $problems[] = new problem($found[$key]['path'], 'locked');
            }
        }
        return $problems;
    }

    /**
     * Collect questions. The condition of the page belongs to them, because it can hide them.
     *
     * @param definition $definition Questions.
     * @return array[] By key: the path, and the content to compare.
     */
    private static function read(definition $definition): array {
        $questions = [];
        foreach ($definition->pages() as $p => $page) {
            foreach ($page['questions'] as $q => $question) {
                $questions[$question['key']] = [
                    'path' => "pages.$p.questions.$q",
                    'content' => [$question, $page['visibleIf'] ?? null],
                ];
            }
        }
        return $questions;
    }
}
