import type {Survey} from '../types/schema';

/** Something that is wrong with the questions, as the server reports it. */
export interface Problem {
    path: string;
    code: string;
    text: string;
    blocksdraft: boolean;
}

/** A problem with the part of the survey it belongs to, which stays right when questions are moved. */
export interface PlacedProblem extends Problem {
    question: string | null;
    page: string | null;
}

export function placeProblems(problems: Problem[], survey: Survey): PlacedProblem[] {
    return problems.map(problem => {
        const [, p, q] = /^pages\.(\d+)(?:\.questions\.(\d+))?/.exec(problem.path) ?? [];
        const page = p === undefined ? undefined : survey.pages[Number(p)];
        const question = q === undefined ? undefined : page?.questions[Number(q)];
        return {...problem, page: page?.id ?? null, question: question?.key ?? null};
    });
}
