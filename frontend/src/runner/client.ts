/**
 * Typed access to the services of the plugin, see classes/external.
 */

import type {AnswerError} from '../engine/answers';
import type {Answers} from '../engine/evaluate';
import type {Survey} from '../types/schema';

export type Call = (name: string, args: object) => Promise<unknown>;

/** Sends a file to upload.php. Returns the name under which the server keeps it. */
export type Upload = (fields: {[name: string]: string}, file: File) => Promise<string>;

/** Where unfinished answers are kept, see classes/local/draft_mode.php. */
export type DraftMode = 'server' | 'browser' | 'none';

export interface SurveyData {
    versionId: number;
    survey: Survey;
    /** Texts for placeholders such as course.fullname. */
    context: {[name: string]: string};
    /** Hidden variables by key. */
    hidden: {[key: string]: string};
    answers: Answers;
    pageId: string;
    /** Seconds the person has spent before. */
    duration: number;
    drafts: DraftMode;
    /** Whether nobody can find out whose answers these are. */
    anonymous: boolean;
    /** Number for the random order of options. */
    seed: number;
}

export interface Progress {
    versionId: number;
    answers: Answers;
    duration: number;
}

export interface Client {
    load: () => Promise<SurveyData>;
    saveDraft: (progress: Progress, pageId: string) => Promise<void>;
    /** Submit the answers. Returns why the server did not accept them, by question, or null if it did. */
    submit: (progress: Progress) => Promise<{[key: string]: AnswerError} | null>;
    /** Send a file for a question. Returns what the answer has to contain for it. */
    upload: (versionId: number, question: string, file: File) => Promise<string>;
}

export interface LoadResult {
    versionid: number;
    survey: string;
    context: string;
    hidden: string;
    answers: string;
    pageid: string;
    duration: number;
    drafts: DraftMode;
    anonymous: boolean;
    seed: number;
}

interface SubmitResult {
    submitted: boolean;
    errors: {question: string; code: string; limit: string | null; at: string | null}[];
}

/** Parameters of the address that a hidden variable can use. The server picks those the survey asks for. */
export function readParams(search: string): {name: string; value: string}[] {
    return [...new URLSearchParams(search)]
        .filter(([name]) => /^[a-z][a-z0-9_]{0,63}$/.test(name))
        .slice(0, 50)
        .map(([name, value]) => ({name, value: Array.from(value).slice(0, 255).join('')}));
}

export function readSurveyData(result: LoadResult): SurveyData {
    return {
        versionId: result.versionid,
        survey: JSON.parse(result.survey) as Survey,
        context: JSON.parse(result.context),
        hidden: JSON.parse(result.hidden),
        answers: JSON.parse(result.answers),
        pageId: result.pageid,
        duration: result.duration,
        drafts: result.drafts,
        anonymous: result.anonymous,
        seed: result.seed,
    };
}

export function createClient(call: Call, upload: Upload, cmid: number, editing: boolean, search: string): Client {
    const params = readParams(search);
    const describe = ({versionId, answers, duration}: Progress) => ({
        cmid, versionid: versionId, answers: JSON.stringify(answers), duration: Math.round(duration), params,
    });
    return {
        load: async() => {
            return readSurveyData(await call('get_bootstrap_data', {cmid, editing, params}) as LoadResult);
        },
        saveDraft: async(progress, pageId) => {
            await call('save_draft', {...describe(progress), pageid: pageId});
        },
        submit: async progress => {
            const result = await call('submit_response', {...describe(progress), editing}) as SubmitResult;
            return result.submitted ? null : Object.fromEntries(result.errors.map(({question, code, limit, at}) =>
                [question, {code, limit: limit ?? undefined, at: at ?? undefined}]));
        },
        upload: (versionId, question, file) =>
            upload({question, versionid: String(versionId), editing: editing ? '1' : '0'}, file),
    };
}
