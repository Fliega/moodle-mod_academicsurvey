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

namespace mod_academicsurvey\output;

use mod_academicsurvey\local\schema\text;
use mod_academicsurvey\local\survey;
use mod_academicsurvey\local\translations;

/**
 * Page for translating a survey: a list of languages, or the texts in one of them.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class translate_page implements \renderable, \templatable {
    /** @var int Texts that are longer get a field with several lines. */
    private const ONE_LINE = 80;

    /**
     * Constructor.
     *
     * @param survey $survey The survey.
     * @param translations $translations Its translations.
     * @param string $lang Language to edit. Empty for the list.
     * @param string[] $values What somebody has just entered, by ID of the text.
     * @param string[] $errors Mistakes in it, by ID of the text.
     */
    public function __construct(
        /** @var survey The survey. */
        private readonly survey $survey,
        /** @var translations Its translations. */
        private readonly translations $translations,
        /** @var string Language to edit. Empty for the list. */
        private readonly string $lang = '',
        /** @var string[] What somebody has just entered, by ID of the text. */
        private readonly array $values = [],
        /** @var string[] Mistakes in it, by ID of the text. */
        private readonly array $errors = [],
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        $names = translations::languages();
        $progress = $this->translations->progress();
        $total = count($this->translations->texts);
        $data = [
            'cmid' => (int) $this->survey->cm->id,
            'notexts' => !$total,
            'isdraft' => ($this->translations->version->status ?? '') === 'draft',
        ];
        if ($this->lang !== '') {
            $entries = $this->translations->read($this->lang);
            return $data + ['editor' => [
                'lang' => $this->lang,
                // Codes of Moodle such as "pt_br" are "pt-br" in HTML.
                'htmllang' => str_replace('_', '-', $this->lang),
                'langname' => $names[$this->lang],
                'sesskey' => sesskey(),
                'haserrors' => (bool) $this->errors,
                'groups' => $this->groups($entries),
            ]];
        }
        $list = [];
        foreach ($progress as $code => $done) {
            $list[] = [
                'name' => $names[$code] ?? $code,
                'url' => isset($names[$code]) ? $this->url($code) : '',
                'done' => get_string('translation:progress', 'mod_academicsurvey', ['done' => $done, 'total' => $total]),
            ];
        }
        $others = array_diff_key($names, $progress);
        return $data + ['list' => [
            'languages' => $list,
            'empty' => !$list,
            'others' => pages::options($others, ''),
            'hasothers' => (bool) $others,
        ]];
    }

    /**
     * Texts with their translations, for each question.
     *
     * @param array[] $entries Translations by ID of the text, see {@see translations::read()}.
     * @return array[]
     */
    private function groups(array $entries): array {
        $groups = [];
        foreach ($this->translations->texts as $id => $text) {
            $name = $text->question ?: $text->path;
            $groups[$name] ??= [
                'name' => $text->question ?: get_string('translation:page', 'mod_academicsurvey'),
                'locked' => in_array($text->question, $this->translations->locked, true),
                'texts' => [],
            ];
            $value = $this->values[$id] ?? $entries[$id]['text'];
            $groups[$name]['texts'][] = [
                'id' => $id,
                'source' => $text->source,
                'value' => $value,
                'old' => $entries[$id]['old'],
                'error' => $this->errors[$id] ?? '',
                'long' => self::is_long($text),
                'limit' => $text->limit,
                'locked' => $groups[$name]['locked'],
            ];
        }
        return array_values($groups);
    }

    /**
     * Whether a text needs several lines.
     *
     * @param text $text Text.
     * @return bool
     */
    private static function is_long(text $text): bool {
        return \core_text::strlen($text->source) > self::ONE_LINE || str_contains($text->source, "\n");
    }

    /**
     * Address for editing a language.
     *
     * @param string $lang Code of the language.
     * @return string
     */
    private function url(string $lang): string {
        return (new \moodle_url('/mod/academicsurvey/translate.php', ['id' => $this->survey->cm->id, 'lang' => $lang]))->out(false);
    }
}
