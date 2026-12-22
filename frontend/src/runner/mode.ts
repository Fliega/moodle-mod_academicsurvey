/**
 * Remembers in the browser whether a person likes to see one question at a time.
 */

import type {Settings} from '../types/schema';
import type {Mode} from './steps';

const NAME = 'mod_academicsurvey/mode';

/** How to show a survey: as its settings say, or as the person has chosen if the survey allows that. */
export function readMode({renderMode = 'classic', allowModeSwitch}: Settings): Mode {
    if (!allowModeSwitch) {
        return renderMode;
    }
    try {
        const chosen = window.localStorage.getItem(NAME);
        return chosen === 'classic' || chosen === 'conversational' ? chosen : renderMode;
    } catch {
        return renderMode;
    }
}

export function writeMode(mode: Mode): void {
    try {
        window.localStorage.setItem(NAME, mode);
    } catch {
        // The choice only lasts until the page is left then.
    }
}
