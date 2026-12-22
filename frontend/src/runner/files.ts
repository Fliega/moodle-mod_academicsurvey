/**
 * Rules for files that can be checked before they are sent. The server checks them again.
 */

import type {Translate} from '../strings';
import type {Config} from '../types/schema';

const MEGABYTE = 1024 * 1024;

/** What people can upload, as one line for each rule. */
export function describeFiles({maxFiles = 1, maxBytes, types = []}: Config, t: Translate): string {
    return [
        maxFiles > 1 ? t('files_max', maxFiles) : '',
        maxBytes ? t('files_size', megabytes(maxBytes)) : '',
        types.length ? t('files_types', types.join(', ')) : '',
    ].filter(text => text !== '').join('\n');
}

/** Why a file cannot be uploaded, or null if it can. */
export function checkFile({name, size}: Pick<File, 'name' | 'size'>, {maxBytes, types = []}: Config, t: Translate): string | null {
    if (types.length && !types.some(type => name.toLowerCase().endsWith(type.toLowerCase()))) {
        return t('files_wrongtype', name);
    }
    return maxBytes && size > maxBytes ? t('files_toolarge', {name, max: megabytes(maxBytes)}) : null;
}

function megabytes(bytes: number): string {
    // Never rounded up, because a file of that size would be refused.
    return String(Math.max(0.01, Math.floor(bytes / MEGABYTE * 100) / 100));
}
