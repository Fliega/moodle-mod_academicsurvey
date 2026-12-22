import type {Survey} from '../types/schema';

const MOST_STEPS = 100;
const PAUSE = 1000;

/** Earlier and later states of a survey, for undo and redo. */
export interface History {
    past: Survey[];
    present: Survey;
    future: Survey[];
    /** What was changed last, and when. */
    tag: string;
    time: number;
}

export function startHistory(present: Survey): History {
    return {past: [], present, future: [], tag: '', time: 0};
}

/** Note a change. Changes with the same tag that follow each other quickly are one step, for example while typing a text. */
export function record(history: History, present: Survey, tag = '', time = Date.now()): History {
    if (present === history.present) {
        return history;
    }
    const continues = tag !== '' && tag === history.tag && time - history.time < PAUSE && history.past.length > 0;
    const past = continues ? history.past : [...history.past, history.present].slice(-MOST_STEPS);
    return {past, present, future: [], tag, time};
}

export function undo(history: History): History {
    const present = history.past.at(-1);
    return present
        ? {past: history.past.slice(0, -1), present, future: [history.present, ...history.future], tag: '', time: 0}
        : history;
}

export function redo(history: History): History {
    const [present, ...future] = history.future;
    return present ? {past: [...history.past, history.present], present, future, tag: '', time: 0} : history;
}
