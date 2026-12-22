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

use mod_academicsurvey\local\logic\expression;
use mod_academicsurvey\local\schema\definition;

/**
 * Leaves out questions because of limits that are reached.
 *
 * The limits become conditions of pages and questions. So the browser and the server need no other rules for them.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class quota_gate {
    /**
     * Add the conditions.
     *
     * @param definition $definition Questions.
     * @param \stdClass[] $quotas Limits that are reached.
     * @return definition
     */
    public static function apply(definition $definition, array $quotas): definition {
        $data = $definition->data;
        foreach ($quotas as $quota) {
            $rule = json_decode($quota->rule_json, true);
            $data['pages'] = match (quota_action::from($quota->action_on_full)) {
                quota_action::HIDE => self::hide_page($data['pages'], (string) $quota->page_id, $rule),
                quota_action::SKIP => self::hide_after($data['pages'], self::last_question($definition, $rule), $rule),
                // The survey is not offered at all.
                quota_action::CLOSE => $data['pages'],
            };
        }
        return $quotas ? new definition($data) : $definition;
    }

    /**
     * Hide a page.
     *
     * @param array[] $pages Pages.
     * @param string $id ID of the page.
     * @param mixed $rule For whom, or null for everybody.
     * @return array[]
     */
    private static function hide_page(array $pages, string $id, mixed $rule): array {
        foreach ($pages as &$page) {
            if ($page['id'] === $id) {
                $page['visibleIf'] = self::except($page['visibleIf'] ?? null, $rule);
            }
        }
        return $pages;
    }

    /**
     * Hide all questions after a certain one.
     *
     * @param array[] $pages Pages.
     * @param int $last Number of the last question that stays, -1 for none.
     * @param mixed $rule For whom, or null for everybody.
     * @return array[]
     */
    private static function hide_after(array $pages, int $last, mixed $rule): array {
        $position = 0;
        foreach ($pages as &$page) {
            foreach ($page['questions'] as &$question) {
                if ($position++ > $last) {
                    $question['logic']['visibleIf'] = self::except($question['logic']['visibleIf'] ?? null, $rule);
                }
            }
        }
        return $pages;
    }

    /**
     * Number of the last question a rule depends on.
     *
     * @param definition $definition Questions.
     * @param mixed $rule Rule.
     * @return int -1 if it depends on none.
     */
    private static function last_question(definition $definition, mixed $rule): int {
        $positions = array_flip(array_keys($definition->questions));
        $last = -1;
        foreach (expression::names($rule) as $name) {
            // A formula can only use the fields above it, so this ends.
            $last = max($last, isset($definition->formulas[$name])
                ? self::last_question($definition, $definition->formulas[$name])
                : $positions[preg_split('/[.:]/', $name)[0]] ?? -1);
        }
        return $last;
    }

    /**
     * A condition that leaves some people out.
     *
     * @param mixed $condition Condition so far, or null.
     * @param mixed $rule Whom to leave out, or null for everybody.
     * @return mixed
     */
    private static function except(mixed $condition, mixed $rule): mixed {
        $others = $rule === null ? false : ['!' => [$rule]];
        return $condition === null ? $others : ['and' => [$condition, $others]];
    }
}
