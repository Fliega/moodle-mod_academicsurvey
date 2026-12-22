import {createContext, useContext} from 'react';

/** Language strings by name, with Moodle's placeholders {$a} and {$a->name}. */
export type Strings = {[name: string]: string};

export type Translate = (name: string, a?: string | number | {[key: string]: string | number}) => string;

export function createTranslator(strings: Strings): Translate {
    return (name, a = '') => (strings[name] ?? name).replace(/\{\$a(?:->([a-z]+))?\}/g, (_match, key?: string) =>
        String(typeof a === 'object' ? a[key ?? ''] ?? '' : a));
}

export const StringsContext = createContext<Translate>(createTranslator({}));

export function useStrings(): Translate {
    return useContext(StringsContext);
}
