import type {AnswerError} from '../engine/answers';
import type {Translate} from '../strings';
import type {Question} from '../types/schema';

/** Explain why an answer cannot be submitted. */
export function describeError(error: AnswerError, question: Question, t: Translate): string {
    const {format, patternMessage} = question.validation ?? {};
    if (error.code === 'pattern' && patternMessage) {
        return patternMessage;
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

function describeDate(date: string): string {
    const language = typeof document === 'undefined' ? 'en' : document.documentElement.lang || 'en';
    return new Date(`${date}T00:00:00`).toLocaleDateString(language, {dateStyle: 'long'});
}
