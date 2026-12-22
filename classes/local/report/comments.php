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

use mod_academicsurvey\event\comment_tagged;
use mod_academicsurvey\local\logic\text_format;
use mod_academicsurvey\local\respondent;
use mod_academicsurvey\local\survey;
use mod_academicsurvey\local\uploads;

/**
 * Reads and tags single texts and files.
 *
 * The IDs in the database follow the order in which people have submitted, and the answers of one person are next to each other.
 * So the page gets a reference instead, and the order of the references says nothing.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class comments {
    /** File area of the addresses for downloads. The files are stored elsewhere, see {@see uploads}. */
    public const AREA = 'comment';

    /** Texts on a page. */
    public const PER_PAGE = 25;

    /** Most tags of a text. */
    public const MAX_TAGS = 20;

    /** @var int Texts that are loaded at a time. */
    private const CHUNK = 500;

    /** Longest tag in characters. */
    public const MAX_TAG_LENGTH = 50;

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
     * A page of texts.
     *
     * @param string $itemid Item with texts or files.
     * @param filter $filter Which responses to use.
     * @param string $tag Only texts with this tag, empty for all.
     * @param int $page Page, from 0.
     * @return array
     */
    public function get(string $itemid, filter $filter, string $tag = '', int $page = 0): array {
        global $DB;
        $item = $this->item($itemid);
        $rows = $this->rows($item, $filter);
        $result = ['limit' => small_groups::limit($this->survey), 'pages' => 0, 'count' => 0, 'tags' => [], 'comments' => []];
        if ($rows === null) {
            return ['status' => 'few'] + $result;
        }
        $counts = array_count_values(array_merge(...array_values(array_map(self::tags(...), $rows))));
        ksort($counts, SORT_NATURAL | SORT_FLAG_CASE);
        arsort($counts);
        $found = $tag === ''
            ? $rows
            : array_filter($rows, static fn(\stdClass $row): bool => in_array($tag, self::tags($row), true));
        $shown = array_slice($found, max(0, $page) * self::PER_PAGE, self::PER_PAGE, true);
        $texts = $DB->get_records_list('academicsurvey_ans_items', 'id', array_column($shown, 'id'), '', 'id, text_val');
        $comments = [];
        foreach ($shown as $reference => $row) {
            $text = (string) $texts[$row->id]->text_val;
            $isfile = $item->kind === item_kind::FILES;
            $comments[] = [
                'reference' => (string) $reference,
                'text' => $isfile ? explode('/', $text, 2)[1] : $text,
                'url' => $isfile ? $this->url($item, (string) $reference, $text) : '',
                'tags' => self::tags($row),
            ];
        }
        return [
            'status' => $rows ? 'ready' : 'empty',
            'pages' => (int) ceil(count($found) / self::PER_PAGE),
            'count' => count($found),
            'tags' => array_map(
                static fn($name, int $count): array => ['name' => (string) $name, 'count' => $count],
                array_keys($counts),
                $counts
            ),
            'comments' => $comments,
        ] + $result;
    }

    /**
     * All texts of an item, in the same order as on the pages.
     *
     * @param string $itemid Item with texts or files.
     * @param filter $filter Which responses to use.
     * @return array[]|null Each with text and tags. Null if they are of too few people.
     */
    public function all(string $itemid, filter $filter): ?array {
        global $DB;
        $item = $this->item($itemid);
        $rows = $this->rows($item, $filter);
        if ($rows === null) {
            return null;
        }
        $comments = [];
        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            $texts = $DB->get_records_list('academicsurvey_ans_items', 'id', array_column($chunk, 'id'), '', 'id, text_val');
            foreach ($chunk as $row) {
                $text = (string) $texts[$row->id]->text_val;
                $comments[] = [
                    'text' => $item->kind === item_kind::FILES ? explode('/', $text, 2)[1] : $text,
                    'tags' => self::tags($row),
                ];
            }
        }
        return $comments;
    }

    /**
     * Replace the tags of a text.
     *
     * @param string $itemid Item with texts or files.
     * @param string $reference The text.
     * @param string[] $tags Tags.
     * @return string[] Tags as they are stored.
     */
    public function tag(string $itemid, string $reference, array $tags): array {
        global $DB;
        $row = $this->find($this->item($itemid), $reference);
        $clean = [];
        foreach ($tags as $tag) {
            $tag = \core_text::substr(text_format::line($tag) ?? '', 0, self::MAX_TAG_LENGTH);
            if ($tag !== '') {
                $clean[\core_text::strtolower($tag)] ??= $tag;
            }
        }
        $clean = array_slice(array_values($clean), 0, self::MAX_TAGS);
        $json = $clean ? json_encode($clean, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null;
        $DB->set_field('academicsurvey_ans_items', 'tags_json', $json, ['id' => $row->id]);
        comment_tagged::create_for($this->survey, $itemid)->trigger();
        return $clean;
    }

    /**
     * Find a file.
     *
     * @param string $itemid Item with files.
     * @param string $reference The file.
     * @return \stored_file|null Null if it does not exist.
     */
    public function file(string $itemid, string $reference): ?\stored_file {
        global $DB;
        $item = $this->item($itemid);
        if ($item->kind !== item_kind::FILES) {
            return null;
        }
        $row = $DB->get_record('academicsurvey_ans_items', ['id' => $this->find($item, $reference)->id], '*', MUST_EXIST);
        [$token, $name] = explode('/', $row->text_val, 2);
        $file = get_file_storage()->get_file(
            $this->survey->context->id,
            'mod_academicsurvey',
            uploads::STORED,
            $row->response_id,
            "/$token/",
            $name
        );
        return $file ?: null;
    }

    /**
     * Find an item whose answers can be read one by one.
     *
     * @param string $id ID of the item.
     * @return item
     * @throws \invalid_parameter_exception If it has none.
     */
    private function item(string $id): item {
        $item = (new catalog($this->survey))->item($id);
        if (!$item->kind->can_read()) {
            throw new \invalid_parameter_exception('There are no texts for this.');
        }
        return $item;
    }

    /**
     * Rows of an item, without their texts.
     *
     * @param item $item The item.
     * @param filter $filter Which responses to use.
     * @return \stdClass[]|null By reference, in the order of the references. Null if they are of too few people.
     */
    private function rows(item $item, filter $filter): ?array {
        global $DB;
        $sample = new sample($this->survey, $filter);
        $select = 'academicsurveyid = :surveyid AND question_key = :question AND text_val IS NOT NULL';
        $params = ['surveyid' => $this->survey->id(), 'question' => $item->question];
        if ($item->part !== '') {
            $select .= ' AND option_key = :part';
            $params['part'] = $item->part;
        }
        $rows = $DB->get_records_select('academicsurvey_ans_items', $select, $params, '', 'id, response_id, tags_json');
        if (!$sample->is_large_enough() || !$sample->is_visible(array_column($rows, 'id', 'response_id'))) {
            return null;
        }
        $found = [];
        foreach ($rows as $row) {
            if (isset($sample->responses[$row->response_id])) {
                $found[respondent::reference((int) $row->id)] = $row;
            }
        }
        ksort($found, SORT_STRING);
        return $found;
    }

    /**
     * Find a row that the page has shown.
     *
     * @param item $item The item.
     * @param string $reference Reference.
     * @return \stdClass
     * @throws \moodle_exception If it does not exist any more, or cannot be shown.
     */
    private function find(item $item, string $reference): \stdClass {
        return $this->rows($item, new filter())[$reference]
            ?? throw new \moodle_exception('error:nocomment', 'mod_academicsurvey');
    }

    /**
     * Address of a file.
     *
     * @param item $item The item.
     * @param string $reference Reference.
     * @param string $entry The answer, see {@see uploads}.
     * @return string
     */
    private function url(item $item, string $reference, string $entry): string {
        return \moodle_url::make_pluginfile_url(
            $this->survey->context->id,
            'mod_academicsurvey',
            self::AREA,
            0,
            "/{$item->id()}/$reference/",
            explode('/', $entry, 2)[1],
            true
        )->out(false);
    }

    /**
     * Tags of a row.
     *
     * @param \stdClass $row Row.
     * @return string[]
     */
    private static function tags(\stdClass $row): array {
        return $row->tags_json === null ? [] : json_decode($row->tags_json, true, 512, JSON_THROW_ON_ERROR);
    }
}
