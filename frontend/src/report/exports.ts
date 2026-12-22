/** What can be downloaded, see classes/local/export. */

import {NO_FILTER, type Filter} from './client';

export const FORMATS = ['xlsx', 'csv', 'pdf'] as const;
export const CONTENTS = ['responses', 'texts', 'questions'] as const;
export const VALUES = ['labels', 'codes', 'both'] as const;

export interface ExportChoice {
    format: typeof FORMATS[number];
    /** Table of a CSV file. The other formats contain everything. */
    content: typeof CONTENTS[number];
    /** How chosen options are written. */
    values: typeof VALUES[number];
}

/** Fields for the server. Tables of surveys without names cannot be filtered, because rows can be divided in any way. */
export function exportFields(choice: ExportChoice, filter: Filter, named: boolean): {[name: string]: string | number} {
    return {...choice, ...(choice.format === 'pdf' || named ? filter : NO_FILTER)};
}
