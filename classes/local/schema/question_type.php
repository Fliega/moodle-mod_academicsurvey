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

/**
 * Types of questions.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
enum question_type: string {
    // Answer: key of an option.
    case SINGLE_CHOICE = 'single_choice';

    // Answer: list of option keys.
    case MULTI_CHOICE = 'multi_choice';

    // Answer: option key by row key, or a list of them if several are allowed.
    case LIKERT_MATRIX = 'likert_matrix';

    // Answer: whole number from 0 to 10.
    case NPS = 'nps';

    // Answer: number.
    case SLIDER = 'slider';

    // Answer: text. Also for numbers and dates, exactly as they were typed.
    case SHORT_TEXT = 'short_text';

    // Answer: text.
    case LONG_TEXT = 'long_text';

    // Answer: list of rows, each with a text or an option key by column key.
    case REPEATING_TABLE = 'repeating_table';

    // Answer: list of option keys, best first.
    case RANKED_CHOICE = 'ranked_choice';

    // Answer: list of points with x and y in percent of the image.
    case HOTSPOT = 'hotspot';

    // Answer: list of files, each as token and name, see uploads.
    case FILE_UPLOAD = 'file_upload';

    // No answer.
    case SECTION_INFO = 'section_info';

    /**
     * Whether people choose from options.
     *
     * @return bool
     */
    public function has_options(): bool {
        return in_array($this, [self::SINGLE_CHOICE, self::MULTI_CHOICE, self::LIKERT_MATRIX, self::RANKED_CHOICE], true);
    }

    /**
     * Fields that only questions of this type have.
     *
     * @return field[] By name.
     */
    public function fields(): array {
        $options = [
            'options' => field::items(self::option(true), 200),
            'randomizeOptions' => field::flag(),
            'anchorLastOptions' => field::items(field::key(), 200),
        ];
        $selection = field::object(['minSelected' => field::whole(0, 200), 'maxSelected' => field::whole(1, 200)]);
        $scale = ['lowLabel' => field::text(255), 'highLabel' => field::text(255)];
        return match ($this) {
            self::SINGLE_CHOICE => $options + [
                'config' => field::object(['display' => field::choice(['radio', 'dropdown'])]),
            ],
            self::MULTI_CHOICE, self::RANKED_CHOICE => $options + ['validation' => $selection],
            self::LIKERT_MATRIX => [
                'rows' => field::items(field::object([
                    'key' => field::key()->required(),
                    'label' => field::text(1000)->required(),
                ]), 100),
                'options' => field::items(self::option(false), 200),
                'config' => field::object(['multiple' => field::flag()]),
            ],
            self::NPS => ['config' => field::object($scale + ['min' => field::choice([0]), 'max' => field::choice([10])])],
            self::SLIDER => ['config' => field::object($scale + [
                'min' => field::number()->required(),
                'max' => field::number()->required(),
                'step' => field::number(),
            ])->required()],
            self::SHORT_TEXT, self::LONG_TEXT => $this->text_fields(),
            self::REPEATING_TABLE => $this->table_fields(),
            self::HOTSPOT => [
                'config' => field::object(['image' => field::text(255), 'imageAlt' => field::text(1000)]),
                'validation' => field::object(['minPoints' => field::whole(0, 20), 'maxPoints' => field::whole(1, 20)]),
            ],
            self::FILE_UPLOAD => ['config' => field::object([
                'maxFiles' => field::whole(1, 20),
                'maxBytes' => field::whole(1, PHP_INT_MAX),
                'types' => field::items(field::text(100), 50),
            ])],
            self::SECTION_INFO => ['content' => field::text(50000)],
        };
    }

    /**
     * An option.
     *
     * @param bool $withtext Whether people can be asked for a text with it, as in "Other".
     * @return field
     */
    private static function option(bool $withtext): field {
        return field::object([
            'key' => field::key()->required(),
            'label' => field::text(1000)->required(),
            'code' => field::number(),
        ] + ($withtext ? ['hasTextInput' => field::flag()] : []));
    }

    /**
     * Fields of questions with a text as answer.
     *
     * @return field[] By name.
     */
    private function text_fields(): array {
        if ($this === self::LONG_TEXT) {
            return ['validation' => field::object([
                'minLength' => field::whole(0, 50000),
                'maxLength' => field::whole(1, 50000),
                'minWords' => field::whole(0, 10000),
                'maxWords' => field::whole(1, 10000),
            ])];
        }
        return [
            'config' => field::object(['placeholder' => field::text(255)]),
            'validation' => field::object([
                'format' => field::choice(['text', 'email', 'number', 'date']),
                'minLength' => field::whole(0, 1000),
                'maxLength' => field::whole(1, 1000),
                'min' => field::text(20),
                'max' => field::text(20),
                'mask' => field::text(50),
                'pattern' => field::text(200),
                'patternMessage' => field::text(255),
            ]),
        ];
    }

    /**
     * Fields of a table to which people add rows.
     *
     * @return field[] By name.
     */
    private function table_fields(): array {
        return [
            'columns' => field::items(field::object([
                'key' => field::key()->required(),
                'label' => field::text(1000)->required(),
                'type' => field::choice(['text', 'number', 'date', 'choice'])->required(),
                'required' => field::flag(),
                'options' => field::items(self::option(false), 200),
            ]), 20),
            'validation' => field::object(['minRows' => field::whole(0, 100), 'maxRows' => field::whole(1, 100)]),
        ];
    }
}
