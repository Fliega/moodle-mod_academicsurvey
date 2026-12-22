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

use mod_academicsurvey\event\response_submitted;
use mod_academicsurvey\event\response_updated;
use mod_academicsurvey\local\logic\answer_values;
use mod_academicsurvey\local\logic\evaluation;
use mod_academicsurvey\local\schema\definition;
use mod_academicsurvey\local\schema\question_type;
use mod_academicsurvey\task\send_receipt;

/**
 * One person answering a survey: start or continue, save a draft, submit, and change a submitted response.
 *
 * The browser works out what to show. Everything it sends is worked out again here.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class attempt {
    /** @var int Seconds to wait for another request of the same person. */
    private const LOCK_TIMEOUT = 10;

    /** @var int Most files a person can upload to a survey in one session. */
    private const MAX_UPLOADS = 200;

    /** @var \stdClass|null The draft, or the response that is changed. Always null in anonymous surveys. */
    private readonly ?\stdClass $response;

    /**
     * Constructor.
     *
     * @param survey $survey The survey.
     * @param int $userid The person.
     * @param bool $editing Whether to change the submitted response.
     * @throws \moodle_exception If the person cannot do this now.
     */
    private function __construct(
        /** @var survey The survey. */
        private readonly survey $survey,
        /** @var int The person. */
        private readonly int $userid,
        /** @var bool Whether to change the submitted response. */
        private readonly bool $editing,
    ) {
        if ($editing) {
            $this->response = $survey->editable_response($userid)
                ?? throw new \moodle_exception('error:noedit', 'mod_academicsurvey');
            return;
        }
        $state = $survey->state_for($userid);
        if ($state !== survey_state::READY) {
            throw new \moodle_exception('state:' . $state->value, 'mod_academicsurvey', '', $survey->state_date($state));
        }
        $this->response = responses::latest($survey->record, $userid, responses::IN_PROGRESS);
    }

    /**
     * Do something while no other request of the same person can. Two clicks or two tabs would otherwise submit twice.
     *
     * @param survey $survey The survey.
     * @param int $userid The person.
     * @param bool $editing Whether to change the submitted response.
     * @param \Closure $action Gets the attempt.
     * @return mixed What the action returns.
     * @throws \moodle_exception If the person cannot answer now.
     */
    public static function run(survey $survey, int $userid, bool $editing, \Closure $action): mixed {
        $lock = \core\lock\lock_config::get_lock_factory('mod_academicsurvey')
            ->get_lock('respondent:' . $survey->id() . ":$userid", self::LOCK_TIMEOUT);
        if (!$lock) {
            throw new \moodle_exception('error:busy', 'mod_academicsurvey');
        }
        try {
            return $action(new self($survey, $userid, $editing));
        } finally {
            $lock->release();
        }
    }

    /**
     * What the page needs to show the questions.
     *
     * @param string[] $params Parameters in the address of the page, by name.
     * @return array
     */
    public function data(array $params): array {
        // A draft continues with the current questions. A submitted response keeps the version it belongs to.
        $versionid = (int) ($this->editing ? $this->response->version_id : $this->survey->record->active_version_id);
        $definition = quota_gate::apply($this->definition($versionid), $this->full_quotas());
        $stored = $this->stored();
        $names = array_map('strval', array_keys($stored));
        $known = array_filter($names, fn(string $name): bool => isset($definition->questions[explode(':', $name)[0]]));
        $person = new person_context($this->survey, $this->userid);
        $survey = browser_definition::export(translations::localize($definition, $versionid), $this->survey);
        return [
            'versionid' => $versionid,
            'survey' => $survey,
            'context' => $person->placeholders(new definition($survey)),
            'hidden' => $person->hidden($definition, $params, $stored),
            'answers' => array_intersect_key($stored, array_flip($known)),
            'pageid' => $this->editing ? '' : (string) $this->response?->current_page_id,
            'duration' => $this->editing ? 0 : (int) $this->response?->duration_sec,
            'drafts' => $this->draft_mode($definition)->value,
            'anonymous' => $this->survey->anonymity() === anonymity::STRICT,
            'seed' => respondent::seed($this->userid, $this->survey->id()),
        ];
    }

    /**
     * Take a file for a question.
     *
     * @param int $versionid Version that is answered.
     * @param string $key Key of the question.
     * @param string $path Where the file is now.
     * @param string $name Name of the file.
     * @return string The answer, see {@see uploads}.
     * @throws \moodle_exception If the question takes no files, not this one, or no more of them.
     */
    public function upload(int $versionid, string $key, string $path, string $name): string {
        global $SESSION;
        $question = $this->definition($versionid)->questions[$key] ?? null;
        if (($question['type'] ?? '') !== question_type::FILE_UPLOAD->value) {
            throw new \invalid_parameter_exception('This question takes no files.');
        }
        // Counted in the session, because an anonymous survey must not store who has uploaded something.
        $count = $SESSION->mod_academicsurvey_uploads[$this->survey->id()] ?? 0;
        if ($count >= self::MAX_UPLOADS) {
            throw new \moodle_exception('error:manyuploads', 'mod_academicsurvey');
        }
        $entry = (new uploads($this->survey))->receive($question, $path, $name, $this->userid);
        $SESSION->mod_academicsurvey_uploads[$this->survey->id()] = $count + 1;
        return $entry;
    }

    /**
     * Save a draft.
     *
     * @param answer_input $input Answers.
     * @param string $pageid Page the person is on.
     * @throws \invalid_parameter_exception If the survey does not keep drafts on the server.
     */
    public function save(answer_input $input, string $pageid): void {
        global $DB;
        $definition = $this->definition($input->versionid);
        if ($this->draft_mode($definition) !== draft_mode::SERVER) {
            throw new \invalid_parameter_exception('The survey does not keep drafts on the server.');
        }
        $hidden = $this->hidden($definition, $input);
        $gated = quota_gate::apply($definition, $this->full_quotas());
        $evaluation = logic_evaluator::evaluate($gated, $input->answers, $hidden);
        $record = [
            'version_id' => $input->versionid,
            'current_page_id' => in_array($pageid, $evaluation->pages, true) ? $pageid : null,
            'answers_json' => self::encode($evaluation->answers + $hidden),
            'duration_sec' => $this->duration($input),
            'timemodified' => $this->now(),
        ];
        $transaction = $DB->start_delegated_transaction();
        if ($this->response) {
            $id = (int) $this->response->id;
            $DB->update_record('academicsurvey_responses', ['id' => $id] + $record);
        } else {
            $status = ['status' => responses::IN_PROGRESS, 'quality_flags' => quality_checker::NONE];
            $id = (int) $DB->insert_record('academicsurvey_responses', $record + $status + $this->identity($input));
        }
        // Files that only wait are deleted after some time, so they have to belong to the draft.
        (new uploads($this->survey))->attach($definition, $evaluation->answers, $id, false);
        $transaction->allow_commit();
    }

    /**
     * Submit the answers.
     *
     * @param answer_input $input Answers.
     * @return logic\answer_error[] Why the answers cannot be submitted, by key of the question. Empty if they were.
     * @throws \moodle_exception If there are enough responses.
     */
    public function submit(answer_input $input): array {
        global $DB;
        $definition = $this->definition($input->versionid);
        $hidden = $this->hidden($definition, $input);
        $transaction = $DB->start_delegated_transaction();
        try {
            [$evaluation, $counted, $errors] = $this->evaluate($definition, $hidden, $input);
            if (!$errors) {
                $response = $this->store($definition, $evaluation, $hidden, $input, $counted);
                (new uploads($this->survey))->attach($definition, $evaluation->answers, (int) $response->id, true);
                $this->index($response, answer_index::rows($definition, $evaluation, $hidden));
                $this->follow_up($definition, $response);
            }
            $transaction->allow_commit();
        } catch (\Throwable $exception) {
            if (!$transaction->is_disposed()) {
                $transaction->rollback($exception);
            }
            throw $exception;
        }
        if (!$errors) {
            $this->announce((int) $response->id);
        }
        return $errors;
    }

    /**
     * Work out the answers and take a place in the limits they count for.
     *
     * If somebody else takes the last place at the same moment, fewer questions may count, so the answers are worked out again.
     *
     * @param definition $definition Questions.
     * @param string[] $hidden Hidden variables by key.
     * @param answer_input $input What the browser sent.
     * @return array The evaluation, the keys of the limits, and errors by key of the question.
     * @throws \moodle_exception If there are enough responses.
     */
    private function evaluate(definition $definition, array $hidden, answer_input $input): array {
        $uploads = new uploads($this->survey);
        $full = $this->full_quotas();
        do {
            $evaluation = logic_evaluator::evaluate(quota_gate::apply($definition, $full), $input->answers, $hidden);
            $errors = $evaluation->errors
                ?: $uploads->check($definition, $evaluation->answers, (int) $this->response?->id);
            if ($errors) {
                return [$evaluation, [], $errors];
            }
            $values = new answer_values(self::values($evaluation, $hidden));
            [$counted, $missed] = (new quotas($this->survey->record))->take($values, $full, $this->counted());
            $full += $missed;
        } while ($missed);
        return [$evaluation, $counted, []];
    }

    /**
     * Limits that are reached, apart from those in which the response has a place already.
     *
     * @return \stdClass[] Records by key.
     */
    private function full_quotas(): array {
        return array_diff_key((new quotas($this->survey->record))->full(), array_flip($this->counted()));
    }

    /**
     * Limits in which the response has a place.
     *
     * @return string[] Keys.
     */
    private function counted(): array {
        return quotas::split($this->response?->counted_quotas);
    }

    /**
     * What a new response starts. It belongs to the transaction, so nothing gets lost and nothing happens without a response.
     *
     * @param definition $definition Questions.
     * @param \stdClass $response Record.
     */
    private function follow_up(definition $definition, \stdClass $response): void {
        if ($this->editing) {
            return;
        }
        responses::count_submission($this->survey->id(), $this->userid);
        (new action_dispatcher($this->survey))->dispatch($definition, $response);
        if ($definition->data['settings']['sendReceipt'] ?? false) {
            $task = new send_receipt();
            $task->set_component('mod_academicsurvey');
            $task->set_userid($this->userid);
            $task->set_custom_data(['cmid' => (int) $this->survey->cm->id]);
            \core\task\manager::queue_adhoc_task($task);
        }
    }

    /**
     * Read a version. People can finish with the version they have started, even if there is a newer one.
     *
     * @param int $id ID of the version.
     * @return definition
     * @throws \invalid_parameter_exception If the person cannot answer this version.
     */
    private function definition(int $id): definition {
        global $DB;
        $conditions = ['id' => $id, 'academicsurveyid' => $this->survey->id()];
        $version = $DB->get_record('academicsurvey_versions', $conditions, 'status, schema_json');
        $wrong = $this->editing && $id !== (int) $this->response->version_id;
        if (!$version || $version->status === 'draft' || $wrong) {
            throw new \invalid_parameter_exception('This version of the survey cannot be answered.');
        }
        return definition::from_json($version->schema_json);
    }

    /**
     * Where a draft of this attempt is kept.
     *
     * @param definition $definition Questions.
     * @return draft_mode
     */
    private function draft_mode(definition $definition): draft_mode {
        return match (true) {
            $this->editing, !($definition->data['settings']['autoSaveDrafts'] ?? true) => draft_mode::NONE,
            $this->survey->anonymity() === anonymity::STRICT => draft_mode::BROWSER,
            default => draft_mode::SERVER,
        };
    }

    /**
     * Values that are stored already.
     *
     * @return array By key.
     */
    private function stored(): array {
        return $this->response ? (array) json_decode($this->response->answers_json, true) : [];
    }

    /**
     * Hidden variables.
     *
     * @param definition $definition Questions.
     * @param answer_input $input What the browser sent.
     * @return string[] By key.
     */
    private function hidden(definition $definition, answer_input $input): array {
        return (new person_context($this->survey, $this->userid))->hidden($definition, $input->params, $this->stored());
    }

    /**
     * Current time.
     *
     * @return int
     */
    private function now(): int {
        return \core\di::get(\core\clock::class)->time();
    }

    /**
     * Seconds it took to answer. The browser counts them, so the start of a draft is the limit.
     *
     * @param answer_input $input What the browser sent.
     * @return int
     */
    private function duration(answer_input $input): int {
        $limit = $this->response ? $this->now() - (int) $this->response->timecreated : DAYSECS;
        return max(0, min($input->duration, $limit));
    }

    /**
     * Columns of a new response that never change: who and since when. In anonymous surveys that is nobody, and the day.
     *
     * @param answer_input $input What the browser sent.
     * @return array
     */
    private function identity(answer_input $input): array {
        $record = $this->survey->record;
        $mode = $this->survey->anonymity();
        $isknown = $mode === anonymity::PSEUDONYMOUS;
        return [
            'academicsurveyid' => $this->survey->id(),
            'userid' => $mode === anonymity::IDENTIFIED ? $this->userid : 0,
            'respondent_hash' => $isknown ? respondent::hash($this->userid, $this->survey->id(), $record->panel_uuid) : null,
            // The day before would stand out in an anonymous survey, so whoever answers around midnight starts on the same day.
            'timecreated' => $mode === anonymity::STRICT
                ? $this->survey->storable_time($this->now())
                : $this->now() - $this->duration($input),
        ];
    }

    /**
     * Write the response.
     *
     * @param definition $definition Questions.
     * @param evaluation $evaluation Answers.
     * @param string[] $hidden Hidden variables by key.
     * @param answer_input $input What the browser sent.
     * @param string[] $counted Limits in which it has a place.
     * @return \stdClass Record without the columns that never change.
     */
    private function store(
        definition $definition,
        evaluation $evaluation,
        array $hidden,
        answer_input $input,
        array $counted
    ): \stdClass {
        global $DB;
        $isstrict = $this->survey->anonymity() === anonymity::STRICT;
        $duration = $this->editing ? (int) $this->response->duration_sec : $this->duration($input);
        $now = $this->survey->storable_time($this->now());
        $record = (object) [
            'version_id' => $input->versionid,
            'status' => responses::COMPLETED,
            'current_page_id' => null,
            'answers_json' => self::encode(self::values($evaluation, $hidden)),
            // With the log, the exact duration would lead to the person.
            'duration_sec' => $isstrict ? 0 : $duration,
            'quality_flags' => quality_checker::analyze($definition, $evaluation, $duration),
            'timemodified' => $now,
            // Changing answers does not start the time for changes again.
            'timesubmitted' => $this->editing ? (int) $this->response->timesubmitted : $now,
            // Nobody can change an anonymous response, so there is no need to know.
            'counted_quotas' => $isstrict || !$counted ? null : implode(',', $counted),
        ];
        if (!$this->editing) {
            $record->awaits_digest = (int) (new action_dispatcher($this->survey))->uses_digest($definition);
        }
        if ($this->response) {
            $record->id = $this->response->id;
            $DB->update_record('academicsurvey_responses', $record);
        } else {
            $record->id = $DB->insert_record('academicsurvey_responses', (array) $record + $this->identity($input));
        }
        return $record;
    }

    /**
     * Write the rows for reports.
     *
     * @param \stdClass $response ID and time of submission.
     * @param array[] $rows Rows.
     */
    private function index(\stdClass $response, array $rows): void {
        global $DB;
        $tags = $this->editing ? $this->tags((int) $response->id) : [];
        $DB->delete_records('academicsurvey_ans_items', ['response_id' => $response->id]);
        $common = [
            'response_id' => $response->id,
            'academicsurveyid' => $this->survey->id(),
            'course_id' => $this->survey->record->course,
            'template_uuid' => $this->survey->record->template_uuid,
            'submitted_at' => $response->timesubmitted,
        ];
        $DB->insert_records('academicsurvey_ans_items', array_map(
            static fn(array $row): array => $common + $row + ['tags_json' => $tags[self::text_key($row)] ?? null],
            $rows
        ));
    }

    /**
     * Tags that staff gave to the texts of a response. They stay if the text does.
     *
     * @param int $responseid ID of the response.
     * @return string[] JSON by {@see self::text_key()}.
     */
    private function tags(int $responseid): array {
        global $DB;
        $tags = [];
        $select = 'response_id = ? AND tags_json IS NOT NULL';
        foreach ($DB->get_records_select('academicsurvey_ans_items', $select, [$responseid]) as $row) {
            $tags[self::text_key((array) $row)] = $row->tags_json;
        }
        return $tags;
    }

    /**
     * What makes a text the same one after a change.
     *
     * @param array $row Row for reports.
     * @return string
     */
    private static function text_key(array $row): string {
        return json_encode([$row['question_key'], $row['option_key'], $row['text_val']], JSON_THROW_ON_ERROR);
    }

    /**
     * Tell the rest of Moodle.
     *
     * @param int $responseid ID of the response.
     */
    private function announce(int $responseid): void {
        global $CFG;
        if ($this->editing) {
            response_updated::create_for($this->survey, $this->userid, $responseid)->trigger();
            return;
        }
        response_submitted::create_for($this->survey, $this->userid, $responseid)->trigger();
        if ($this->survey->record->completionsubmit) {
            require_once($CFG->libdir . '/completionlib.php');
            $completion = new \completion_info($this->survey->cm->get_course());
            $completion->update_state($this->survey->cm, COMPLETION_COMPLETE, $this->userid);
        }
        if ($this->survey->record->grade) {
            (new gradebook($this->survey->record))->update_grades($this->userid);
        }
    }

    /**
     * Everything a response consists of.
     *
     * @param evaluation $evaluation Answers.
     * @param string[] $hidden Hidden variables by key.
     * @return array By key.
     */
    private static function values(evaluation $evaluation, array $hidden): array {
        $calculated = array_filter($evaluation->calculated, static fn(mixed $value): bool => $value !== null);
        return $evaluation->answers + $hidden + $calculated;
    }

    /**
     * Write values by key as JSON.
     *
     * @param array $values Values.
     * @return string
     */
    private static function encode(array $values): string {
        return json_encode((object) $values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
