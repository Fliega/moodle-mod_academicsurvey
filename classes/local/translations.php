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

use mod_academicsurvey\event\translation_updated;
use mod_academicsurvey\local\logic\piping;
use mod_academicsurvey\local\schema\definition;
use mod_academicsurvey\local\schema\text;
use mod_academicsurvey\local\schema\texts;

/**
 * Texts of a survey in other languages.
 *
 * Each translation remembers the text it was made for. If the author changes that text, respondents see the new original until
 * somebody translates it again, so nobody answers a question that is no longer asked.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class translations {
    /** @var string Table. */
    private const TABLE = 'academicsurvey_translations';

    /** @var \stdClass|null The version to translate: the draft, otherwise the published one. */
    public readonly ?\stdClass $version;

    /** @var text[] Texts of the version by ID. */
    public readonly array $texts;

    /** @var string[] Keys of questions whose translations belong to a locked template. */
    public readonly array $locked;

    /**
     * Constructor.
     *
     * @param survey $survey The survey.
     */
    public function __construct(
        /** @var survey The survey. */
        private readonly survey $survey,
    ) {
        $this->version = (new builder($survey))->version();
        $texts = [];
        foreach ($this->version ? texts::all(definition::from_json($this->version->schema_json)) : [] as $text) {
            $texts[$text->id()] = $text;
        }
        $this->texts = $texts;
        $this->locked = template_bank::lock($survey->record->template_uuid)->keys();
    }

    /**
     * Languages with translations, and how many texts they have.
     *
     * @return int[] By code.
     */
    public function progress(): array {
        $progress = [];
        foreach ($this->version ? self::of_version((int) $this->version->id) : [] as $lang => $entries) {
            $translated = array_filter($this->texts, static fn(text $text): bool => self::find($entries, $text) !== null);
            $progress[$lang] = count($translated);
        }
        return $progress;
    }

    /**
     * What is known about the texts in a language.
     *
     * @param string $lang Code of the language.
     * @return array[] By ID of the text: the translation as "text", and as "old" one for an earlier original.
     */
    public function read(string $lang): array {
        $entries = $this->version ? self::of_version((int) $this->version->id)[$lang] ?? [] : [];
        return array_map(static function (text $text) use ($entries): array {
            $current = self::find($entries, $text);
            return ['text' => $current ?? '', 'old' => $current === null ? $entries[$text->path]['text'] ?? '' : ''];
        }, $this->texts);
    }

    /**
     * Save the translations of a language, unless there are mistakes.
     *
     * @param string $lang Code of the language.
     * @param string[] $values Translations by ID of the text. Empty ones are removed, missing ones stay.
     * @param int $userid Who does it.
     * @return string[] Mistakes by ID of the text.
     */
    public function save(string $lang, array $values, int $userid): array {
        if (!$this->version || !isset(self::languages()[$lang])) {
            throw new \invalid_parameter_exception('The survey cannot be translated into this language.');
        }
        $entries = self::of_version((int) $this->version->id)[$lang] ?? [];
        $result = [];
        $errors = [];
        foreach ($this->texts as $id => $text) {
            $known = $entries[$text->path] ?? null;
            $value = trim(str_replace("\r\n", "\n", $values[$id] ?? ''));
            if (isset($values[$id]) && !in_array($text->question, $this->locked, true)) {
                $errors[$id] = self::mistake($text, $value);
                // An outdated translation stays as a help until there is a new one.
                $isoutdated = $known && $known['source'] !== $text->source;
                $known = $value === '' ? ($isoutdated ? $known : null) : ['source' => $text->source, 'text' => $value];
            }
            if ($known) {
                $result[$text->path] = $known;
            }
        }
        $errors = array_filter($errors);
        if (!$errors) {
            $this->store($lang, $result, $userid);
        }
        return $errors;
    }

    /**
     * Languages of the site.
     *
     * @return string[] Names by code.
     */
    public static function languages(): array {
        return get_string_manager()->get_list_of_translations();
    }

    /**
     * Put the texts into the language of the current user, as far as they are translated.
     *
     * @param definition $definition Questions.
     * @param int $versionid Version with the translations.
     * @return definition
     */
    public static function localize(definition $definition, int $versionid): definition {
        $lang = current_language();
        $all = self::of_version($versionid);
        $entries = [];
        // A language such as "de_kids" only has what differs from "de".
        foreach (array_unique([...get_string_manager()->get_language_dependencies($lang), $lang]) as $code) {
            foreach ($all[$code] ?? [] as $path => $entry) {
                $entries[$path][$entry['source']] = $entry['text'];
            }
        }
        if (!$entries) {
            return $definition;
        }
        return texts::replace(
            $definition,
            static fn(text $text): string => $entries[$text->path][$text->source] ?? $text->source
        );
    }

    /**
     * Translations of a version.
     *
     * @param int $versionid ID of the version.
     * @return array[][] By code of the language and path of the text: the original as "source", and the "text".
     */
    public static function of_version(int $versionid): array {
        global $DB;
        $records = $DB->get_records_menu(self::TABLE, ['version_id' => $versionid], 'lang', 'lang, translations_json');
        return array_map(static fn(string $json): array => json_decode($json, true, 8, JSON_THROW_ON_ERROR), $records);
    }

    /**
     * Give a version other translations.
     *
     * @param int $versionid ID of the version.
     * @param array[][] $all Translations, see {@see self::of_version()}.
     */
    public static function replace(int $versionid, array $all): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['version_id' => $versionid]);
        $now = \core\di::get(\core\clock::class)->time();
        foreach ($all as $lang => $entries) {
            $DB->insert_record(self::TABLE, [
                'version_id' => $versionid,
                'lang' => $lang,
                'translations_json' => self::encode($entries),
                'timemodified' => $now,
            ]);
        }
    }

    /**
     * Write translations as JSON.
     *
     * @param array $values Translations.
     * @return string
     */
    public static function encode(array $values): string {
        return json_encode((object) $values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Find the translation of a text, if it was made for this text.
     *
     * @param array[] $entries Translations by path.
     * @param text $text Text.
     * @return string|null
     */
    private static function find(array $entries, text $text): ?string {
        $entry = $entries[$text->path] ?? null;
        return $entry && $entry['source'] === $text->source ? $entry['text'] : null;
    }

    /**
     * Explain what is wrong with a translation. Its placeholders have to be those of the original, because that one was checked
     * against the order of the questions and the privacy mode.
     *
     * @param text $text Original.
     * @param string $value Translation.
     * @return string Empty if it is fine.
     */
    private static function mistake(text $text, string $value): string {
        if (\core_text::strlen($value) > $text->limit) {
            return get_string('translation:toolong', 'mod_academicsurvey', $text->limit);
        }
        $unknown = array_diff(piping::names($value), piping::names($text->source));
        $names = implode(', ', array_map(static fn(string $name): string => '{{' . $name . '}}', $unknown));
        return $unknown ? get_string('translation:placeholder', 'mod_academicsurvey', $names) : '';
    }

    /**
     * Write the translations of a language.
     *
     * @param string $lang Code of the language.
     * @param array[] $entries Translations by path. The language is removed if there are none.
     * @param int $userid Who does it.
     */
    private function store(string $lang, array $entries, int $userid): void {
        global $DB;
        $key = ['version_id' => $this->version->id, 'lang' => $lang];
        $id = (int) $DB->get_field(self::TABLE, 'id', $key);
        if (!$id && !$entries) {
            return;
        }
        $record = [
            'translations_json' => self::encode($entries),
            'timemodified' => \core\di::get(\core\clock::class)->time(),
        ];
        if (!$entries) {
            $DB->delete_records(self::TABLE, ['id' => $id]);
        } else if ($id) {
            $DB->update_record(self::TABLE, ['id' => $id] + $record);
        } else {
            $id = (int) $DB->insert_record(self::TABLE, $key + $record);
        }
        translation_updated::create([
            'context' => $this->survey->context,
            'objectid' => $id,
            'userid' => $userid,
            'other' => ['lang' => $lang],
        ])->trigger();
    }
}
