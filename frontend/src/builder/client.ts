/**
 * Typed access to the services for editing questions, see classes/external.
 */

import {readSurveyData, type Call, type LoadResult, type SurveyData, type Upload} from '../runner/client';
import type {Survey} from '../types/schema';
import type {Used} from './edit';
import type {Problem} from './problems';

export interface MenuItem {
    id: string;
    name: string;
}

export interface Status {
    /** Fingerprint of the stored questions. */
    revision: string;
    /** Number of the published version, 0 if there is none. */
    version: number;
    /** Whether there is a draft that is not published. */
    haschanges: boolean;
    problems: Problem[];
    limits: LimitStatus[];
}

/** State of a limit of the published version. */
export interface LimitStatus {
    key: string;
    isfull: boolean;
    /** Responses so far, null if that cannot be shown. */
    taken: number | null;
}

export interface BuilderData extends Status {
    survey: Survey;
    used: Used;
    locked: string[];
    /** What texts and hidden variables can use from the site. */
    fields: MenuItem[];
    urlparams: boolean;
    roles: MenuItem[];
    groups: MenuItem[];
    /** Roles that can get messages about responses. */
    recipients: MenuItem[];
    /** Whether the site sends data to other servers. */
    webhooks: boolean;
    /** Whether responses are stored with names. */
    named: boolean;
    /** Address of the folder with the images. */
    imageurl: string;
    maximagebytes: number;
}

export interface SaveResult extends Status {
    saved: boolean;
    published: boolean;
}

/** Whom a test pretends to be. */
export interface Persona {
    roleid: number;
    groupid: number;
    params: {name: string; value: string}[];
}

export interface BuilderClient {
    load: () => Promise<BuilderData>;
    save: (survey: Survey, revision: string, publish: boolean) => Promise<SaveResult>;
    preview: (survey: Survey, persona: Persona) => Promise<SurveyData>;
    /** Store an image. Returns its name for the settings of a question. */
    uploadImage: (file: File) => Promise<string>;
}

export function createBuilderClient(call: Call, upload: Upload, cmid: number): BuilderClient {
    return {
        load: async() => {
            const result = await call('get_builder_data', {cmid}) as Omit<BuilderData, 'survey' | 'used'> & {survey: string; used: string};
            return {...result, survey: JSON.parse(result.survey), used: JSON.parse(result.used)};
        },
        save: async(survey, revision, publish) =>
            await call('save_version', {cmid, survey: JSON.stringify(survey), revision, publish}) as SaveResult,
        preview: async(survey, persona) =>
            readSurveyData(await call('preview_version', {cmid, survey: JSON.stringify(survey), ...persona}) as LoadResult),
        uploadImage: file => upload({}, file),
    };
}

/** Whether somebody else has saved the questions in the meantime. */
export function isConflict(error: unknown): boolean {
    return error instanceof Object && 'errorcode' in error && error.errorcode === 'error:conflict';
}

export function messageOf(error: unknown): string {
    return error instanceof Object && 'message' in error ? String(error.message) : '';
}
