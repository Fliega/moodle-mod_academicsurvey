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

use mod_academicsurvey\local\survey;

/**
 * What the pages around a survey have in common.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pages {
    /**
     * Prepare a page of the site. Managers do not always see the administration, so the pages do not belong to it.
     *
     * @param string $file File of the page.
     * @param array $params Parameters of the page.
     * @param string $title Title.
     */
    public static function start_site(string $file, array $params, string $title): void {
        global $PAGE;
        $templates = get_string('templates:site', 'mod_academicsurvey');
        $url = new \moodle_url("/mod/academicsurvey/$file", $params);
        $PAGE->set_context(\context_system::instance());
        $PAGE->set_url($url);
        $PAGE->set_pagelayout('standard');
        $PAGE->set_title($title);
        $PAGE->set_heading($templates);
        $PAGE->navbar->add($templates, new \moodle_url('/mod/academicsurvey/templates.php'));
        if ($title !== $templates) {
            $PAGE->navbar->add($title, $url);
        }
        $PAGE->requires->css(frontend::url('academicsurvey.css'));
    }

    /**
     * Prepare a page of a survey.
     *
     * @param survey $survey The survey.
     * @param string $file File of the page.
     * @param array $params More parameters of the page.
     * @param string $title Title.
     */
    public static function start_survey(survey $survey, string $file, array $params, string $title): void {
        global $PAGE;
        $course = $survey->cm->get_course();
        $PAGE->set_url("/mod/academicsurvey/$file", ['id' => $survey->cm->id] + $params);
        $PAGE->set_title("$course->shortname: " . $survey->cm->get_formatted_name() . ": $title");
        $PAGE->set_heading(format_string($course->fullname, true, ['context' => \context_course::instance($course->id)]));
        $PAGE->set_activity_record($survey->record);
        // The description and the completion of the activity would only take space.
        $PAGE->activityheader->set_attrs(['description' => '', 'hidecompletion' => true]);
        $PAGE->requires->css(frontend::url('academicsurvey.css'));
    }

    /**
     * Turn names into options of a select element.
     *
     * @param string[] $names Names by value.
     * @param string|int $selected Value that is selected.
     * @return array[]
     */
    public static function options(array $names, string|int $selected): array {
        return array_map(static fn(string|int $value, string $name): array => [
            'value' => (string) $value,
            'name' => $name,
            'selected' => (string) $value === (string) $selected,
        ], array_keys($names), $names);
    }

    /**
     * Name of a course or a survey as plain text.
     *
     * @param string $name Name.
     * @return string
     */
    public static function plain(string $name): string {
        return format_string($name, true, ['context' => \context_system::instance(), 'escape' => false]);
    }
}
