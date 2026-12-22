import {createContext, useContext} from 'react';
import {useStrings, type Translate} from '../strings';
import type {Survey} from '../types/schema';
import type {BuilderData} from './client';
import type {Defaults} from './edit';
import type {PlacedProblem} from './problems';

/** What all parts of the builder share. */
export interface BuilderContextValue {
    survey: Survey;
    data: BuilderData;
    defaults: Defaults;
    problems: PlacedProblem[];
    isAdvanced: boolean;
    /** Change the survey. Quick changes with the same tag can be undone in one step. */
    change: (edit: (survey: Survey) => Survey, tag?: string) => void;
    /** Store an image. Returns its name for the settings of a question. */
    uploadImage: (file: File) => Promise<string>;
    /** Move the focus to an element once the page shows the change. */
    focus: (id: string) => void;
}

export const BuilderContext = createContext<BuilderContextValue | null>(null);

export function useBuilder(): BuilderContextValue {
    const value = useContext(BuilderContext);
    if (!value) {
        throw new Error('This component only works in the builder.');
    }
    return value;
}

/** Texts of the builder, without the prefix of their names. */
export function useTexts(): Translate {
    const t = useStrings();
    return (name, a) => t(`builder:${name}`, a);
}

/** IDs of elements that belong to a question or a page. */
export function elementId(key: string, part: string): string {
    return `academicsurvey-build-${key}-${part}`;
}
