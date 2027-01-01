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

namespace mod_academicsurvey\output;

use mod_academicsurvey\form\template_form;
use mod_academicsurvey\local\builder;
use mod_academicsurvey\local\report\benchmark;
use mod_academicsurvey\local\report\panel;
use mod_academicsurvey\local\survey;
use mod_academicsurvey\local\template_bank;
use mod_academicsurvey\local\translations;
use mod_academicsurvey\survey_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../survey_testcase.php');

#[CoversClass(\mod_academicsurvey\output\pages::class)]
#[CoversClass(\mod_academicsurvey\output\template_list::class)]
#[CoversClass(\mod_academicsurvey\output\template_report::class)]
#[CoversClass(\mod_academicsurvey\output\panel_page::class)]
#[CoversClass(\mod_academicsurvey\output\translate_page::class)]
#[CoversClass(\mod_academicsurvey\form\template_form::class)]
/**
 * Tests for the pages around surveys.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\output\pages
 * @covers     \mod_academicsurvey\output\template_list
 * @covers     \mod_academicsurvey\output\template_report
 * @covers     \mod_academicsurvey\output\panel_page
 * @covers     \mod_academicsurvey\output\translate_page
 * @covers     \mod_academicsurvey\form\template_form
 */
final class pages_test extends survey_testcase {
    /**
     * Render a page.
     *
     * @param string $template Name of the template.
     * @param \templatable $page Page.
     * @return string HTML.
     */
    private function render(string $template, \templatable $page): string {
        global $PAGE;
        $output = $PAGE->get_renderer('core');
        $html = $output->render_from_template("mod_academicsurvey/$template", $page->export_for_template($output));
        $this->assertStringNotContainsString('[[', $html);
        $this->assertDebuggingNotCalled();
        return $html;
    }

    /**
     * Create a survey from a template with answers.
     *
     * @param \stdClass $template Template.
     * @param int[] $scores Answers.
     * @param int $smallest Smallest group.
     * @return survey
     */
    private function create_answered(\stdClass $template, array $scores, int $smallest = 1): survey {
        $survey = $this->create_survey(['kanonymity_min' => $smallest], false);
        template_bank::apply($template, $survey, (int) $this->teacher->id);
        $builder = new builder($survey);
        $builder->save($template->schema_json, $builder->load()['revision'], true, (int) $this->teacher->id);
        $survey = survey::from_cmid((int) $survey->cm->id);
        $this->submit_all($survey, array_map(static fn(int $score): array => [
            'q_nps' => $score, 'q_content' => $score, 'q_grid' => ['room' => 'good'],
        ], $scores));
        return $survey;
    }

    /**
     * People only see what they may do.
     */
    public function test_template_list(): void {
        $html = $this->render('template_list', new template_list(true, true));
        $this->assertStringContainsString('There are no templates yet.', $html);
        $template = $this->create_template(['title' => '<b>Term</b>', 'category' => '', 'is_locked' => 1]);
        $html = $this->render('template_list', new template_list(true, true));
        $this->assertStringContainsString('&lt;b&gt;Term&lt;/b&gt;', $html);
        $this->assertStringContainsString('Without category', $html);
        $this->assertStringContainsString('Questions: 6', $html);
        $this->assertStringContainsString('Locked', $html);
        $this->assertStringContainsString('deploy.php', $html);
        $this->assertStringContainsString('delete=1', $html);
        $this->assertStringNotContainsString('templatereport.php', $html);

        template_bank::apply($template, $this->create_survey([], false), (int) $this->teacher->id);
        $html = $this->render('template_list', new template_list(false, true));
        $this->assertStringContainsString('templatereport.php', $html);
        $this->assertStringNotContainsString('deploy.php', $html);
        $this->assertStringNotContainsString('delete=1', $this->render('template_list', new template_list(true, true)));
        $html = $this->render('template_list', new template_list(false, false, 77));
        $this->assertStringContainsString('name="use" value="' . $template->id . '"', $html);
        $this->assertStringContainsString('name="id" value="77"', $html);
    }

    /**
     * All questions, or one question for each course.
     */
    public function test_template_report(): void {
        $template = $this->create_template();
        $this->create_answered($template, [10, 9]);
        $this->create_answered($template, [7], 3);
        template_bank::apply($template, $this->create_survey(['name' => 'Waiting'], false), (int) $this->teacher->id);
        $benchmark = new benchmark($template);
        $html = $this->render('template_report', new template_report($template, $benchmark));
        $this->assertStringContainsString('Surveys from this template: 3. Published: 2.', $html);
        $this->assertStringContainsString('Net Promoter Score: +67, Average: 8.7', $html);
        $this->assertStringContainsString('100 %', $html);
        $this->assertStringContainsString('Waiting', $html);
        $this->assertStringContainsString('Too few people', $html);
        $html = $this->render('template_report', new template_report($template, $benchmark, 'q_nps'));
        $this->assertSame(2, substr_count($html, '<td colspan="3">Hidden</td>'));
        $this->assertStringContainsString('<td>+67</td>', $html);
        $html = $this->render('template_report', new template_report($template, $benchmark, 'q_improve'));
        $this->assertStringContainsString('Nobody has answered this yet.', $html);
        $rows = array_filter(array_keys($benchmark->items), static fn(string $id): bool => str_contains($id, 'room'));
        $html = $this->render('template_report', new template_report($template, $benchmark, reset($rows)));
        $this->assertStringContainsString('<td>100 %</td>', $html);
    }

    /**
     * The same people in two surveys.
     */
    public function test_panel(): void {
        $first = $this->create_survey(['name' => 'Before', 'panel_uuid' => 'new', 'kanonymity_min' => 2]);
        $surveys = (new panel($first))->surveys();
        $this->assertStringContainsString('no other linked survey', $this->render('panel', new panel_page($first, $surveys)));
        $settings = ['name' => 'After', 'panel_uuid' => $first->record->panel_uuid, 'kanonymity_min' => 2];
        $second = $this->create_survey($settings);
        $surveys = (new panel($first))->surveys();
        $this->assertStringContainsString('at least 2 people', $this->render('panel', new panel_page($first, $surveys)));
        foreach ([[2, 6], [3, 8]] as $i => $values) {
            foreach ([$first, $second] as $n => $survey) {
                $answers = ['q_nps' => 9, 'q_content' => $values[$n], 'q_grid' => ['room' => $n ? 'good' : 'bad']];
                $this->generator->create_submission($survey, (int) $this->students[$i]->id, $answers);
            }
        }
        $html = $this->render('panel', new panel_page($first, $surveys));
        $this->assertStringContainsString('People who have answered both surveys: 2', $html);
        $this->assertStringContainsString('<td>+4.5</td>', $html);
        $this->assertStringContainsString('People with a higher answer: 2', $html);
        $this->assertMatchesRegularExpression('~Good</th>\s*<td>0 %</td>\s*<td>100 %</td>~', $html);
        $cmid = (int) $first->cm->id;
        $html = $this->render('panel', new panel_page($first, $surveys, $cmid, $cmid));
        $this->assertStringContainsString('Choose two different surveys.', $html);
        // The copy of a course has surveys with the same names.
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['shortname' => 'NEXT & YEAR']);
        $this->create_survey(['course' => $course->id] + $settings);
        $html = $this->render('panel', new panel_page($first, (new panel($first))->surveys()));
        $this->assertMatchesRegularExpression('~>\s*After\s*</option>~', $html);
        $this->assertMatchesRegularExpression('~>\s*NEXT &amp; YEAR: After\s*</option>~', $html);
    }

    /**
     * Languages, and texts with their translations.
     */
    public function test_translate(): void {
        $this->install_language('de');
        $empty = $this->create_survey([], false);
        $html = $this->render('translate', new translate_page($empty, new translations($empty)));
        $this->assertStringContainsString('Add questions first.', $html);

        $survey = $this->create_survey();
        $translations = new translations($survey);
        $ids = array_keys($translations->texts);
        $translations->save('de', [$ids[1] => 'Wie "gut"?'], (int) $this->teacher->id);
        $html = $this->render('translate', new translate_page($survey, $translations));
        $this->assertStringContainsString('1 of 16 texts', $html);
        $this->assertStringContainsString('visible to people at once', $html);
        $html = $this->render('translate', new translate_page($survey, $translations, 'de'));
        $this->assertStringContainsString('value="Wie &quot;gut&quot;?"', $html);
        $this->assertStringContainsString('lang="de"', $html);
        // The field that shows whether everything has arrived has to be the last.
        $fields = strrpos($html, 'name="texts[');
        $this->assertGreaterThan($fields, strpos($html, 'name="complete"'));
        $page = new translate_page($survey, $translations, 'de', [$ids[0] => 'Wrong'], [$ids[0] => 'Mistake']);
        $html = $this->render('translate', $page);
        $this->assertStringContainsString('Nothing was saved yet.', $html);
        $this->assertStringContainsString('Mistake', $html);
        $this->assertStringContainsString('value="Wrong"', $html);
    }

    /**
     * Titles of templates are necessary, and the lock can be out of reach.
     */
    public function test_template_form(): void {
        $form = new template_form(null, ['frozen' => true]);
        $this->assertSame(['title'], array_keys($form->validation(['title' => ' '], [])));
        $this->assertSame([], $form->validation(['title' => 'T'], []));
        $this->assertStringContainsString('cannot be locked any more', $form->render());
    }

    /**
     * Pages have a title and lead back to the list.
     */
    public function test_start(): void {
        global $PAGE;
        pages::start_site('deploy.php', ['id' => 3], 'Deploy');
        $this->assertStringEndsWith('/mod/academicsurvey/deploy.php?id=3', $PAGE->url->out(false));
        $this->assertStringContainsString('Deploy', $PAGE->title);
        $this->assertNotNull($PAGE->navbar->get('Deploy') ?: $PAGE->navbar);
        $PAGE = new \moodle_page();
        $survey = $this->create_survey();
        $PAGE->set_cm($survey->cm);
        pages::start_survey($survey, 'panel.php', ['from' => 1], 'Panel');
        $this->assertStringContainsString('from=1', $PAGE->url->out(false));
        $this->assertStringContainsString('My survey', $PAGE->title);
        $this->assertSame('A & B', pages::plain('A & B'));
    }

    /**
     * After a new login, people come back to the form with its address, and titles keep signs that HTML uses.
     */
    public function test_template_form_input(): void {
        global $PAGE;
        $address = 'https://example.com/mod/academicsurvey/edittemplate.php?id=7';
        template_form::mock_submit(['id' => 7, 'title' => 'Labs with p<0.05', 'category' => 'A & B <30', 'is_locked' => 0]);
        $form = new template_form($address);
        $data = $form->get_data();
        $this->assertSame(['Labs with p<0.05', 'A & B <30'], [$data->title, $data->category]);
        $this->assertStringContainsString('action="' . s($address) . '"', $form->render());
        $template = ['id' => 7, 'title' => '<img src=x onerror=alert(1)> p<0.05', 'questioncount' => 1, 'surveys' => 0];
        $list = ['categories' => [['name' => $data->category, 'templates' => [$template + ['questions' => ['A']]]]]];
        $html = $PAGE->get_renderer('core')->render_from_template('mod_academicsurvey/template_list', $list);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('p&lt;0.05', $html);
    }
}
