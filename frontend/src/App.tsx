import {useEffect, useState} from 'react';
import {createClient, type Call, type SurveyData, type Upload} from './runner/client';
import {Player} from './runner/Player';
import {createTranslator, StringsContext, type Strings} from './strings';

export interface AppProps {
    strings: Strings;
    /** ID of the course module. */
    cmid: number;
    /** Whether the person changes a submitted response. */
    editing: boolean;
    /** The person, to tell drafts in this browser apart. */
    userId: number;
    /** Where to go after submitting. */
    doneUrl: string;
    /** Calls a service of the plugin. */
    call: Call;
    /** Sends a file to the plugin. */
    upload: Upload;
    /** Tells Moodle's filters about new content, for example for formulas. */
    onContent: (node: HTMLElement) => void;
}

export function App({strings, cmid, editing, userId, doneUrl, call, upload, onContent}: AppProps) {
    const [t] = useState(() => createTranslator(strings));
    const [client] = useState(() => createClient(call, upload, cmid, editing, window.location.search));
    const [data, setData] = useState<SurveyData | null>(null);
    const [failure, setFailure] = useState<string | null>(null);
    const [tries, setTries] = useState(0);

    useEffect(() => {
        let isCurrent = true;
        client.load().then(
            loaded => isCurrent && setData(loaded),
            (error: unknown) => isCurrent && setFailure(error instanceof Object && 'message' in error ? String(error.message) : ''),
        );
        return () => {
            isCurrent = false;
        };
    }, [client, tries]);

    const retry = (): void => {
        setFailure(null);
        setTries(tries + 1);
    };

    if (failure !== null) {
        return (
            <div className="alert alert-danger" role="alert">
                <p>{t('loaderror')} {failure}</p>
                <button type="button" className="btn btn-secondary" onClick={retry}>{t('retry')}</button>
            </div>
        );
    }
    if (!data) {
        return <p role="status">{t('loading')}</p>;
    }
    return (
        <StringsContext value={t}>
            <Player
                data={data} client={client} editing={editing} draftKey={{cmid, userId}} onContent={onContent}
                onDone={() => window.location.assign(doneUrl)}
            />
        </StringsContext>
    );
}
