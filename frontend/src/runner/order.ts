/**
 * Random order of options.
 *
 * It only changes what people see. The order follows from the number of the person and the key of the question, so it stays the
 * same when a page is loaded again.
 */

import type {Option, Question} from '../types/schema';

export function orderOptions({key, options = [], randomizeOptions, anchorLastOptions = []}: Question, seed: number): Option[] {
    if (!randomizeOptions) {
        return options;
    }
    const last = options.filter(option => anchorLastOptions.includes(option.key));
    const others = options.filter(option => !last.includes(option));
    const random = generator(`${seed}:${key}`);
    for (let i = others.length - 1; i > 0; i--) {
        const j = Math.floor(random() * (i + 1));
        [others[i], others[j]] = [others[j]!, others[i]!];
    }
    return [...others, ...last];
}

/** Numbers from 0 to 1 that follow from a text: FNV-1a for the start, then Mulberry32. */
function generator(text: string): () => number {
    let state = 0x811c9dc5;
    for (const character of text) {
        state = Math.imul(state ^ character.codePointAt(0)!, 0x01000193);
    }
    return () => {
        state = (state + 0x6d2b79f5) | 0;
        let mixed = Math.imul(state ^ (state >>> 15), 1 | state);
        mixed = (mixed + Math.imul(mixed ^ (mixed >>> 7), 61 | mixed)) ^ mixed;
        return ((mixed ^ (mixed >>> 14)) >>> 0) / 0x100000000;
    };
}
