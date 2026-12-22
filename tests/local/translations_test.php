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

declare(strict_types=1);

namespace mod_academicsurvey\local;

use mod_academicsurvey\event\translation_updated;
use mod_academicsurvey\local\schema\definition;
use mod_academicsurvey\local\schema\text;
use mod_academicsurvey\survey_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../survey_testcase.php');

#[CoversClass(\mod_academicsurvey\local\translations::class)]
#[CoversClass(\mod_academicsurvey\local\schema\text::class)]
#[CoversClass(\mod_academicsurvey\local\schema\texts::class)]
#[CoversClass(\mod_academicsurvey\event\translation_updated::class)]
/**
 * Tests for translations.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\translations
 * @covers     \mod_academicsurvey\local\schema\text
 * @covers     \mod_academicsurvey\local\schema\texts
 * @covers     \mod_academicsurvey\event\translation_updated
 */
final class translations_test extends survey_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->install_language('de');
    }

    /**
     * IDs of the texts by path.
     *
     * @param translations $translations Translations.
     * @return string[]
     */
    private function ids(translations $translations): array {
        return array_flip(array_map(static fn(text $text): string => $text->path, $translations->texts));
    }

    /**
     * Translate some texts into German.
     *
     * @param survey $survey The survey.
     * @param string[] $texts Translations by path.
     * @return string[] Mistakes by path.
     */
    private function translate(survey $survey, array $texts): array {
        $translations = new translations($survey);
        $ids = $this->ids($translations);
        $values = [];
        foreach ($texts as $path => $text) {
            $values[$ids[$path]] = $text;
        }
        $errors = $translations->save('de', $values, (int) $this->teacher->id);
        $paths = array_map(static fn(string $id): string => $translations->texts[$id]->path, array_keys($errors));
        return array_combine($paths, $errors);
    }

    /**
     * Everything that people read can be translated, and nothing else.
     */
    public function test_texts(): void {
        $paths = array_keys($this->ids(new translations($this->create_survey())));
        $this->assertSame([
            'page.page_1.title', 'question.q_nps.label', 'question.q_nps.helpText', 'question.q_improve.label',
            'question.q_improve.options.pacing.label', 'question.q_improve.options.grading.label',
            'question.q_improve.options.other.label', 'question.q_why.label', 'question.q_content.label',
            'question.q_support.label', 'question.q_grid.label', 'question.q_grid.options.good.label',
            'question.q_grid.options.bad.label', 'question.q_grid.rows.room.label', 'question.q_grid.rows.time.label',
            'question.q_thanks.content',
        ], $paths);
        $this->assertSame([], (new translations($this->create_survey([], false)))->texts);
    }

    /**
     * People see the translations in their language. Reports stay as they are.
     */
    public function test_respondents(): void {
        $survey = $this->create_survey();
        $sink = $this->redirectEvents();
        $errors = $this->translate($survey, [
            'question.q_content.label' => ' Inhalt ', 'question.q_why.label' => 'Warum {{q_improve}}?',
        ]);
        $this->assertSame([], $errors);
        $events = array_filter($sink->get_events(), static fn(object $event): bool => $event instanceof translation_updated);
        $this->assertCount(1, $events);
        $this->assertSame('de', reset($events)->other['lang']);
        $this->assertSame(['de' => 2], (new translations($survey))->progress());

        $label = function () use ($survey): string {
            return json_encode($this->attempt($survey, 0, 'data', [[]]), JSON_UNESCAPED_UNICODE);
        };
        $this->assertStringNotContainsString('Inhalt', $label());
        force_current_language('de');
        $this->assertStringContainsString('Inhalt', $label());
        $this->assertStringContainsString('"Support"', $label());
        force_current_language('');
        $this->assertSame('Content', $this->published_questions($survey)->questions['q_content']['label']);
    }

    /**
     * If the original changes, people see the original, and the translator sees the old translation.
     */
    public function test_outdated(): void {
        $survey = $this->create_survey();
        $this->translate($survey, ['question.q_content.label' => 'Inhalt', 'question.q_support.label' => 'Hilfe']);
        $builder = new builder($survey);
        $json = str_replace('"label": "Content"', '"label": "Topics"', $builder->version()->schema_json);
        $result = $builder->save($json, $builder->load()['revision'], false, (int) $this->teacher->id);
        $this->assertSame([], $result['problems']);

        $translations = new translations($survey);
        $this->assertSame('draft', $translations->version->status);
        $id = $this->ids($translations)['question.q_content.label'];
        $this->assertSame(['text' => '', 'old' => 'Inhalt'], $translations->read('de')[$id]);
        $this->assertSame(['de' => 1], $translations->progress());
        force_current_language('de');
        $definition = definition::from_json($translations->version->schema_json);
        $localized = translations::localize($definition, (int) $translations->version->id)->questions;
        $this->assertSame(['Topics', 'Hilfe'], [$localized['q_content']['label'], $localized['q_support']['label']]);
        force_current_language('');

        // An empty field keeps the old one as a help.
        $this->translate($survey, ['question.q_content.label' => '']);
        $this->assertSame('Inhalt', (new translations($survey))->read('de')[$id]['old']);
        $this->translate($survey, ['question.q_content.label' => 'Themen']);
        $this->assertSame(['text' => 'Themen', 'old' => ''], (new translations($survey))->read('de')[$id]);
    }

    /**
     * With a mistake nothing is saved.
     */
    public function test_mistakes(): void {
        $survey = $this->create_survey();
        $errors = $this->translate($survey, [
            'question.q_content.label' => 'Inhalt',
            'question.q_support.label' => 'Hilfe für {{user.fullname}}',
            'question.q_grid.rows.room.label' => str_repeat('ä', 1001),
        ]);
        $this->assertSame(['question.q_support.label', 'question.q_grid.rows.room.label'], array_keys($errors));
        $this->assertStringContainsString('{{user.fullname}}', $errors['question.q_support.label']);
        $this->assertStringContainsString('1000', $errors['question.q_grid.rows.room.label']);
        $this->assertSame([], (new translations($survey))->progress());
        $this->expectException(\invalid_parameter_exception::class);
        (new translations($survey))->save('xx', [], (int) $this->teacher->id);
    }

    /**
     * A language without translations disappears.
     */
    public function test_remove(): void {
        global $DB;
        $survey = $this->create_survey();
        $this->translate($survey, ['question.q_content.label' => '']);
        $this->translate($survey, ['question.q_content.label' => 'Inhalt']);
        $this->assertSame(1, $DB->count_records('academicsurvey_translations'));
        $this->translate($survey, ['question.q_content.label' => '']);
        $this->assertSame(0, $DB->count_records('academicsurvey_translations'));
    }

    /**
     * Texts of a locked template stay as they are.
     */
    public function test_locked(): void {
        $template = $this->create_template(['is_locked' => 1]);
        $survey = $this->create_survey([], false);
        template_bank::apply($template, $survey, (int) $this->teacher->id);
        $this->translate($survey, ['question.q_content.label' => 'Inhalt', 'page.page_1.title' => 'Rückmeldung']);
        $this->assertSame(['de' => 1], (new translations($survey))->progress());
    }
}
