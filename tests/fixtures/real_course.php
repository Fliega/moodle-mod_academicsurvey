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

/**
 * Fills a new course with learners, surveys and answers, for the real test in docs/TEST_PLAN.md.
 *
 * Only for test sites: it runs with developer debugging alone. Example:
 * php mod/academicsurvey/tests/fixtures/real_course.php --learners=300 --password=...
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');

use mod_academicsurvey\local\answer_input;
use mod_academicsurvey\local\attempt;
use mod_academicsurvey\local\images;
use mod_academicsurvey\local\schema\definition;
use mod_academicsurvey\local\survey;
use mod_academicsurvey\local\uploads;

[$options] = cli_get_params(['learners' => 100, 'password' => '', 'help' => false], ['h' => 'help']);
if ($options['help']) {
    cli_writeln('Options: --learners=N (default 100), --password=TEXT for all new accounts (default: random).');
    exit(0);
}
if (!$CFG->debugdeveloper) {
    cli_error('This script creates accounts and works only on a site with developer debugging.');
}

$count = max(12, min(2000, (int) $options['learners']));
$password = $options['password'] !== '' ? $options['password'] : generate_password(20);
$start = microtime(true);
\core\session\manager::set_user(get_admin());
$generator = new testing_data_generator();
$surveys = $generator->get_plugin_generator('mod_academicsurvey');

$run = 1;
while ($DB->record_exists('course', ['shortname' => "SURV{$run}"])) {
    $run++;
}
$course = $generator->create_course([
    'shortname' => "SURV{$run}",
    'fullname' => 'Research methods A & B',
    'numsections' => 1,
    'enablecompletion' => 1,
]);
$groups = [];
for ($i = 1; $i <= 6; $i++) {
    $groups[$i] = $generator->create_group(['courseid' => $course->id, 'name' => "Seminar {$i}"])->id;
}
$small = $generator->create_group(['courseid' => $course->id, 'name' => 'Two people'])->id;

$create = function (
    string $name,
    string $first,
    string $last,
    string $role,
    array $groupids
) use (
    $generator,
    $course,
    $password,
    $run
): \stdClass {
    $user = $generator->create_user([
        'username' => "surv{$run}{$name}",
        'firstname' => $first,
        'lastname' => $last,
        'email' => "surv{$run}{$name}@example.com",
        'password' => $password,
    ]);
    $generator->enrol_user($user->id, $course->id, $role);
    foreach ($groupids as $groupid) {
        $generator->create_group_member(['groupid' => $groupid, 'userid' => $user->id]);
    }
    return $user;
};
$create('teacher', 'Tara', 'Teacher', 'editingteacher', []);
$create('tutor', 'Tom', 'Tutor', 'teacher', [$groups[1]]);
$create('nogroup', 'Nora', 'Tutor', 'teacher', []);
$learners = [];
for ($i = 1; $i <= $count; $i++) {
    $last = $i % 50 ? sprintf('Learner %03d', $i) : "O'Neil & Sons";
    $ids = [$groups[($i - 1) % 6 + 1], ...($i <= 2 ? [$small] : [])];
    $learners[$i] = $create((string) $i, "Pia{$i}", $last, 'student', $ids);
}

$list = static fn(array $labels): array => array_map(
    static fn(string $key, string $label, int $code): array => ['key' => $key, 'label' => $label, 'code' => $code],
    array_keys($labels),
    $labels,
    range(1, count($labels))
);
$other = ['key' => 'other', 'label' => 'Other', 'hasTextInput' => true];
$agree = [
    'no' => 'Disagree',
    'rather_no' => 'Rather disagree',
    'neither' => 'Neither',
    'rather_yes' => 'Rather agree',
    'yes' => 'Agree',
];
$isunhappy = ['<=' => [['var' => 'q_nps'], 6]];
$questions = [
    [
        'id' => 'page_1',
        'title' => 'Your course',
        'questions' => [
            [
                'key' => 'q_info',
                'type' => 'section_info',
                'label' => 'Welcome',
                'content' => '<p>Is <b>p&lt;0.05</b> clear? A &amp; B</p>',
            ],
            ['key' => 'q_nps', 'type' => 'nps', 'label' => 'Would you recommend {{course.fullname}}?', 'required' => true],
            [
                'key' => 'q_why',
                'type' => 'long_text',
                'label' => 'You chose {{q_nps}}. Why?',
                'logic' => ['visibleIf' => $isunhappy],
            ],
            [
                'key' => 'q_form',
                'type' => 'single_choice',
                'label' => 'Which form helps you most?',
                'required' => true,
                'options' => [...$list(['lecture' => 'Lecture', 'seminar' => 'Seminar, n<30', 'online' => 'Online']), $other],
            ],
            [
                'key' => 'q_media',
                'type' => 'multi_choice',
                'label' => 'What do you use? (two at most)',
                'randomizeOptions' => true,
                'anchorLastOptions' => ['other'],
                'validation' => ['maxSelected' => 2],
                'options' => [...$list(['slides' => 'Slides', 'book' => 'Book A & B', 'videos' => 'Videos']), $other],
            ],
        ],
    ],
    [
        'id' => 'page_2',
        'title' => 'Your week',
        'questions' => [
            [
                'key' => 'q_rank',
                'type' => 'ranked_choice',
                'label' => 'What matters most?',
                'options' => $list(['labs' => 'Labs', 'talks' => 'Talks', 'books' => 'Books']),
            ],
            [
                'key' => 'q_agree',
                'type' => 'likert_matrix',
                'label' => 'How far do you agree?',
                'rows' => [
                    ['key' => 'pace', 'label' => 'The pace is right'],
                    ['key' => 'goals', 'label' => 'The goals are clear'],
                    ['key' => 'help', 'label' => 'I get help when I ask'],
                ],
                'options' => $list($agree),
            ],
            [
                'key' => 'q_when',
                'type' => 'likert_matrix',
                'label' => 'When do you learn?',
                'config' => ['multiple' => true],
                'rows' => [['key' => 'week', 'label' => 'Monday to Friday'], ['key' => 'weekend', 'label' => 'Weekend']],
                'options' => $list(['morning' => 'Morning', 'day' => 'Day', 'evening' => 'Evening']),
            ],
            [
                'key' => 'q_hours',
                'type' => 'slider',
                'label' => 'Hours in a week',
                'config' => ['min' => 0, 'max' => 20, 'step' => 0.5, 'lowLabel' => 'none', 'highLabel' => 'many'],
            ],
            [
                'key' => 'q_term',
                'type' => 'short_text',
                'label' => 'Your term',
                'validation' => ['format' => 'number', 'min' => '1', 'max' => '20'],
            ],
            ['key' => 'q_word', 'type' => 'short_text', 'label' => 'The course in one line'],
        ],
    ],
    [
        'id' => 'page_3',
        'title' => 'Details',
        'questions' => [
            [
                'key' => 'q_jobs',
                'type' => 'repeating_table',
                'label' => 'Where do you work?',
                'validation' => ['maxRows' => 3],
                'columns' => [
                    ['key' => 'place', 'label' => 'Place', 'type' => 'text', 'required' => true],
                    ['key' => 'hours', 'label' => 'Hours', 'type' => 'number'],
                    ['key' => 'since', 'label' => 'Since', 'type' => 'date'],
                    [
                        'key' => 'kind',
                        'label' => 'Kind',
                        'type' => 'choice',
                        'options' => $list(['paid' => 'Paid', 'free' => 'Unpaid']),
                    ],
                ],
            ],
            ['key' => 'q_spot', 'type' => 'hotspot', 'label' => 'Where do you look first?', 'config' => ['imageAlt' => 'A logo']],
            [
                'key' => 'q_file',
                'type' => 'file_upload',
                'label' => 'Your notes',
                'config' => ['maxFiles' => 2, 'types' => ['.txt', '.pdf']],
            ],
            ['key' => 'q_text', 'type' => 'long_text', 'label' => 'What else should we know?'],
        ],
    ],
];
$settings = ['renderMode' => 'classic', 'allowModeSwitch' => true, 'showProgressBar' => true, 'autoSaveDrafts' => true];
$index = ['+' => [['var' => 'q_nps'], ['var' => 'q_hours']]];
$definition = [
    'schemaVersion' => 1,
    'settings' => $settings,
    'hiddenVariables' => [['key' => 'source', 'source' => 'url_param', 'param' => 'src', 'default' => 'moodle']],
    'calculatedFields' => [['key' => 'index', 'formula' => $index]],
    'pages' => $questions,
];

$texts = [
    'With p<0.05 & n>30 the examples were clear. "More of them", please.',
    '=1+1 and <b>bold</b> are typed by hand, and nobody may see a formula.',
    str_repeat('The tasks were too long for one evening, so I did them at the weekend. ', 25),
    'النتيجة واضحة. Größe, Ελληνικά, Кириллица, ภาษาไทย, தமிழ், 細胞 😀',
    "First line\nSecond line",
];
$jobs = [
    ['place' => 'Library', 'hours' => '8.5', 'since' => '2026-10-01', 'kind' => 'paid'],
    ['place' => 'Clinic A & B', 'kind' => 'free'],
];
$answers = static fn(int $i): array => [
    'q_nps' => $i * 7 % 11,
    'q_why' => $texts[$i % 5],
    'q_form' => ['lecture', 'seminar', 'online', 'other'][$i % 4],
    'q_form:other' => 'Tutorial <n>',
    'q_media' => [['slides'], ['book', 'videos'], ['videos', 'other'], []][$i % 4],
    'q_media:other' => 'Forum',
    'q_rank' => [['labs', 'talks', 'books'], ['books', 'labs'], ['talks']][$i % 3],
    'q_agree' => $i % 20
        ? ['pace' => array_keys($agree)[$i % 5], 'goals' => array_keys($agree)[$i % 3 + 2], 'help' => array_keys($agree)[$i % 4]]
        : ['pace' => 'yes', 'goals' => 'yes', 'help' => 'yes'],
    'q_when' => ['week' => ['morning', 'evening'], 'weekend' => $i % 2 ? ['day'] : []],
    'q_hours' => $i % 41 * 0.5,
    'q_term' => (string) ($i % 9 + 1),
    'q_word' => $i % 3 ? "Useful, n<{$i} & more" : '',
    'q_jobs' => $i % 4 ? array_slice($jobs, 0, $i % 3) : [],
    'q_spot' => [['x' => $i * 13 % 101, 'y' => $i * 29 % 101]],
    'q_text' => $i % 2 ? $texts[$i % 5] : '',
];

$common = ['course' => $course->id, 'section' => 1, 'intro' => 'It takes about 5 minutes.', 'kanonymity_min' => 5];
$activities = [
    'with names' => ['name' => 'Course evaluation', 'anonymity_mode' => 'identified', 'edit_window_sec' => DAYSECS, 'grade' => 10],
    'linked, start' => ['name' => 'Start of term', 'anonymity_mode' => 'pseudonymous', 'panel_uuid' => 'new'],
    'linked, end' => ['name' => 'End of term', 'anonymity_mode' => 'pseudonymous'],
    'anonymous' => ['name' => 'Anonymous feedback', 'anonymity_mode' => 'strict_anonymous'],
    'anonymous, few answers' => ['name' => 'Small seminar', 'anonymity_mode' => 'strict_anonymous'],
];
$folder = make_request_directory();
file_put_contents("{$folder}/notes.txt", 'Notes from the first week.');
$panel = null;
$total = 0;
foreach ($activities as $label => $record) {
    if ($label === 'linked, end') {
        $record['panel_uuid'] = $panel;
    }
    $rules = ['completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionsubmit' => 1];
    $module = $surveys->create_instance($common + $record + $rules);
    $activities[$label] = (int) $module->cmid;
    $panel = $DB->get_field('academicsurvey', 'panel_uuid', ['id' => $module->id]) ?: $panel;
    $survey = survey::from_cmid((int) $module->cmid);
    $definition['pages'][2]['questions'][1]['config']['image'] =
        (new images($survey))->receive("{$CFG->dirroot}/lib/tests/fixtures/gd-logo.png");
    $surveys->create_version((int) $module->id, 'published', $definition);
    $survey = survey::from_cmid((int) $module->cmid);
    $upload = definition::from_json(json_encode($definition, JSON_THROW_ON_ERROR))->questions['q_file'];
    // The last learner is absent, the one before leaves a draft where that is possible.
    $last = $label === 'anonymous, few answers' ? 4 : $count - 1;
    for ($i = 1; $i <= $last; $i++) {
        $userid = (int) $learners[$i]->id;
        $values = $answers($label === 'linked, end' ? $i + 1 : $i);
        if ($i === $count - 1) {
            if ($record['anonymity_mode'] !== 'strict_anonymous') {
                $input = new answer_input((int) $survey->record->active_version_id, json_encode($values), 60);
                attempt::run($survey, $userid, false, static fn(attempt $attempt) => $attempt->save($input, 'page_2'));
            }
            continue;
        }
        if ($i % 10 === 0) {
            $values['q_file'] = [(new uploads($survey))->receive($upload, "{$folder}/notes.txt", "notes {$i} A & B.txt", $userid)];
        }
        // Every twentieth person hurries.
        $surveys->create_submission($survey, $userid, $values, $i % 20 === 1 ? 5 : 200 + $i);
        $total++;
    }
}

cli_writeln("Course SURV{$run}: {$CFG->wwwroot}/course/view.php?id={$course->id}");
foreach ($activities as $label => $cmid) {
    cli_writeln("Survey, {$label}: {$CFG->wwwroot}/mod/academicsurvey/view.php?id={$cmid}");
}
cli_writeln("Accounts: surv{$run}teacher, surv{$run}tutor (Seminar 1), surv{$run}nogroup, surv{$run}1 to surv{$run}{$count}");
cli_writeln("{$count} learners, {$total} submitted surveys, " . round(microtime(true) - $start, 1) . ' seconds');
