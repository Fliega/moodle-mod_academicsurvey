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

use mod_academicsurvey\local\logic\piping;
use mod_academicsurvey\local\logic\text_format;
use mod_academicsurvey\local\schema\context_field;
use mod_academicsurvey\local\schema\definition;

/**
 * What a survey may know about the course and the person who answers.
 *
 * The privacy mode decides. It can change after a version was published, so it is checked again here.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class person_context {
    /** @var int Longest value in characters. */
    private const MAX_LENGTH = 255;

    /**
     * Constructor.
     *
     * @param survey $survey The survey.
     * @param int $userid The person.
     * @param persona|null $persona Role and group to use instead of those of the person, for testing.
     */
    public function __construct(
        /** @var survey The survey. */
        private readonly survey $survey,
        /** @var int The person. */
        private readonly int $userid,
        /** @var persona|null Role and group to use instead of those of the person, for testing. */
        private readonly ?persona $persona = null,
    ) {
    }

    /**
     * Texts for the placeholders that a survey uses.
     *
     * @param definition $definition Questions.
     * @param bool $courseonly Whether to leave out everything about the person.
     * @return string[] By name of the {@see context_field}.
     */
    public function placeholders(definition $definition, bool $courseonly = false): array {
        $texts = [];
        foreach (piping::names(json_encode($definition->data, JSON_THROW_ON_ERROR)) as $name) {
            $field = context_field::tryFrom($name);
            if ($field && (!$courseonly || $field->is_about_course())) {
                $texts[$name] = $this->text($field);
            }
        }
        return $texts;
    }

    /**
     * Values of the hidden variables. Those without a value are left out, so they count as unanswered.
     *
     * @param definition $definition Questions.
     * @param string[] $params Parameters of the address by name, as the browser sent them.
     * @param array $stored Values that were stored with a draft or a response, by key.
     * @return string[] By key.
     */
    public function hidden(definition $definition, array $params, array $stored = []): array {
        $values = [];
        foreach ($definition->hidden() as $variable) {
            $value = $variable['source'] === 'url_param'
                ? $this->param($variable, $params, $stored)
                : $this->text(context_field::tryFrom($variable['field'] ?? ''));
            $value = $value === '' ? $variable['default'] ?? '' : $value;
            if ($value !== '') {
                $values[$variable['key']] = $value;
            }
        }
        return $values;
    }

    /**
     * Value from the address of the page. A link for one person would identify them, so anonymous surveys ignore it.
     *
     * @param array $variable Hidden variable.
     * @param string[] $params Parameters by name.
     * @param array $stored Stored values by key.
     * @return string
     */
    private function param(array $variable, array $params, array $stored): string {
        if ($this->survey->anonymity() === anonymity::STRICT) {
            return '';
        }
        $value = $params[$variable['param'] ?? $variable['key']] ?? $stored[$variable['key']] ?? '';
        return \core_text::substr(text_format::line($value) ?? '', 0, self::MAX_LENGTH);
    }

    /**
     * Value of a field.
     *
     * @param context_field|null $field Field.
     * @return string Plain text. Empty if there is nothing, or if the survey may not use it.
     */
    private function text(?context_field $field): string {
        if (!$field?->is_allowed($this->survey->anonymity())) {
            return '';
        }
        $course = $this->survey->cm->get_course();
        $text = match ($field) {
            context_field::COURSE_SHORTNAME => $this->plain($course->shortname),
            context_field::COURSE_FULLNAME => $this->plain($course->fullname),
            context_field::USER_COHORT => $this->cohorts(),
            context_field::USER_GROUP => $this->groups(),
            context_field::USER_ROLE => $this->roles(),
            context_field::USER_LANG => $this->user()->lang,
            context_field::USER_FIRSTNAME => $this->user()->firstname,
            context_field::USER_FULLNAME => fullname($this->user()),
        };
        return \core_text::substr($text, 0, self::MAX_LENGTH);
    }

    /**
     * Apply filters to a name, without escaping it.
     *
     * @param string $name Name.
     * @return string
     */
    private function plain(string $name): string {
        return format_string($name, true, ['context' => $this->survey->context, 'escape' => false]);
    }

    /**
     * Record of the person.
     *
     * @return \stdClass
     */
    private function user(): \stdClass {
        return \core_user::get_user($this->userid, '*', MUST_EXIST);
    }

    /**
     * Names of the cohorts the person may know about.
     *
     * @return string
     */
    private function cohorts(): string {
        global $CFG;
        require_once($CFG->dirroot . '/cohort/lib.php');
        return $this->join(array_column(cohort_get_user_cohorts($this->userid), 'name'));
    }

    /**
     * Names of the groups the person may know about.
     *
     * @return string
     */
    private function groups(): string {
        if ($this->persona) {
            return $this->plain($this->persona->group);
        }
        $ids = groups_get_user_groups((int) $this->survey->record->course, $this->userid)[0] ?? [];
        return $this->join(array_map(static fn($id): string => (string) groups_get_group_name($id), $ids));
    }

    /**
     * Names of the roles in the course.
     *
     * @return string
     */
    private function roles(): string {
        if ($this->persona) {
            return $this->plain($this->persona->role);
        }
        $context = \context_course::instance($this->survey->record->course);
        $roles = get_user_roles($context, $this->userid, false);
        $names = array_map(static fn(\stdClass $role): string => role_get_name($role, $context, ROLENAME_ALIAS), $roles);
        return $this->join(array_unique($names));
    }

    /**
     * Join names in a fixed order.
     *
     * @param string[] $names Names.
     * @return string
     */
    private function join(array $names): string {
        \core_collator::asort($names);
        return implode(', ', array_map($this->plain(...), $names));
    }
}
