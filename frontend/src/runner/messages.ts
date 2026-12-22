import type {AnswerError} from '../engine/answers';
import type {Translate} from '../strings';
import type {Question, QuestionType} from '../types/schema';

/** What there can be too few or too many of. Without an entry it is options. */
const ENTRIES: {[type in QuestionType]?: string} = {repeating_table: 'rows', hotspot: 'points', file_upload: 'files'};

/** Explain why an answer cannot be submitted. */
export function describeError(error: AnswerError, question: Question, t: Translate): string {
    const {format, patternMessage} = question.validation ?? {};
    if (error.code === 'pattern' && patternMessage) {
        return patternMessage;
    }
    if (error.at !== undefined) {
        const [row, key] = error.at.split('.') as [string, string];
        const column = question.columns?.find(item => item.key === key);
        const {at: _at, ...inner} = error;
        const reason = describeError(inner, {...question, validation: {format: column?.type === 'choice' ? 'text' : column?.type}}, t);
        return t('error_cell', {row: Number(row) + 1, column: column?.label ?? key, reason});
    }
    const entries = ENTRIES[question.type];
    if (entries && (error.code === 'toofew' || error.code === 'toomany')) {
        return t(`error_${error.code}_${entries}`, error.limit);
    }
    const isDate = format === 'date' && (error.code === 'toosmall' || error.code === 'toolarge');
    return t(`error_${error.code}`, isDate ? describeDate(String(error.limit)) : error.limit);
}

/** Explain how many options can be chosen, or return an empty text if any number can. */
export function describeSelection(question: Question, t: Translate): string {
    const {minSelected = 0, maxSelected} = question.validation ?? {};
    const max = maxSelected !== undefined && maxSelected < (question.options ?? []).length ? maxSelected : undefined;
    if (minSelected > 1 && max !== undefined) {
        return t('selectrange', {min: minSelected, max});
    }
    if (minSelected > 1) {
        return t('selectmin', minSelected);
    }
    return max === undefined ? '' : t('selectmax', max);
}

/** Explain how many points can be set on an image. */
export function describePoints({validation}: Question, t: Translate): string {
    const {minPoints = 0, maxPoints = 1} = validation ?? {};
    if (maxPoints === 1) {
        return t('point_one');
    }
    return minPoints > 1 ? t('point_range', {min: minPoints, max: maxPoints}) : t('point_many', maxPoints);
}

function describeDate(date: string): string {
    const language = typeof document === 'undefined' ? 'en' : document.documentElement.lang || 'en';
    return new Date(`${date}T00:00:00`).toLocaleDateString(language, {dateStyle: 'long'});
}
