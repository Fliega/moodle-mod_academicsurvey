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

namespace mod_academicsurvey\local\export;

use core_user\fields;
use mod_academicsurvey\local\anonymity;
use mod_academicsurvey\local\quality_checker;
use mod_academicsurvey\local\report\filter;
use mod_academicsurvey\local\report\item;
use mod_academicsurvey\local\report\item_kind;
use mod_academicsurvey\local\report\people;
use mod_academicsurvey\local\report\sample;
use mod_academicsurvey\local\survey;

/**
 * The responses in an export, and what it says about those who wrote them.
 *
 * Without names, that is only the quality of a response. Times, versions and pseudonyms are missing, because Moodle's log or
 * other surveys could lead from them to a person.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class respondents {
    /** @var sample Responses of the report. */
    private readonly sample $sample;

    /** @var \stdClass[] Records of the responses by ID. */
    public readonly array $responses;

    /** @var bool Whether the survey stores names. */
    public readonly bool $isnamed;

    /** @var int Smallest group to show. */
    public readonly int $limit;

    /**
     * Constructor.
     *
     * @param survey $survey The survey.
     * @param filter $filter Which responses to use. Surveys without names need all of them, because the rows can be divided in
     *     any way.
     */
    public function __construct(
        /** @var survey The survey. */
        private readonly survey $survey,
        filter $filter,
    ) {
        $this->isnamed = $survey->anonymity() === anonymity::IDENTIFIED;
        $this->sample = new sample($survey, $filter, true);
        $this->limit = $this->sample->limit;
        $users = $this->isnamed ? (new people($survey))->visible_users() : null;
        $this->responses = $users === null ? $this->sample->responses : array_filter(
            $this->sample->responses,
            static fn(\stdClass $response): bool => isset($users[(int) $response->userid])
        );
    }

    /**
     * Whether there are enough responses for an export.
     *
     * @return bool
     */
    public function is_ready(): bool {
        return $this->sample->is_large_enough() && count($this->responses) >= $this->limit;
    }

    /**
     * Whether nobody or enough people have answered something.
     *
     * @param array $answers Responses as keys.
     * @return bool
     */
    public function are_enough(array $answers): bool {
        $own = count(array_intersect_key($answers, $this->responses));
        return $this->sample->is_visible($answers) && ($own === 0 || $own >= $this->limit);
    }

    /**
     * Columns about the respondents.
     *
     * @return column[]
     */
    public function columns(): array {
        return [...($this->isnamed ? $this->personal() : []), $this->quality()];
    }

    /**
     * Name and what else the current user may know, groups, times and version.
     *
     * @return column[]
     */
    private function personal(): array {
        global $DB;
        $fields = fields::for_identity($this->survey->context)->with_name();
        $sql = $fields->get_sql('u', true);
        $users = $DB->get_records_sql(
            "SELECT u.id $sql->selects
               FROM {user} u $sql->joins
              WHERE u.deleted = 0 AND u.id IN (
                    SELECT r.userid FROM {academicsurvey_responses} r WHERE r.academicsurveyid = :surveyid
              )",
            $sql->params + ['surveyid' => $this->survey->id()]
        );
        $seesall = has_capability('moodle/site:viewfullnames', $this->survey->context);
        $names = array_map(static fn(\stdClass $user): string => fullname($user, $seesall), $users);
        $columns = [new column('NAME', get_string('fullname'), $this->by_user($names))];
        foreach ($fields->get_required_fields([fields::PURPOSE_IDENTITY]) as $field) {
            $values = $this->by_user(array_map(static fn(\stdClass $user): string => (string) $user->$field, $users));
            $name = \core_text::strtoupper(str_replace('profile_field_', '', $field));
            $columns[] = new column($name, fields::get_display_name($field), $values);
        }
        $people = new people($this->survey);
        $groups = $people->names(people::GROUP);
        if ($groups) {
            $values = array_map(
                static fn(array $ids): string => implode('; ', array_intersect_key($groups, array_flip($ids))),
                $people->members(people::GROUP, array_keys($groups))
            );
            $columns[] = new column('GROUPS', get_string('groups'), $this->by_user($values));
        }
        return [...$columns, ...$this->circumstances()];
    }

    /**
     * When and how a response was given.
     *
     * @return column[]
     */
    private function circumstances(): array {
        global $DB;
        $versions = $DB->get_records_menu(
            'academicsurvey_versions',
            ['academicsurveyid' => $this->survey->id()],
            '',
            'id, version_num'
        );
        $times = $durations = $numbers = [];
        foreach ($this->responses as $id => $response) {
            // Always with a leading year, so spreadsheets of all languages read and sort it in the same way.
            $times[$id] = userdate((int) $response->timesubmitted, '%Y-%m-%d %H:%M', 99, false);
            $durations[$id] = (int) $response->duration_sec;
            $numbers[$id] = isset($versions[$response->version_id]) ? (int) $versions[$response->version_id] : null;
        }
        return [
            new column('SUBMITTED', get_string('export:submitted', 'mod_academicsurvey'), $times),
            new column('SECONDS', get_string('export:duration', 'mod_academicsurvey'), $durations),
            new column('VERSION', get_string('version'), $numbers),
        ];
    }

    /**
     * Quality flags.
     *
     * @return column
     */
    private function quality(): column {
        $names = [
            quality_checker::SPEEDER => get_string('report:speeders', 'mod_academicsurvey'),
            quality_checker::STRAIGHTLINER => get_string('report:straightliners', 'mod_academicsurvey'),
        ];
        $labels = [quality_checker::NONE => get_string('export:quality_none', 'mod_academicsurvey')] + $names;
        $labels[quality_checker::SPEEDER . ',' . quality_checker::STRAIGHTLINER] = implode('; ', $names);
        $label = get_string('report:quality', 'mod_academicsurvey');
        $values = array_map(static fn(\stdClass $response): string => $response->quality_flags, $this->responses);
        if (!$this->isnamed) {
            $item = new item('QUALITY', item_kind::CHOICE, $label, options: $labels);
            $answers = array_map(static fn(string $flags): array => [$flags], $values);
            $hidden = (new rare_answers($item, $answers, $this->responses, $this->limit))->hidden;
            foreach ($values as $id => $flags) {
                $values[$id] = in_array($flags, $hidden, true) ? column::WITHHELD : $flags;
            }
        }
        return new column('QUALITY', $label, $values, $labels);
    }

    /**
     * Give every response the value of its user.
     *
     * @param array $values Values by user.
     * @return array Values by ID of the response.
     */
    private function by_user(array $values): array {
        return array_map(static fn(\stdClass $response) => $values[(int) $response->userid] ?? null, $this->responses);
    }
}
