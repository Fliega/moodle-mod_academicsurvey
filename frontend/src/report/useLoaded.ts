import {useEffect, useState} from 'react';
import {messageOf} from '../builder/client';

export interface Loaded<T> {
    /** What was loaded last. It stays while something new is loading. */
    data: T | null;
    error: string | null;
    isLoading: boolean;
}

/** Load something whenever the key changes. Late answers to earlier keys are ignored. */
export function useLoaded<T>(key: string, load: () => Promise<T>): Loaded<T> {
    const [state, setState] = useState<Loaded<T>>({data: null, error: null, isLoading: true});
    useEffect(() => {
        let isCurrent = true;
        setState(({data}) => ({data, error: null, isLoading: true}));
        load().then(
            data => isCurrent && setState({data, error: null, isLoading: false}),
            (error: unknown) => isCurrent && setState({data: null, error: messageOf(error), isLoading: false}),
        );
        return () => {
            isCurrent = false;
        };
        // The key says everything about what is loaded.
    }, [key]);
    return state;
}
