/**
 * Saves unfinished answers a short while after they change, one request at a time.
 */

import type {Answers} from '../engine/evaluate';
import {messageOf} from './errors';

export type DraftStatus = 'idle' | 'saving' | 'saved' | 'error';

const DELAY = 3000;
const LONGEST_DELAY = 60000;

const hasNoLogin = (error: unknown): boolean => (error as {errorcode?: string} | null)?.errorcode === 'errorsession';

export class DraftSaver {
    private timer: ReturnType<typeof setTimeout> | null = null;
    private running: Promise<void> | null = null;
    private isStopped = false;
    private delay = DELAY;
    private hasChanges = false;
    private isLoggedOut = false;
    private isWaiting = false;

    /**
     * @param save Saves the current answers.
     * @param onStatus Is told what happens, and why something went wrong.
     */
    constructor(private readonly save: () => Promise<void> | void, private readonly onStatus: (status: DraftStatus, reason: string) => void) {
    }

    /** Whether there are answers that are not saved, or that nobody knows yet whether they are. */
    get isDirty(): boolean {
        return this.hasChanges || this.running !== null;
    }

    /** Note a change. It is saved after the delay, even if more changes follow. */
    changed(): void {
        this.hasChanges = true;
        this.schedule();
    }

    /** Save now, if there is anything to save. */
    async flush(): Promise<void> {
        this.cancel();
        if (this.running) {
            await this.running;
        }
        if (this.isStopped || !this.hasChanges || this.running) {
            return;
        }
        this.cancel();
        if (this.isLoggedOut && document.hidden) {
            this.wait();
            return;
        }
        this.running = this.run();
        await this.running;
    }

    /** Stop saving and wait for a request that is on its way, so it cannot arrive after the answers were submitted. */
    async stop(): Promise<void> {
        this.isStopped = true;
        this.cancel();
        await this.running;
    }

    /**
     * Continue after stop().
     *
     * @param error What went wrong with the request that saving was stopped for, if anything.
     */
    resume(error: unknown = null): void {
        this.isStopped = false;
        this.isLoggedOut = hasNoLogin(error);
        if (this.hasChanges) {
            this.schedule();
        }
    }

    /** Forget changes that no longer have to be saved. */
    discard(): void {
        this.hasChanges = false;
    }

    private async run(): Promise<void> {
        this.hasChanges = false;
        this.onStatus('saving', '');
        try {
            await this.save();
            this.delay = DELAY;
            this.isLoggedOut = false;
            this.onStatus('saved', '');
        } catch (error) {
            this.hasChanges = true;
            this.isLoggedOut = hasNoLogin(error);
            this.delay = Math.min(this.delay * 2, LONGEST_DELAY);
            this.onStatus('error', messageOf(error));
        }
        this.running = null;
        if (this.hasChanges) {
            this.schedule();
        }
    }

    private schedule(): void {
        if (!this.isStopped && this.timer === null && !this.running) {
            this.timer = setTimeout(() => void this.flush(), this.delay);
        }
    }

    /**
     * After the end of the login, a page in the background saves nothing until the person comes back to it.
     *
     * A request with the old session while the person logs in again in another tab would make Moodle start an empty session,
     * and its cookie would replace that of the new login.
     */
    private wait(): void {
        if (!this.isWaiting) {
            this.isWaiting = true;
            document.addEventListener('visibilitychange', () => {
                this.isWaiting = false;
                void this.flush();
            }, {once: true});
        }
    }

    private cancel(): void {
        if (this.timer !== null) {
            clearTimeout(this.timer);
            this.timer = null;
        }
    }
}

export interface DraftKey {
    cmid: number;
    userId: number;
}

export interface BrowserDraft {
    answers: Answers;
    pageId: string;
    duration: number;
}

type Store = Pick<Storage, 'length' | 'key' | 'getItem' | 'setItem' | 'removeItem'>;

const PREFIX = 'mod_academicsurvey/draft/';

/**
 * Drafts of anonymous surveys. They stay in the browser tab and end with it, because others may use the same computer.
 */
export class BrowserDrafts {
    private readonly name: string;

    constructor(private readonly store: Store, {cmid, userId}: DraftKey) {
        this.name = `${PREFIX}${userId}/${cmid}`;
        // Somebody else may have logged in in this tab before.
        const names = Array.from({length: store.length}, (_value, i) => store.key(i));
        for (const name of names) {
            if (name?.startsWith(PREFIX) && !name.startsWith(`${PREFIX}${userId}/`)) {
                store.removeItem(name);
            }
        }
    }

    /** Open the drafts of this tab. Returns null if the browser does not allow to store anything. */
    static open(key: DraftKey): BrowserDrafts | null {
        try {
            return new BrowserDrafts(window.sessionStorage, key);
        } catch {
            return null;
        }
    }

    load(): BrowserDraft | null {
        try {
            const draft = JSON.parse(this.store.getItem(this.name) ?? 'null') as BrowserDraft | null;
            return draft && typeof draft.answers === 'object' ? draft : null;
        } catch {
            return null;
        }
    }

    save(draft: BrowserDraft): void {
        this.store.setItem(this.name, JSON.stringify(draft));
    }

    clear(): void {
        this.store.removeItem(this.name);
    }
}
