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
 * Sends messages of a survey through Moodle, in the language of whoever gets them.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class notifier {
    /**
     * Send a message.
     *
     * @param survey $survey The survey.
     * @param string $type Name in db/messages.php.
     * @param \stdClass $recipient Record of the user.
     * @param \Closure $write Returns subject and text, both without HTML. Runs in the language of the recipient.
     * @param string $page Page of the plugin that the message leads to.
     */
    public static function send(
        survey $survey,
        string $type,
        \stdClass $recipient,
        \Closure $write,
        string $page = 'view.php'
    ): void {
        $before = force_current_language($recipient->lang);
        try {
            [$subject, $text] = $write();
            $url = new \moodle_url("/mod/academicsurvey/$page", ['id' => $survey->cm->id]);
            $name = self::name($survey);
            $message = new \core\message\message();
            $message->component = 'mod_academicsurvey';
            $message->name = $type;
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $recipient;
            $message->subject = $subject;
            $message->fullmessage = $text . "\n\n" . $url->out(false);
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = text_to_html(s($text)) . \html_writer::tag('p', \html_writer::link($url, s($name)));
            $message->smallmessage = $subject;
            $message->notification = 1;
            $message->contexturl = $url->out(false);
            $message->contexturlname = $name;
            $message->courseid = $survey->cm->course;
            message_send($message);
        } finally {
            force_current_language($before);
        }
    }

    /**
     * Name of a survey and its course, for texts without HTML.
     *
     * @param survey $survey The survey.
     * @return string[] Survey and course.
     */
    public static function names(survey $survey): array {
        $course = $survey->cm->get_course();
        $options = ['context' => $survey->context, 'escape' => false];
        return ['survey' => self::name($survey), 'course' => format_string($course->fullname, true, $options)];
    }

    /**
     * Name of a survey, without HTML.
     *
     * @param survey $survey The survey.
     * @return string
     */
    private static function name(survey $survey): string {
        return format_string($survey->record->name, true, ['context' => $survey->context, 'escape' => false]);
    }
}
