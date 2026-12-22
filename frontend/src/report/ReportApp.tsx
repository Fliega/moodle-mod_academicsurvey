import {useState} from 'react';
import type {Call} from '../runner/client';
import {createTranslator, StringsContext, type Strings} from '../strings';
import {createReportClient, NO_FILTER, type Filter} from './client';
import {CommentsTab} from './CommentsTab';
import {CrosstabTab} from './CrosstabTab';
import {ExportTab} from './ExportTab';
import {Filters} from './Filters';
import {OverviewTab} from './OverviewTab';
import {useLoaded} from './useLoaded';

export interface ReportAppProps {
    strings: Strings;
    /** ID of the course module. */
    cmid: number;
    /** Calls a service of the plugin. */
    call: Call;
    /** Address of the page that sends files. */
    exportUrl: string;
    sesskey: string;
}

const TABS = ['overview', 'compare', 'comments', 'export'] as const;

export function ReportApp({strings, cmid, call, exportUrl, sesskey}: ReportAppProps) {
    const [t] = useState(() => createTranslator(strings));
    const [client] = useState(() => createReportClient(call, cmid));
    const [filter, setFilter] = useState<Filter>(NO_FILTER);
    const [tab, setTab] = useState<typeof TABS[number]>('overview');
    const [item, setItem] = useState('');
    const [attempts, setAttempts] = useState(0);
    const {data, error, isLoading} = useLoaded(JSON.stringify([filter, attempts]), () => client.overview(filter));

    if (error !== null) {
        return (
            <div className="alert alert-danger" role="alert">
                <p>{t('report:loaderror')} {error}</p>
                <button
                    type="button" className="btn btn-secondary"
                    onClick={() => {
                        setFilter(NO_FILTER);
                        setAttempts(attempts + 1);
                    }}
                >
                    {t('report:reset')}
                </button>
            </div>
        );
    }
    if (!data) {
        return <p role="status">{t('report:loading')}</p>;
    }
    // A comparison is the only thing that surveys without names allow at a time.
    const usesFilter = data.named || tab !== 'compare';
    return (
        <StringsContext value={t}>
            <nav aria-label={t('report:views')} className="as:mb-4">
                <ul className="nav nav-tabs">
                    {TABS.map(name => (
                        <li key={name} className="nav-item">
                            <button
                                type="button" className={`nav-link ${name === tab ? 'active' : ''}`}
                                aria-current={name === tab ? 'page' : undefined} onClick={() => setTab(name)}
                            >
                                {t(`report:tab_${name}`)}
                            </button>
                        </li>
                    ))}
                </ul>
            </nav>
            {data.total > 0 && usesFilter && <Filters filter={filter} named={data.named} menus={data.menus} onChange={setFilter} />}
            <div aria-busy={isLoading} className={isLoading ? 'as:opacity-60' : ''}>
                {tab === 'overview' && (
                    <OverviewTab
                        data={data} isFiltered={Object.values(filter).some(Boolean)}
                        onRead={id => {
                            setItem(id);
                            setTab('comments');
                        }}
                    />
                )}
                {tab === 'compare' && <CrosstabTab overview={data} client={client} filter={data.named ? filter : NO_FILTER} />}
                {tab === 'comments' && <CommentsTab overview={data} client={client} filter={filter} item={item} onItem={setItem} />}
                {tab === 'export' && (
                    <ExportTab overview={data} filter={filter} cmid={cmid} url={exportUrl} sesskey={sesskey} />
                )}
            </div>
        </StringsContext>
    );
}
