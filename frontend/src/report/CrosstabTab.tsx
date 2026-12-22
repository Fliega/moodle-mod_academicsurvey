import {useState} from 'react';
import {SelectField} from '../builder/fields';
import {useStrings} from '../strings';
import {ShareCell} from './charts';
import {Scroller} from './Scroller';
import type {Crosstab, Filter, Overview, ReportClient} from './client';
import {useLoaded} from './useLoaded';
import {canCompare, canSplit, formatNumber, formatScore, itemMenu} from './values';

interface Props {
    overview: Overview;
    client: ReportClient;
    filter: Filter;
}

export function CrosstabTab({overview, client, filter}: Props) {
    const t = useStrings();
    const {questions, menus} = overview;
    const items = itemMenu(questions, canCompare);
    const splits = [
        ...menus.groups.length > 0 ? [{id: 'user.group', name: t('report:groups')}] : [],
        ...menus.cohorts.length > 0 ? [{id: 'user.cohort', name: t('report:cohorts')}] : [],
        ...itemMenu(questions, canSplit),
    ];
    const [item, setItem] = useState(items[0]?.id ?? '');
    const [split, setSplit] = useState(splits.find(({id}) => id !== items[0]?.id)?.id ?? '');
    if (overview.total === 0) {
        return <p className="alert alert-info">{t('report:empty')}</p>;
    }
    if (item === '' || split === '') {
        return <p className="alert alert-info">{t('report:nocompare')}</p>;
    }
    return (
        <>
            <div className="as:mb-4 as:flex as:flex-wrap as:items-end as:gap-3">
                <SelectField label={t('report:compare')} value={item} items={items} onChange={setItem} />
                <SelectField label={t('report:by')} value={split} items={splits} onChange={setSplit} />
            </div>
            {item === split
                ? <p className="alert alert-info">{t('report:samequestion')}</p>
                : <Result client={client} filter={filter} item={item} split={split} />}
        </>
    );
}

function Result({client, filter, item, split}: {client: ReportClient; filter: Filter; item: string; split: string}) {
    const t = useStrings();
    const {data, error, isLoading} = useLoaded(
        JSON.stringify([filter, item, split]),
        () => client.crosstab(filter, item, split),
    );
    if (error !== null) {
        return <p className="alert alert-danger" role="alert">{t('report:loaderror')} {error}</p>;
    }
    if (!data) {
        return <p role="status">{t('report:loading')}</p>;
    }
    if (data.status !== 'ready') {
        return (
            <p className="alert alert-info">
                {data.status === 'few' ? t('report:fewfiltered', data.limit) : t('report:noanswers')}
            </p>
        );
    }
    const isAnyHidden = [...data.groups, ...data.rows].some(({hidden}) => hidden);
    return (
        <div aria-busy={isLoading}>
            <Table data={data} />
            {isAnyHidden && <p className="as:mt-2 as:text-sm as:text-muted">{t('report:hidden_note', data.limit)}</p>}
        </div>
    );
}

function Table({data}: {data: Crosstab}) {
    const t = useStrings();
    const {kind, groups, rows, answered, mean} = data;
    const format = (value: number): string => kind === 'score' ? formatScore(value) : formatNumber(value);
    return (
        <Scroller label={t('report:tab_compare')}>
            <table className="table table-sm as:mb-0">
                <caption className="visually-hidden sr-only">{t('report:tab_compare')}</caption>
                <thead>
                    <tr>
                        <td />
                        <th scope="col" className="academicsurvey-figure">{t('report:everybody')}</th>
                        {groups.map(({key, label}) => <th key={key} scope="col" className="academicsurvey-figure">{label}</th>)}
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <th scope="row">{t('report:people')}</th>
                        <td className="academicsurvey-figure">{answered}</td>
                        {groups.map(group => group.hidden
                            ? <Hidden key={group.key} />
                            : <td key={group.key} className="academicsurvey-figure">{group.answered}</td>)}
                    </tr>
                    {mean !== null && (
                        <tr>
                            <th scope="row">{t(kind === 'score' ? 'report:score' : 'report:mean')}</th>
                            <td className="academicsurvey-figure">{format(mean)}</td>
                            {groups.map(group => group.hidden
                                ? <Hidden key={group.key} />
                                : <td key={group.key} className="academicsurvey-figure">
                                    {group.mean === null ? '' : format(group.mean)}
                                </td>)}
                        </tr>
                    )}
                    {rows.map(row => (
                        <tr key={row.key}>
                            <th scope="row" className="as:font-normal">{row.label}</th>
                            {row.answered === null ? <Hidden /> : <ShareCell count={row.answered} total={answered} />}
                            {row.cells.map((count, i) => count === null
                                ? <Hidden key={groups[i]?.key ?? i} />
                                : <ShareCell key={groups[i]?.key ?? i} count={count} total={groups[i]?.answered ?? 0} />)}
                        </tr>
                    ))}
                </tbody>
            </table>
        </Scroller>
    );
}

function Hidden() {
    const t = useStrings();
    return <td className="academicsurvey-figure as:text-muted">{t('report:hidden')}</td>;
}
