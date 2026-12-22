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

use PHPUnit\Framework\Attributes\CoversClass;
use mod_academicsurvey\event\version_published;
use mod_academicsurvey\local\schema\problem;
use mod_academicsurvey\local\schema\template_lock;
use mod_academicsurvey\survey_testcase;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../survey_testcase.php');

#[CoversClass(builder::class)]
#[CoversClass(template_lock::class)]
/**
 * Tests for editing and publishing questions.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_academicsurvey\local\builder
 * @covers     \mod_academicsurvey\local\schema\template_lock
 */
final class builder_test extends survey_testcase {
    /**
     * Questions with one page.
     *
     * @param array ...$questions Questions.
     * @return string JSON.
     */
    private function json(array ...$questions): string {
        return json_encode(['schemaVersion' => 1, 'pages' => [['id' => 'page_1', 'questions' => $questions]]]);
    }

    /**
     * A question for a text.
     *
     * @param string $key Key.
     * @param string $label Text.
     * @return array
     */
    private function text(string $key, string $label = 'Why?'): array {
        return ['key' => $key, 'type' => 'long_text', 'label' => $label];
    }

    /**
     * Save the current state again, as somebody who has just loaded it.
     *
     * @param survey $survey The survey.
     * @param string $json Questions.
     * @param bool $publish Whether to publish.
     * @return array
     */
    private function save(survey $survey, string $json, bool $publish = false): array {
        $builder = new builder($survey);
        return $builder->save($json, $builder->load()['revision'], $publish, (int) $this->teacher->id);
    }

    /**
     * Codes of problems by path.
     *
     * @param problem[] $problems Problems.
     * @return string[]
     */
    private function codes(array $problems): array {
        return array_column($problems, 'code', 'path');
    }

    /**
     * Versions of a survey.
     *
     * @param survey $survey The survey.
     * @return string[] Status by number.
     */
    private function versions(survey $survey): array {
        global $DB;
        $conditions = ['academicsurveyid' => $survey->id()];
        return $DB->get_records_menu('academicsurvey_versions', $conditions, 'version_num', 'version_num, status');
    }

    /**
     * From an empty survey to the second version.
     */
    public function test_versions(): void {
        global $DB;
        $survey = $this->create_survey([], false);
        $data = (new builder($survey))->load();
        $this->assertSame([0, false], [$data['version'], $data['haschanges']]);
        $this->assertSame(['pages' => 'toofew'], $this->codes($data['problems']));

        // Drafts may be incomplete, but such a draft is not published.
        $result = $this->save($survey, $this->json($this->text('q_1', '')), true);
        $this->assertSame([true, false, 0], [$result['saved'], $result['published'], $result['version']]);
        $this->assertSame(['pages.0.questions.0.label' => 'blank'], $this->codes($result['problems']));
        $this->assertEquals([1 => 'draft'], $this->versions($survey));

        $sink = $this->redirectEvents();
        $first = $this->json($this->text('q_1'));
        $result = $this->save($survey, $first, true);
        $this->assertSame([true, true, 1, false], [
            $result['saved'], $result['published'], $result['version'], $result['haschanges'],
        ]);
        $id = (int) $DB->get_field('academicsurvey', 'active_version_id', ['id' => $survey->id()]);
        $events = array_values(array_filter($sink->get_events(), static fn($event): bool => $event instanceof version_published));
        $this->assertCount(1, $events);
        $this->assertSame([$id, (int) $this->teacher->id], [(int) $events[0]->objectid, (int) $events[0]->userid]);

        // Nothing has changed, so there is no new version.
        $sink->clear();
        $this->assertTrue($this->save($survey, $first, true)['published']);
        $this->assertCount(0, $sink->get_events());
        $this->assertEquals([1 => 'published'], $this->versions($survey));

        // People keep answering the first version until the second is published.
        $second = $this->json($this->text('q_1'), $this->text('q_2'));
        $this->assertTrue($this->save($survey, $second)['haschanges']);
        $this->assertEquals([1 => 'published', 2 => 'draft'], $this->versions($survey));
        $this->assertEquals($id, $DB->get_field('academicsurvey', 'active_version_id', ['id' => $survey->id()]));
        $this->assertSame(2, $this->save($survey, $second, true)['version']);
        $this->assertEquals([1 => 'archived', 2 => 'published'], $this->versions($survey));
        $this->assertSame($first, $DB->get_field('academicsurvey_versions', 'schema_json', ['id' => $id]));
        $this->assertSame($second, (new builder($survey))->load()['survey']);
    }

    /**
     * What cannot be read is not stored.
     */
    public function test_unreadable(): void {
        $survey = $this->create_survey([], false);
        foreach (['', '[]', $this->json($this->text('Q 1')), $this->json($this->text('q_1'), $this->text('q_1'))] as $json) {
            $result = $this->save($survey, $json, true);
            $this->assertSame([false, false], [$result['saved'], $result['published']], $json);
            $this->assertNotEmpty($result['problems']);
        }
        $this->assertSame([], $this->versions($survey));
    }

    /**
     * Two people cannot overwrite each other, but sending the same twice is fine.
     */
    public function test_conflict(): void {
        $survey = $this->create_survey([], false);
        $builder = new builder($survey);
        $revision = $builder->load()['revision'];
        $mine = $this->json($this->text('q_1', 'Mine'));
        $userid = (int) $this->teacher->id;
        $next = $builder->save($mine, $revision, false, $userid)['revision'];
        $this->assertNotSame($revision, $next);
        $this->assertSame($next, $builder->save($mine, $revision, false, $userid)['revision']);
        try {
            $builder->save($this->json($this->text('q_1', 'Theirs')), $revision, true, $userid);
            $this->fail('The conflict was not noticed.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:conflict', $e->errorcode);
        }
        $this->assertSame($mine, $builder->load()['survey']);
        // The lock was released.
        $this->assertTrue($builder->save($this->json($this->text('q_1')), $next, false, $userid)['saved']);
    }

    /**
     * A published key keeps its type, also after the question was removed.
     */
    public function test_type_of_published_question(): void {
        $survey = $this->create_survey([], false);
        $options = [['key' => 'a', 'label' => 'A'], ['key' => 'b', 'label' => 'B']];
        $choice = ['key' => 'q_1', 'type' => 'single_choice', 'label' => 'Which?', 'options' => $options];
        $this->assertTrue($this->save($survey, $this->json($choice), true)['published']);
        $this->assertTrue($this->save($survey, $this->json($this->text('q_2')), true)['published']);
        $used = (new builder($survey))->load()['used'];
        $this->assertSame(['type' => 'single_choice', 'parts' => ['a', 'b']], $used['q_1']);
        $result = $this->save($survey, $this->json($this->text('q_1')), true);
        $this->assertSame([true, false], [$result['saved'], $result['published']]);
        $this->assertSame(['pages.0.questions.0.key' => 'typechanged'], $this->codes($result['problems']));
        $other = ['key' => 'q_3', 'type' => 'multi_choice'] + $choice;
        $this->assertTrue($this->save($survey, $this->json($other), true)['published']);
    }

    /**
     * Questions of a locked template stay as they are, others can be added.
     */
    public function test_locked_template(): void {
        global $DB;
        $core = $this->text('core');
        $template = [
            'uuid' => \core\uuid::generate(),
            'title' => 'Evaluation',
            'schema_json' => $this->json($core),
            'owner_userid' => get_admin()->id,
            'is_locked' => 1,
            'timecreated' => 1,
            'timemodified' => 1,
        ];
        $id = $DB->insert_record('academicsurvey_templates', $template);
        $survey = $this->create_survey([], false);
        $DB->set_field('academicsurvey', 'template_uuid', $template['uuid'], ['id' => $survey->id()]);
        $survey = survey::from_cmid((int) $survey->cm->id);
        $this->assertSame(['core'], (new builder($survey))->load()['locked']);

        $hidden = json_decode($this->json($core), true);
        $hidden['pages'][0]['visibleIf'] = false;
        $cases = [
            [$this->json($this->text('own')), ['pages' => 'lockedmissing']],
            [$this->json($this->text('own'), $this->text('core', 'Other')), ['pages.0.questions.1' => 'locked']],
            [json_encode($hidden), ['pages.0.questions.0' => 'locked']],
        ];
        foreach ($cases as [$json, $expected]) {
            $result = $this->save($survey, $json, true);
            $this->assertSame([true, false], [$result['saved'], $result['published']]);
            $this->assertSame($expected, $this->codes($result['problems']));
        }
        $this->assertTrue($this->save($survey, $this->json($this->text('own'), $core), true)['published']);

        $DB->set_field('academicsurvey_templates', 'is_locked', 0, ['id' => $id]);
        $this->assertSame([], (new builder($survey))->load()['locked']);
        $this->assertTrue($this->save($survey, $this->json($this->text('own')), true)['published']);
    }
}
