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

use mod_academicsurvey\event\version_published;
use mod_academicsurvey\local\schema\definition;
use mod_academicsurvey\local\schema\problem;
use mod_academicsurvey\local\schema\validator;

/**
 * Editing the questions of a survey: load, save a draft and publish.
 *
 * Published versions never change. Editing creates a draft, and publishing it archives the version before.
 *
 * @package    mod_academicsurvey
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class builder {
    /** @var int Seconds to wait for another request that saves. */
    private const LOCK_TIMEOUT = 10;

    /** @var string What people start with. */
    private const EMPTY = '{"schemaVersion":1,"pages":[{"id":"page_1","questions":[]}]}';

    /**
     * Constructor.
     *
     * @param survey $survey The survey.
     */
    public function __construct(
        /** @var survey The survey. */
        private readonly survey $survey,
    ) {
    }

    /**
     * What the builder needs to start.
     *
     * @return array
     */
    public function load(): array {
        $json = $this->current();
        return [
            'survey' => $json,
            'used' => $this->used(),
            'locked' => template_bank::lock($this->survey->record->template_uuid)->keys(),
        ] + $this->status($json);
    }

    /**
     * Save a draft, and publish it if there are no problems.
     *
     * @param string $json Questions as JSON.
     * @param string $revision Revision that was edited.
     * @param bool $publish Whether to publish.
     * @param int $userid Who does it.
     * @return array Whether it was saved, whether it was published, and the status.
     * @throws \moodle_exception If somebody else has saved in the meantime.
     */
    public function save(string $json, string $revision, bool $publish, int $userid): array {
        $lock = $this->lock();
        try {
            $current = $this->current();
            // The same content twice is no conflict: the answer to the first request may have got lost.
            if ($revision !== self::revision($current) && $json !== $current) {
                throw new \moodle_exception('error:conflict', 'mod_academicsurvey');
            }
            $problems = $this->problems($json);
            foreach ($problems as $problem) {
                if ($problem->blocksdraft) {
                    return ['saved' => false, 'published' => false] + $this->status($current, $problems);
                }
            }
            $this->store($json, $userid);
            $publish = $publish && !$problems;
            if ($publish) {
                $this->publish($userid);
            }
            return ['saved' => true, 'published' => $publish] + $this->status($json, $problems);
        } finally {
            $lock->release();
        }
    }

    /**
     * Start with the questions of a template. A draft is replaced.
     *
     * @param string $json Questions as JSON, already checked.
     * @param array[][] $translations Translations, see {@see translations::of_version()}.
     * @param int $userid Who does it.
     */
    public function start(string $json, array $translations, int $userid): void {
        $lock = $this->lock();
        try {
            $this->store($json, $userid);
            translations::replace((int) $this->draft()->id, $translations);
        } finally {
            $lock->release();
        }
    }

    /**
     * The version that is edited: the draft, otherwise the published one.
     *
     * @return \stdClass|null Record. Null if there are no questions yet.
     */
    public function version(): ?\stdClass {
        return $this->draft() ?? $this->active();
    }

    /**
     * Wait until no other request saves.
     *
     * @return \core\lock\lock
     * @throws \moodle_exception If it takes too long.
     */
    private function lock(): \core\lock\lock {
        $lock = \core\lock\lock_config::get_lock_factory('mod_academicsurvey')
            ->get_lock('builder:' . $this->survey->id(), self::LOCK_TIMEOUT);
        return $lock ?: throw new \moodle_exception('error:builderbusy', 'mod_academicsurvey');
    }

    /**
     * Find problems, including those that only exist because of earlier versions, responses or the template.
     *
     * @param string $json Questions as JSON.
     * @return problem[]
     */
    private function problems(string $json): array {
        $problems = validator::check($json, $this->survey->anonymity());
        if (array_filter($problems, static fn(problem $problem): bool => $problem->blocksdraft)) {
            return $problems;
        }
        $definition = definition::from_json($json);
        $used = $this->used();
        foreach ($definition->pages() as $p => $page) {
            foreach ($page['questions'] as $q => $question) {
                // Reports put the answers of all versions together by key.
                if (($used[$question['key']]['type'] ?? $question['type']) !== $question['type']) {
                    $problems[] = new problem("pages.$p.questions.$q.key", 'typechanged');
                }
            }
        }
        return [
            ...$problems,
            ...$this->image_problems($definition),
            ...$this->action_problems($definition),
            ...quotas::check($this->survey, $definition),
            ...template_bank::lock($this->survey->record->template_uuid)->check($definition),
        ];
    }

    /**
     * Find actions that cannot work on this site.
     *
     * @param definition $definition Questions.
     * @return problem[]
     */
    private function action_problems(definition $definition): array {
        $actions = $definition->data['actions'] ?? [];
        $roles = $actions ? (new action_recipients($this->survey))->roles() : [];
        $problems = [];
        foreach ($actions as $i => $action) {
            if ($action['type'] === 'webhook') {
                // An address that is no address has a problem already.
                if (str_starts_with($action['url'], 'https://') && !webhook::is_allowed($action['url'])) {
                    $problems[] = new problem("actions.$i.url", 'nowebhook');
                }
            } else if (!isset($roles[$action['targetRole']])) {
                $problems[] = new problem("actions.$i.targetRole", 'norole');
            }
        }
        return $problems;
    }

    /**
     * Find images that the survey does not have, for example because the questions come from another one.
     *
     * @param definition $definition Questions.
     * @return problem[]
     */
    private function image_problems(definition $definition): array {
        $names = images::names($definition);
        $images = new images($this->survey);
        $problems = [];
        foreach ($definition->pages() as $p => $page) {
            foreach ($page['questions'] as $q => $question) {
                if (isset($names[$question['key']]) && !$images->exists($names[$question['key']])) {
                    $problems[] = new problem("pages.$p.questions.$q.config.image", 'noimage');
                }
            }
        }
        return $problems;
    }

    /**
     * State of the questions.
     *
     * @param string $json Questions as they are stored.
     * @param problem[]|null $problems Problems, or null to look for them.
     * @return array
     */
    private function status(string $json, ?array $problems = null): array {
        return [
            'revision' => self::revision($json),
            'version' => (int) ($this->active()->version_num ?? 0),
            'haschanges' => $this->draft() !== null,
            'problems' => $problems ?? $this->problems($json),
            'limits' => quotas::progress($this->survey),
        ];
    }

    /**
     * Fingerprint of a state of the questions.
     *
     * @param string $json Questions as JSON.
     * @return string
     */
    private static function revision(string $json): string {
        return hash('sha256', $json);
    }

    /**
     * Questions to edit: the draft, otherwise the published version, otherwise an empty page.
     *
     * @return string JSON.
     */
    private function current(): string {
        return $this->version()->schema_json ?? self::EMPTY;
    }

    /**
     * The draft.
     *
     * @return \stdClass|null Record.
     */
    private function draft(): ?\stdClass {
        global $DB;
        $conditions = ['academicsurveyid' => $this->survey->id(), 'status' => 'draft'];
        $drafts = $DB->get_records('academicsurvey_versions', $conditions, 'id DESC', '*', 0, 1);
        return reset($drafts) ?: null;
    }

    /**
     * The version that people answer. It is read again each time, because publishing changes it.
     *
     * @return \stdClass|null Record.
     */
    private function active(): ?\stdClass {
        global $DB;
        $sql = 'SELECT v.*
                  FROM {academicsurvey_versions} v
                  JOIN {academicsurvey} s ON s.active_version_id = v.id
                 WHERE s.id = ?';
        return $DB->get_record_sql($sql, [$this->survey->id()]) ?: null;
    }

    /**
     * Keys that were published, so they must not get another meaning.
     *
     * @return array[] By key of the question: its type, and the keys of its options, rows and columns as parts.
     */
    private function used(): array {
        global $DB;
        $used = [];
        $select = 'academicsurveyid = ? AND status <> ?';
        $params = [$this->survey->id(), 'draft'];
        foreach ($DB->get_fieldset_select('academicsurvey_versions', 'schema_json', $select, $params) as $json) {
            foreach (definition::from_json($json)->questions as $key => $question) {
                $columns = $question['columns'] ?? [];
                $lists = [$question['options'] ?? [], $question['rows'] ?? [], $columns, ...array_column($columns, 'options')];
                $parts = array_column(array_merge(...$lists), 'key');
                $used[$key] ??= ['type' => $question['type'], 'parts' => []];
                $used[$key]['parts'] = array_values(array_unique([...$used[$key]['parts'], ...$parts]));
            }
        }
        return $used;
    }

    /**
     * Write the draft, unless nothing has changed.
     *
     * @param string $json Questions as JSON.
     * @param int $userid Who does it.
     */
    private function store(string $json, int $userid): void {
        global $DB;
        $draft = $this->draft();
        $active = $this->active();
        if ($json === ($draft ?? $active)?->schema_json) {
            return;
        }
        $record = ['schema_json' => $json, 'created_by' => $userid, 'timecreated' => $this->now()];
        if ($draft) {
            $DB->update_record('academicsurvey_versions', ['id' => $draft->id] + $record);
            return;
        }
        $conditions = ['academicsurveyid' => $this->survey->id()];
        $last = (int) $DB->get_field('academicsurvey_versions', 'MAX(version_num)', $conditions);
        $record += $conditions + ['version_num' => $last + 1, 'status' => 'draft'];
        $id = (int) $DB->insert_record('academicsurvey_versions', $record);
        if ($active) {
            translations::replace($id, translations::of_version((int) $active->id));
        }
    }

    /**
     * Publish the draft, if there is one.
     *
     * @param int $userid Who does it.
     */
    private function publish(int $userid): void {
        global $DB;
        $draft = $this->draft();
        if (!$draft) {
            return;
        }
        $transaction = $DB->start_delegated_transaction();
        $conditions = ['academicsurveyid' => $this->survey->id(), 'status' => 'published'];
        $DB->set_field('academicsurvey_versions', 'status', 'archived', $conditions);
        $published = ['status' => 'published', 'created_by' => $userid, 'timecreated' => $this->now()];
        $DB->update_record('academicsurvey_versions', ['id' => $draft->id] + $published);
        $DB->set_field('academicsurvey', 'active_version_id', $draft->id, ['id' => $this->survey->id()]);
        (new quotas($this->survey->record))->publish(definition::from_json($draft->schema_json));
        $transaction->allow_commit();
        (new images($this->survey))->delete_unused();
        version_published::create([
            'context' => $this->survey->context,
            'objectid' => $draft->id,
            'userid' => $userid,
        ])->trigger();
    }

    /**
     * Current time.
     *
     * @return int
     */
    private function now(): int {
        return \core\di::get(\core\clock::class)->time();
    }
}
