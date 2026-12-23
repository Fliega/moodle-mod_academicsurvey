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

use mod_academicsurvey\local\logic\evaluation;
use mod_academicsurvey\local\logic\expression;
use mod_academicsurvey\local\logic\piping;
use mod_academicsurvey\local\report\small_groups;
use mod_academicsurvey\local\schema\context_field;
use mod_academicsurvey\local\schema\definition;

/**
 * Runs an action: sends a message to staff, or data to another server.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class action_runner {
    /**
     * Constructor.
     *
     * @param survey $survey The survey.
     * @param definition $definition Questions the action belongs to.
     * @param array $action The action.
     */
    public function __construct(
        /** @var survey The survey. */
        private readonly survey $survey,
        /** @var definition Questions the action belongs to. */
        private readonly definition $definition,
        /** @var array The action. */
        private readonly array $action,
    ) {
    }

    /**
     * Run the action for a response.
     *
     * @param \stdClass $response Record.
     */
    public function run_for_response(\stdClass $response): void {
        $stored = (array) json_decode($response->answers_json, true);
        $evaluation = logic_evaluator::evaluate($this->definition, $stored, $this->hidden($stored));
        if ($this->action['type'] === 'webhook') {
            $this->call([
                'response' => [
                    'id' => (int) $response->id,
                    'timesubmitted' => (int) $response->timesubmitted,
                    'answers' => (object) $this->plain_answers($evaluation, $stored),
                ],
            ]);
            return;
        }
        $userid = (int) $response->userid;
        // Only the texts of this action, because others may need more about the person.
        $context = (new person_context($this->survey, $userid))->placeholders(new definition($this->action));
        $fill = static fn(string $text): string => $evaluation->fill($text, $context);
        $this->message($fill, static fn(): string => '', $userid);
    }

    /**
     * Run the action for several responses of a survey without names.
     *
     * @param int|null $matches How many of them the action is for, null if that may not be shown.
     * @param int $total How many there are.
     */
    public function run_for_digest(?int $matches, int $total): void {
        if ($this->action['type'] === 'webhook') {
            $this->call(['digest' => ['matches' => $matches, 'total' => $total]]);
            return;
        }
        $context = (new person_context($this->survey, 0))->placeholders(new definition($this->action), true);
        $fill = static fn(string $text): string => piping::fill($text, static fn(string $name): string => $context[$name] ?? '');
        $numbers = ['matches' => $matches, 'total' => $total, 'limit' => small_groups::limit($this->survey)];
        $name = $matches === null ? 'message:digest_hidden' : 'message:digest';
        $this->message($fill, static fn(): string => "\n\n" . get_string($name, 'mod_academicsurvey', $numbers), 0);
    }

    /**
     * Send the message.
     *
     * @param \Closure $fill Fills in the placeholders of a text.
     * @param \Closure $note Returns what to add to the text, in the current language.
     * @param int $respondent Whose response it is about, 0 if it is about several.
     */
    private function message(\Closure $fill, \Closure $note, int $respondent): void {
        // A line break in an answer has no place in a subject.
        $subject = \core_text::substr(trim(preg_replace('/\s+/u', ' ', $fill($this->action['subject']))), 0, 255);
        $write = fn(): array => [$subject, $fill($this->action['body']) . $note()];
        foreach ((new action_recipients($this->survey))->with_role($this->action['targetRole'], $respondent) as $user) {
            notifier::send($this->survey, 'action', $user, $write, 'report.php');
        }
    }

    /**
     * Send data to the other server. The settings can have changed since the questions were published.
     *
     * @param array $content What the action is about.
     */
    private function call(array $content): void {
        if (!webhook::is_allowed($this->action['url'])) {
            mtrace('Webhooks to this address are not allowed.');
            return;
        }
        webhook::send($this->action['url'], [
            'action' => $this->action['id'],
            'survey' => ['cmid' => (int) $this->survey->cm->id, 'courseid' => (int) $this->survey->cm->course],
        ] + $content);
    }

    /**
     * Stored hidden variables.
     *
     * @param array $stored Stored values by key.
     * @return array By key.
     */
    private function hidden(array $stored): array {
        return array_intersect_key($stored, array_flip(array_column($this->definition->hidden(), 'key')));
    }

    /**
     * Stored values for another server. Files are only named: the rest of the entry is internal. Names of people stay here.
     *
     * @param evaluation $evaluation Answers.
     * @param array $stored Stored values by key.
     * @return array By key.
     */
    private function plain_answers(evaluation $evaluation, array $stored): array {
        foreach ($this->definition->questions as $key => $question) {
            if ($question['type'] === schema\question_type::FILE_UPLOAD->value && isset($stored[$key])) {
                $stored[$key] = $evaluation->fill('{{' . $key . '}}');
            }
        }
        return array_diff_key($stored, array_flip($this->names_of_people()));
    }

    /**
     * Hidden variables with the name of the person, and calculated fields that use them.
     *
     * @return string[] Keys.
     */
    private function names_of_people(): array {
        $fields = [context_field::USER_FIRSTNAME->value, context_field::USER_FULLNAME->value];
        $keys = [];
        foreach ($this->definition->hidden() as $variable) {
            if ($variable['source'] !== 'url_param' && in_array($variable['field'] ?? '', $fields, true)) {
                $keys[] = $variable['key'];
            }
        }
        // Formulas can use others, in any order.
        do {
            $count = count($keys);
            foreach ($this->definition->formulas as $key => $formula) {
                if (!in_array($key, $keys, true) && array_intersect(expression::names($formula), $keys)) {
                    $keys[] = $key;
                }
            }
        } while (count($keys) > $count);
        return $keys;
    }
}
