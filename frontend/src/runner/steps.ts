/**
 * What is on the screen at once: a whole page, or a single question in the conversational mode.
 */

import type {Evaluation} from '../engine/evaluate';
import type {Page, Question, Survey} from '../types/schema';

export type Mode = 'classic' | 'conversational';

export interface Step {
    page: Page;
    /** Questions that are shown, at least one. */
    questions: Question[];
}

/** Where a person is. Without a question it is the start of the page. */
export interface Place {
    page: string;
    question: string | null;
}

export function stepsOf(survey: Survey, evaluation: Evaluation, mode: Mode): Step[] {
    return survey.pages.filter(({id}) => evaluation.pages.includes(id)).flatMap((page): Step[] => {
        const questions = page.questions.filter(({key}) => evaluation.questions.includes(key));
        return mode === 'classic' ? [{page, questions}] : questions.map(question => ({page, questions: [question]}));
    });
}

/** Position of the current step. If answers have hidden it, the last one before it counts. */
export function findStep(survey: Survey, steps: Step[], place: Place): number {
    if (place.question !== null) {
        const keys = survey.pages.flatMap(page => page.questions).map(({key}) => key);
        const position = keys.indexOf(place.question);
        return Math.max(0, steps.findLastIndex(({questions}) => keys.indexOf(questions[0]!.key) <= position));
    }
    const first = steps.findIndex(({page}) => page.id === place.page);
    if (first >= 0) {
        return first;
    }
    const before = new Set(survey.pages.slice(0, survey.pages.findIndex(({id}) => id === place.page) + 1));
    return Math.max(0, steps.findLastIndex(({page}) => before.has(page)));
}

/** Where to continue on a page: after the last question that has an answer. */
export function resume(steps: Step[], evaluation: Evaluation, page: string): Place {
    const onPage = steps.filter(step => step.page.id === page).flatMap(({questions}) => questions);
    const answered = onPage.findLastIndex(({key}) => evaluation.answers[key] !== undefined);
    return {page, question: answered < 0 ? null : (onPage[answered + 1] ?? onPage[answered]!).key};
}

/** Key of the first question in a step that has an error. */
export function firstError({questions}: Step, evaluation: Evaluation): string | null {
    return questions.find(({key}) => evaluation.errors[key])?.key ?? null;
}
