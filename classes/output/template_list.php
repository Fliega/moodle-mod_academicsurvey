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

use mod_academicsurvey\local\deployer;
use mod_academicsurvey\local\schema\definition;
use mod_academicsurvey\local\schema\question_type;
use mod_academicsurvey\local\template_bank;

/**
 * Templates of the site.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class template_list implements \renderable, \templatable {
    /**
     * Constructor.
     *
     * @param bool $canmanage Whether the person can change and deploy templates.
     * @param bool $canreport Whether the person can compare courses.
     * @param int $cmid ID of the course module of a survey that can start from a template, 0 if there is none.
     */
    public function __construct(
        /** @var bool Whether the person can change and deploy templates. */
        private readonly bool $canmanage,
        /** @var bool Whether the person can compare courses. */
        private readonly bool $canreport,
        /** @var int ID of the course module of a survey that can start from a template, 0 if there is none. */
        private readonly int $cmid = 0,
    ) {
    }

    #[\Override]
    public function export_for_template(\renderer_base $output): array {
        $categories = [];
        foreach (template_bank::all() as $template) {
            $categories[$template->category][] = $this->describe($template);
        }
        return [
            'categories' => array_map(static fn(string $name, array $templates): array => [
                'name' => $name === '' ? get_string('template:nocategory', 'mod_academicsurvey') : $name,
                'templates' => $templates,
            ], array_map('strval', array_keys($categories)), $categories),
            'empty' => !$categories,
        ];
    }

    /**
     * Describe a template.
     *
     * @param \stdClass $template Record.
     * @return array
     */
    private function describe(\stdClass $template): array {
        $questions = array_filter(
            definition::from_json($template->schema_json)->questions,
            static fn(array $question): bool => $question['type'] !== question_type::SECTION_INFO->value
        );
        $url = static fn(string $file, array $params = []): string =>
            (new \moodle_url("/mod/academicsurvey/$file", ['id' => $template->id] + $params))->out(false);
        $isused = $template->surveys > 0;
        $languages = array_keys(json_decode($template->translations_json ?? '{}', true));
        return [
            'id' => (int) $template->id,
            'title' => $template->title,
            'locked' => (bool) $template->is_locked,
            'questioncount' => count($questions),
            'questions' => array_values(array_column($questions, 'label')),
            'surveys' => (int) $template->surveys,
            'waiting' => $this->canmanage ? deployer::waiting((int) $template->id) : 0,
            'languages' => implode(', ', $languages),
            'deployurl' => $this->canmanage ? $url('deploy.php') : '',
            'reporturl' => $this->canreport && $isused ? $url('templatereport.php') : '',
            'editurl' => $this->canmanage ? $url('edittemplate.php') : '',
            'deleteurl' => $this->canmanage && !$isused ? $url('templates.php', ['delete' => 1]) : '',
            'cmid' => $this->cmid,
            'sesskey' => $this->cmid ? sesskey() : '',
        ];
    }
}
