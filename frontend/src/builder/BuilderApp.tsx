import {useEffect, useState} from 'react';
import type {Call, Upload} from '../runner/client';
import {messageOf} from '../runner/errors';
import {createTranslator, StringsContext, type Strings} from '../strings';
import {Builder} from './Builder';
import {createBuilderClient, type BuilderData} from './client';

export interface BuilderAppProps {
    strings: Strings;
    /** ID of the course module. */
    cmid: number;
    /** What respondents are told about their names. */
    notice: string;
    /** Address of the survey. */
    viewUrl: string;
    /** Calls a service of the plugin. */
    call: Call;
    /** Sends a file to the plugin. */
    upload: Upload;
    /** Tells Moodle's filters about new content. */
    onContent: (node: HTMLElement) => void;
}

export function BuilderApp({strings, cmid, notice, viewUrl, call, upload, onContent}: BuilderAppProps) {
    const [t] = useState(() => createTranslator(strings));
    const [client] = useState(() => createBuilderClient(call, upload, cmid));
    const [data, setData] = useState<BuilderData | null>(null);
    const [failure, setFailure] = useState<string | null>(null);
    useEffect(() => {
        client.load().then(setData, (error: unknown) => setFailure(messageOf(error)));
    }, [client]);
    if (failure !== null) {
        return <p className="alert alert-danger" role="alert">{t('builder:loaderror')} {failure}</p>;
    }
    if (!data) {
        return <p role="status">{t('loading')}</p>;
    }
    return (
        <StringsContext value={t}>
            <Builder data={data} client={client} notice={notice} viewUrl={viewUrl} onContent={onContent} />
        </StringsContext>
    );
}
