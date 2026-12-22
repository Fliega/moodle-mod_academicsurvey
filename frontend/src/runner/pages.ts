import type {Evaluation} from '../engine/evaluate';
import type {Page, Survey} from '../types/schema';

/**
 * Position of the current page among the visible ones. If answers have hidden it, the last visible page before it counts.
 */
export function findPage(survey: Survey, visible: Page[], pageId: string): number {
    const position = survey.pages.findIndex(page => page.id === pageId);
    const before = new Set(survey.pages.slice(0, position + 1));
    return Math.max(0, visible.findLastIndex(page => before.has(page)));
}

/** Key of the first question on a page that has an error. */
export function firstError(page: Page, evaluation: Evaluation): string | null {
    const shown = page.questions.filter(({key}) => evaluation.questions.includes(key));
    return shown.find(({key}) => evaluation.errors[key])?.key ?? null;
}
