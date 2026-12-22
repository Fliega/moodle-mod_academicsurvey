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

namespace mod_academicsurvey\local\schema;

use mod_academicsurvey\local\anonymity;
use mod_academicsurvey\local\quota_action;

/**
 * Checks the questions of a survey before they are saved or published.
 *
 * Only a version without problems can be published. Drafts may be incomplete, see {@see problem::$blocksdraft}.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class validator {
    /** @var int Version of the format. */
    public const FORMAT = 1;

    /** @var int Largest size of the JSON in bytes. */
    private const MAX_BYTES = 1000000;

    /** @var int Most pages, and most questions on a page. */
    private const MAX_ITEMS = 100;

    /**
     * Find problems.
     *
     * @param string $json Questions as JSON.
     * @param anonymity $mode Privacy mode of the survey.
     * @return problem[]
     */
    public static function check(string $json, anonymity $mode): array {
        if (strlen($json) > self::MAX_BYTES) {
            return [new problem('', 'toolarge', true)];
        }
        $data = json_decode($json, true, 64);
        // The other checks rely on the right structure.
        $problems = self::structure()->check($data, '');
        if ($problems) {
            return $problems;
        }
        $definition = new definition($data);
        return [...(new content($definition))->check(), ...(new references($definition, $mode))->check()];
    }

    /**
     * Structure of the JSON.
     *
     * @return field
     */
    private static function structure(): field {
        return field::object([
            'schemaVersion' => field::choice([self::FORMAT])->required(),
            'settings' => field::object([
                'renderMode' => field::choice(['classic', 'conversational']),
                'allowModeSwitch' => field::flag(),
                'showProgressBar' => field::flag(),
                'autoSaveDrafts' => field::flag(),
                'sendReceipt' => field::flag(),
            ]),
            'hiddenVariables' => field::items(field::object([
                'key' => field::key()->required(),
                'source' => field::choice(['url_param', 'moodle_context'])->required(),
                'param' => field::key(),
                'field' => field::choice(array_column(context_field::cases(), 'value')),
                'default' => field::text(255),
            ]), 50),
            'calculatedFields' => field::items(field::object([
                'key' => field::key()->required(),
                'formula' => field::rule()->required(),
            ]), 100),
            'pages' => field::items(field::object([
                'id' => field::key()->required(),
                'title' => field::text(255),
                'visibleIf' => field::rule(),
                'questions' => field::items(self::question(), self::MAX_ITEMS)->required(),
            ]), self::MAX_ITEMS)->required(),
            'actions' => field::items(self::action(), 50),
            'quotas' => field::items(field::object([
                'key' => field::key()->required(),
                'label' => field::text(255)->required(),
                'rule' => field::rule(),
                'target' => field::whole(1, 1000000)->required(),
                'action' => field::choice(array_column(quota_action::cases(), 'value'))->required(),
                'page' => field::key(),
            ]), 20),
        ]);
    }

    /**
     * Structure of a question.
     *
     * @return field
     */
    private static function question(): field {
        $types = [];
        foreach (question_type::cases() as $type) {
            $types[$type->value] = field::object([
                'key' => field::key()->required(),
                'type' => field::choice([$type->value])->required(),
                'label' => field::text(2000)->required(),
                'helpText' => field::text(5000),
                'required' => field::flag(),
                'logic' => field::object(['visibleIf' => field::rule()]),
            ] + $type->fields());
        }
        return field::typed($types);
    }

    /**
     * Structure of an action after submitting.
     *
     * @return field
     */
    private static function action(): field {
        $common = ['id' => field::key()->required(), 'triggerIf' => field::rule()];
        return field::typed([
            'moodle_message' => field::object($common + [
                'type' => field::choice(['moodle_message'])->required(),
                'targetRole' => field::key()->required(),
                'subject' => field::text(255)->required(),
                'body' => field::text(5000)->required(),
            ]),
            'webhook' => field::object($common + [
                'type' => field::choice(['webhook'])->required(),
                'url' => field::text(1000)->required(),
            ]),
        ]);
    }
}
