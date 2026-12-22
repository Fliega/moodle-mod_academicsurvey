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

namespace mod_academicsurvey\local\report;

use mod_academicsurvey\local\anonymity;
use mod_academicsurvey\local\quality_checker;
use mod_academicsurvey\local\survey;

/**
 * Results of all questions.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class overview {
    /**
     * Constructor.
     *
     * @param survey $survey The survey.
     */
    public function __construct(
        /** @var survey The survey. */
        private readonly survey $survey,
    ) {
    }

    /**
     * Results as the page needs them.
     *
     * @param filter $filter Which responses to use.
     * @return array
     */
    public function get(filter $filter): array {
        $sample = new sample($this->survey, $filter);
        $status = match (true) {
            $sample->total() === 0 => 'empty',
            $sample->is_large_enough() => 'ready',
            default => 'few',
        };
        $isready = $status === 'ready';
        return [
            'status' => $status,
            'limit' => $sample->limit,
            'named' => $this->survey->anonymity() === anonymity::IDENTIFIED,
            'total' => $sample->total(),
            'turnout' => $this->turnout(),
            'responses' => $isready ? count($sample->responses) : null,
            'duration' => $isready ? $this->duration($sample) : null,
            'flags' => $isready ? self::flags($sample) : null,
            'questions' => $this->questions($sample, $isready),
            'menus' => $this->menus($sample),
        ];
    }

    /**
     * Results of the questions.
     *
     * @param sample $sample Responses.
     * @param bool $isready Whether results can be shown at all.
     * @return array[]
     */
    private function questions(sample $sample, bool $isready): array {
        $catalog = new catalog($this->survey);
        $answers = new answers($this->survey);
        $result = [];
        foreach ($catalog->by_question() as $key => $items) {
            $result[] = $catalog->describe((string) $key) + ['items' => array_map(
                static fn(item $item): array => [
                    'id' => $item->id(),
                    'label' => $item->label,
                    'kind' => $item->kind->value,
                    'scope' => $item->scope,
                    'exclusive' => $item->exclusive,
                ] + ($isready ? self::result($item, $answers->of($item), $sample) : []),
                $items
            )];
        }
        return $result;
    }

    /**
     * Result of an item, if enough people have answered it.
     *
     * @param item $item The item.
     * @param array[] $answers Values by ID of the response.
     * @param sample $sample Responses.
     * @return array
     */
    private static function result(item $item, array $answers, sample $sample): array {
        if (!$sample->is_visible($answers)) {
            return ['hidden' => true];
        }
        $answers = array_intersect_key($answers, $sample->responses);
        return ['hidden' => false, 'answered' => count($answers)] + ($answers ? summary::of($item, $answers) : []);
    }

    /**
     * How many people could answer, and how many of them did. People who can see reports do not count, because teachers can
     * answer too, but nobody expects it.
     *
     * @return int[]
     */
    private function turnout(): array {
        global $DB;
        [$cananswer, $params] = get_enrolled_sql($this->survey->context, 'mod/academicsurvey:submit', 0, true);
        [$canread, $more] = get_enrolled_sql($this->survey->context, 'mod/academicsurvey:viewreports');
        $params += $more;
        $from = "FROM {user} u WHERE u.id IN ($cananswer) AND u.id NOT IN ($canread)";
        $answered = "$from AND EXISTS (
            SELECT 1 FROM {academicsurvey_participants} p WHERE p.userid = u.id AND p.academicsurveyid = :surveyid
        )";
        return [
            'invited' => $DB->count_records_sql("SELECT COUNT(u.id) $from", $params),
            'answered' => $DB->count_records_sql("SELECT COUNT(u.id) $answered", $params + ['surveyid' => $this->survey->id()]),
        ];
    }

    /**
     * Median of the seconds it took to answer.
     *
     * @param sample $sample Responses.
     * @return float|null Null in anonymous surveys, which do not store it.
     */
    private function duration(sample $sample): ?float {
        $isstored = $this->survey->anonymity() !== anonymity::STRICT;
        return $isstored ? summary::median(array_map('floatval', array_column($sample->responses, 'duration_sec'))) : null;
    }

    /**
     * Number of responses with each quality flag.
     *
     * @param sample $sample Responses.
     * @return int[] By flag.
     */
    private static function flags(sample $sample): array {
        $counts = [quality_checker::SPEEDER => 0, quality_checker::STRAIGHTLINER => 0];
        foreach ($sample->responses as $response) {
            foreach (array_keys($counts) as $flag) {
                $counts[$flag] += (int) in_array($flag, explode(',', $response->quality_flags), true);
            }
        }
        return $counts;
    }

    /**
     * What people can choose as a filter.
     *
     * @param sample $sample Responses.
     * @return array
     */
    private function menus(sample $sample): array {
        $people = new people($this->survey);
        $menu = static fn(array $names): array => array_map(
            static fn($id, string $name): array => ['id' => (string) $id, 'name' => $name],
            array_keys($names),
            $names
        );
        $date = static fn(int $day): string => userdate($day, get_string('strftimedatefullshort', 'langconfig'), 'UTC');
        return [
            'groups' => $menu($people->names(people::GROUP)),
            'cohorts' => $menu($people->names(people::COHORT)),
            'periods' => array_map(static fn(array $period): array => [
                'from' => $period[0],
                'until' => $period[1],
                'name' => $period[0] === $period[1] ? $date($period[0]) : $date($period[0]) . ' – ' . $date($period[1]),
            ], $sample->periods()),
        ];
    }
}
