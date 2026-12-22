/** Typed access to the services for reports, see classes/external/report_service.php. */

import type {Call} from '../runner/client';

export interface Filter {
    quality: '' | 'good' | 'flagged';
    /** Group and cohort, 0 for all. */
    group: number;
    cohort: number;
    /** Start of the first and of the last day in UTC, in seconds. 0 for no limit. */
    from: number;
    until: number;
}

export const NO_FILTER: Filter = {quality: '', group: 0, cohort: 0, from: 0, until: 0};

/** See classes/local/report/item_kind.php. */
export type Kind = 'choice' | 'score' | 'number' | 'ranking' | 'points' | 'text' | 'files';

export interface OptionResult {
    key: string;
    label: string;
    count: number;
    /** Rankings only: how many put it first, and its average place. */
    first?: number;
    mean?: number | null;
}

export interface Bar {
    from: number;
    to: number;
    count: number;
}

/** A question, or a part of one. The results are missing if nobody has answered, or if too few people have. */
export interface Item {
    id: string;
    label: string;
    kind: Kind;
    scope: 'whole' | 'row' | 'column' | 'optiontext' | 'value';
    exclusive: boolean;
    hidden?: boolean;
    answered?: number;
    options?: OptionResult[];
    score?: number;
    counts?: number[];
    promoters?: number;
    passives?: number;
    detractors?: number;
    mean?: number;
    median?: number;
    min?: number;
    max?: number;
    bars?: Bar[];
    points?: [number, number][];
}

export interface QuestionResult {
    key: string;
    label: string;
    /** Type of the question. Empty for hidden variables and calculated fields. */
    type: string;
    /** Whether the current version does not ask it any more. */
    removed: boolean;
    image?: string;
    imagealt?: string;
    items: Item[];
}

export interface MenuItem {
    id: string;
    name: string;
}

export interface Period {
    from: number;
    until: number;
    name: string;
}

export interface Overview {
    status: 'ready' | 'few' | 'empty';
    /** Smallest group that is shown. */
    limit: number;
    /** Whether the survey stores names. */
    named: boolean;
    total: number;
    turnout: {invited: number; answered: number};
    responses: number | null;
    duration: number | null;
    flags: {speeder: number; straightliner: number} | null;
    questions: QuestionResult[];
    menus: {groups: MenuItem[]; cohorts: MenuItem[]; periods: Period[]};
}

export interface Crosstab {
    status: 'ready' | 'few' | 'empty';
    kind: Kind;
    limit: number;
    answered: number;
    /** Average or score of everybody. */
    mean: number | null;
    groups: {key: string; label: string; hidden: boolean; answered: number | null; mean: number | null}[];
    rows: {key: string; label: string; hidden: boolean; answered: number | null; cells: (number | null)[]}[];
}

export interface Comment {
    /** Name of the text for the server. */
    reference: string;
    text: string;
    /** Address of a file. Empty for texts. */
    url: string;
    tags: string[];
}

export interface Tag {
    name: string;
    count: number;
}

export interface Comments {
    status: 'ready' | 'few' | 'empty';
    limit: number;
    pages: number;
    count: number;
    tags: Tag[];
    comments: Comment[];
}

export interface ReportClient {
    overview: (filter: Filter) => Promise<Overview>;
    crosstab: (filter: Filter, item: string, split: string) => Promise<Crosstab>;
    comments: (filter: Filter, item: string, tag: string, page: number) => Promise<Comments>;
    /** Replace the tags of a text. Returns them as they are stored. */
    tag: (item: string, reference: string, tags: string[]) => Promise<string[]>;
}

export function createReportClient(call: Call, cmid: number): ReportClient {
    const get = async(name: string, args: object): Promise<unknown> =>
        JSON.parse((await call(name, {cmid, ...args}) as {report: string}).report);
    return {
        overview: async filter => await get('get_analytics', {filter}) as Overview,
        crosstab: async(filter, item, split) => await get('get_crosstab', {filter, item, split}) as Crosstab,
        comments: async(filter, item, tag, page) => await get('get_comments', {filter, item, tag, page}) as Comments,
        tag: async(item, reference, tags) => (await get('tag_text_response', {item, reference, tags}) as {tags: string[]}).tags,
    };
}
