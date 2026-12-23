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

/**
 * Settings of a survey.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class settings {
    /** Choice in the settings form that starts a new panel. */
    public const NEW_PANEL = 'new';

    /**
     * Panels that surveys of a course belong to.
     *
     * @param int $courseid Course.
     * @return string[] Names of the surveys by panel.
     */
    public static function panels(int $courseid): array {
        global $DB;
        $select = 'course = ? AND panel_uuid IS NOT NULL';
        $panels = [];
        foreach ($DB->get_records_select('academicsurvey', $select, [$courseid], 'id', 'id, name, panel_uuid') as $survey) {
            $panels[$survey->panel_uuid][] = format_string($survey->name);
        }
        return array_map(fn(array $names): string => implode(', ', $names), $panels);
    }

    /**
     * Bring settings into a state the survey can keep its promises with.
     *
     * @param \stdClass $data Data of the settings form.
     * @param \stdClass|null $old Record of an existing survey.
     */
    public static function prepare(\stdClass $data, ?\stdClass $old = null): void {
        $limit = 0;
        if ($old && responses::exist((int) $old->id)) {
            // People have answered under these conditions.
            $data->anonymity_mode = $old->anonymity_mode;
            $data->panel_uuid = $old->panel_uuid;
            $limit = $old->anonymity_mode === anonymity::IDENTIFIED->value ? 0 : (int) $old->kanonymity_min;
        }
        $mode = anonymity::from($data->anonymity_mode ?? $old->anonymity_mode ?? anonymity::IDENTIFIED->value);
        $data->anonymity_mode = $mode->value;
        $panel = $data->panel_uuid ?? null;
        if ($mode === anonymity::STRICT) {
            // Nothing leads from a person to a response, so it cannot be linked or edited.
            $panel = null;
            $data->edit_window_sec = 0;
        }
        $data->panel_uuid = $panel === self::NEW_PANEL ? \core\uuid::generate() : ($panel ?: null);
        $smallest = $data->kanonymity_min ?? $old->kanonymity_min ?? 5;
        $data->kanonymity_min = max($mode->smallest_group(), (int) $smallest, $limit);
        self::prepare_reminder($data, $old);
    }

    /**
     * A reminder needs an end of the survey. If one of them changes, people are reminded again.
     *
     * @param \stdClass $data Data of the settings form.
     * @param \stdClass|null $old Record of an existing survey.
     */
    private static function prepare_reminder(\stdClass $data, ?\stdClass $old): void {
        $timeclose = (int) ($data->timeclose ?? $old->timeclose ?? 0);
        $data->remindbefore = $timeclose ? max(0, (int) ($data->remindbefore ?? $old->remindbefore ?? 0)) : 0;
        $isunchanged = $old && (int) $old->timeclose === $timeclose && (int) $old->remindbefore === $data->remindbefore;
        $data->timereminded = $isunchanged ? $old->timereminded : 0;
    }
}
