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
use mod_academicsurvey\local\logic\piping;
use mod_academicsurvey\local\responses;
use mod_academicsurvey\local\schema\definition;
use mod_academicsurvey\local\schema\question_type;

/**
 * Compares the surveys that were made from a template, across courses.
 *
 * Only answers to questions that are the same as in the template count. The database adds the answers up, so many courses are no
 * problem. Each survey is a group with a smallest size of its own. Texts and files are only in the reports of the surveys.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class benchmark {
    /** @var string[] Parts of a question that make it the same question. */
    private const MEANING = ['type', 'label', 'options', 'rows', 'config'];

    /** @var \stdClass[] Surveys by ID: course, coursename, name, cmid, published, limit. */
    public readonly array $surveys;

    /** @var item[] What can be compared, by ID. */
    public readonly array $items;

    /** @var array[][] Counts by ID of the item and of the survey. */
    private readonly array $counts;

    /**
     * Constructor.
     *
     * @param \stdClass $template Record of the template.
     */
    public function __construct(\stdClass $template) {
        $definition = definition::from_json($template->schema_json);
        $this->surveys = self::load_surveys($template->uuid);
        $this->items = self::items_of($definition);
        $this->counts = $this->load_counts($template->uuid, self::load_same($template->uuid, $definition));
    }

    /**
     * Compare the surveys.
     *
     * @param item $item What to compare.
     * @return array The result of all surveys as "total", null if it is hidden. The results by ID of the survey as "surveys", with
     *     null for hidden ones and without those that have no answers. The number of surveys that do not count as "leftout".
     */
    public function compare(item $item): array {
        $counts = [];
        $leftout = 0;
        foreach ($this->counts[$item->id()] ?? [] as $surveyid => $count) {
            // The report of the survey counts all answers, so the answers that do not count here must not be a small group.
            $parts = ['in' => $count['answered'], 'out' => $count['other']];
            $isleftout = $count['other'] && !small_groups::visible($parts, $this->surveys[$surveyid]->limit)['in'];
            if ($isleftout || !$count['answered']) {
                $leftout++;
            } else {
                $counts[$surveyid] = $count;
            }
        }
        $sizes = array_map(static fn(array $count): int => $count['answered'], $counts);
        $limits = array_map(static fn(\stdClass $survey): int => $survey->limit, array_intersect_key($this->surveys, $counts));
        $visible = small_groups::visible($sizes, $limits);
        $surveys = [];
        foreach ($counts as $surveyid => $count) {
            $surveys[$surveyid] = $visible[$surveyid] ? self::result($item, [$count]) : null;
        }
        $showtotal = $counts && small_groups::is_total_visible($sizes, $limits);
        return ['total' => $showtotal ? self::result($item, $counts) : null, 'surveys' => $surveys, 'leftout' => $leftout];
    }

    /**
     * Put counts together.
     *
     * @param item $item The item.
     * @param array[] $counts Counts of surveys.
     * @return array Number of people as "answered", and "mean", "score" and "shares" in percent, each null if it does not fit.
     */
    private static function result(item $item, array $counts): array {
        $sum = static fn(string $name): float => (float) array_sum(array_column($counts, $name));
        $answered = (int) $sum('answered');
        $isnumber = $item->kind !== item_kind::CHOICE;
        $isscore = $item->kind === item_kind::SCORE;
        $shares = null;
        if (!$isnumber) {
            $shares = [];
            foreach (array_keys($item->options) as $option) {
                $chosen = array_sum(array_map(static fn(array $count): int => $count['options'][$option] ?? 0, $counts));
                $shares[$option] = 100 * $chosen / $answered;
            }
        }
        return [
            'answered' => $answered,
            'mean' => $isnumber ? $sum('sum') / $answered : null,
            'score' => $isscore ? 100 * ($sum('promoters') - $sum('detractors')) / $answered : null,
            'shares' => $shares,
        ];
    }

    /**
     * Surveys that were made from a template.
     *
     * @param string $uuid Template.
     * @return \stdClass[] By ID.
     */
    private static function load_surveys(string $uuid): array {
        global $DB;
        $sql = "SELECT s.id, s.course, s.name, s.active_version_id AS published, s.anonymity_mode, s.kanonymity_min,
                       c.fullname AS coursename, cm.id AS cmid
                  FROM {academicsurvey} s
                  JOIN {course} c ON c.id = s.course
                  JOIN {course_modules} cm ON cm.instance = s.id AND cm.course = s.course AND cm.deletioninprogress = 0
                  JOIN {modules} m ON m.id = cm.module AND m.name = 'academicsurvey'
                 WHERE s.template_uuid = ?
              ORDER BY c.fullname, s.id";
        $surveys = $DB->get_records_sql($sql, [$uuid]);
        foreach ($surveys as $survey) {
            $mode = anonymity::from($survey->anonymity_mode);
            $survey->limit = max((int) $survey->kanonymity_min, $mode->smallest_group());
        }
        return $surveys;
    }

    /**
     * What a template asks that can be compared: choices and numbers.
     *
     * @param definition $definition Questions of the template.
     * @return item[] By ID.
     */
    private static function items_of(definition $definition): array {
        $items = [];
        foreach ($definition->questions as $question) {
            $type = question_type::from($question['type']);
            $kind = match ($type) {
                question_type::SINGLE_CHOICE, question_type::MULTI_CHOICE, question_type::LIKERT_MATRIX => item_kind::CHOICE,
                question_type::NPS => item_kind::SCORE,
                question_type::SLIDER => item_kind::NUMBER,
                default => null,
            };
            $options = array_map(self::text(...), array_column($question['options'] ?? [], 'label', 'key'));
            $label = self::text($question['label']);
            if ($type === question_type::LIKERT_MATRIX) {
                foreach ($question['rows'] as $row) {
                    $text = "$label " . self::text($row['label']);
                    $item = new item($question['key'], $kind, $text, item::ROW, $row['key'], $options);
                    $items[$item->id()] = $item;
                }
            } else if ($kind) {
                $items[$question['key']] = new item($question['key'], $kind, $label, options: $options);
            }
        }
        return $items;
    }

    /**
     * Versions and their questions that are the same as in the template.
     *
     * @param string $uuid Template.
     * @param definition $template Questions of the template.
     * @return true[][] By ID of the version and key of the question.
     */
    private static function load_same(string $uuid, definition $template): array {
        global $DB;
        $meaning = static fn(array $question): string => json_encode(array_map(
            static fn(string $part): mixed => $question[$part] ?? null,
            self::MEANING
        ));
        $expected = array_map($meaning, $template->questions);
        $sql = 'SELECT v.id, v.schema_json
                  FROM {academicsurvey_versions} v
                  JOIN {academicsurvey} s ON s.id = v.academicsurveyid
                 WHERE s.template_uuid = ? AND v.status <> ?';
        $same = [];
        $versions = $DB->get_recordset_sql($sql, [$uuid, 'draft']);
        foreach ($versions as $version) {
            $found = array_map($meaning, definition::from_json($version->schema_json)->questions);
            $same[(int) $version->id] = array_fill_keys(array_keys(array_intersect_assoc($expected, $found)), true);
        }
        $versions->close();
        return $same;
    }

    /**
     * Count the answers.
     *
     * @param string $uuid Template.
     * @param true[][] $same Questions that count, see {@see self::load_same()}.
     * @return array[][] By ID of the item and of the survey.
     */
    private function load_counts(string $uuid, array $same): array {
        $sums = 'COUNT(DISTINCT a.response_id) AS people, SUM(a.numeric_val) AS total,
                 SUM(CASE WHEN a.numeric_val >= 9 THEN 1 ELSE 0 END) AS promoters,
                 SUM(CASE WHEN a.numeric_val < 7 THEN 1 ELSE 0 END) AS detractors';
        $counts = [];
        foreach ($this->load_rows($uuid, $sums) as [$id, $surveyid, $row]) {
            $counts[$id][$surveyid] ??= [
                'answered' => 0, 'other' => 0, 'sum' => 0.0, 'promoters' => 0, 'detractors' => 0, 'options' => [],
            ];
            if (!isset($same[(int) $row->version_id][$row->question_key])) {
                $counts[$id][$surveyid]['other'] += (int) $row->people;
                continue;
            }
            $counts[$id][$surveyid]['answered'] += (int) $row->people;
            $counts[$id][$surveyid]['sum'] += (float) $row->total;
            $counts[$id][$surveyid]['promoters'] += (int) $row->promoters;
            $counts[$id][$surveyid]['detractors'] += (int) $row->detractors;
        }
        foreach ($this->load_rows($uuid, 'a.option_key, COUNT(a.id) AS chosen', ', a.option_key') as [$id, $surveyid, $row]) {
            if ($row->option_key !== null && isset($same[(int) $row->version_id][$row->question_key])) {
                $counts[$id][$surveyid]['options'][$row->option_key] ??= 0;
                $counts[$id][$surveyid]['options'][$row->option_key] += (int) $row->chosen;
            }
        }
        return $counts;
    }

    /**
     * Let the database add up the answers of each version.
     *
     * @param string $uuid Template.
     * @param string $fields SQL for the sums.
     * @param string $groups SQL for more groups.
     * @return \Generator ID of the item, ID of the survey and record.
     */
    private function load_rows(string $uuid, string $fields, string $groups = ''): \Generator {
        global $DB;
        $ids = [];
        foreach ($this->items as $id => $item) {
            // Rows of a matrix are counted from 1 in the order of the question. All others have the number 0.
            $ids[$item->question][$item->scope === item::ROW ? count($ids[$item->question] ?? []) + 1 : 0] = $id;
        }
        if (!$ids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($ids), SQL_PARAMS_NAMED);
        $sql = "SELECT MIN(a.id) AS id, a.academicsurveyid, r.version_id, a.question_key, a.row_index, $fields
                  FROM {academicsurvey_ans_items} a
                  JOIN {academicsurvey_responses} r ON r.id = a.response_id
                 WHERE a.template_uuid = :uuid AND r.status = :status AND a.question_key $insql
              GROUP BY a.academicsurveyid, r.version_id, a.question_key, a.row_index$groups";
        $rows = $DB->get_recordset_sql($sql, $params + ['uuid' => $uuid, 'status' => responses::COMPLETED]);
        foreach ($rows as $row) {
            $id = $ids[$row->question_key][(int) $row->row_index] ?? null;
            if ($id !== null && isset($this->surveys[(int) $row->academicsurveyid])) {
                yield [$id, (int) $row->academicsurveyid, $row];
            }
        }
        $rows->close();
    }

    /**
     * Show the names of placeholders, because they are different in every course.
     *
     * @param string $text Text.
     * @return string
     */
    private static function text(string $text): string {
        return piping::fill($text, static fn(string $name): string => "[$name]");
    }
}
