import {useId} from 'react';
import {SelectField} from '../builder/fields';
import {useStrings} from '../strings';
import {NO_FILTER, type Filter, type MenuItem, type Overview} from './client';
import {changeFilter, formatDate, isFiltered, isReversed, parseDate} from './values';

interface Props {
    filter: Filter;
    /** Whether the survey stores names. */
    named: boolean;
    menus: Overview['menus'];
    onChange: (filter: Filter) => void;
}

export function Filters({filter, named, menus, onChange}: Props) {
    const t = useStrings();
    const change = (part: Partial<Filter>): void => {
        const next = changeFilter(filter, part, named);
        // A period that ends before it starts moves its other end.
        onChange(isReversed(next) ? {...next, from: part.until ?? next.from, until: part.from ?? next.until} : next);
    };
    const withAll = (items: MenuItem[]): MenuItem[] => [{id: '0', name: t('report:all')}, ...items];
    const periods = menus.periods.map(({from, until, name}) => ({id: `${from}-${until}`, name}));
    return (
        <fieldset className="as:mb-4 as:min-w-0">
            <legend className="visually-hidden sr-only">{t('report:filter')}</legend>
            <div className="as:flex as:flex-wrap as:items-end as:gap-3">
                <SelectField
                    label={t('report:quality')} value={filter.quality} onChange={quality => change({quality})}
                    items={[
                        {id: '', name: t('report:all')}, {id: 'good', name: t('report:quality_good')},
                        {id: 'flagged', name: t('report:quality_flagged')},
                    ]}
                />
                {menus.groups.length > 0 && (
                    <SelectField
                        label={t('report:group')} value={String(filter.group)} items={withAll(menus.groups)}
                        onChange={id => change({group: Number(id)})}
                    />
                )}
                {menus.cohorts.length > 0 && (
                    <SelectField
                        label={t('report:cohort')} value={String(filter.cohort)} items={withAll(menus.cohorts)}
                        onChange={id => change({cohort: Number(id)})}
                    />
                )}
                {named
                    ? (
                        <>
                            <DateField label={t('report:from')} value={filter.from} onChange={from => change({from})} />
                            <DateField label={t('report:until')} value={filter.until} onChange={until => change({until})} />
                        </>
                    )
                    : periods.length > 1 && (
                        <SelectField
                            label={t('report:period')} value={`${filter.from}-${filter.until}`}
                            items={[{id: '0-0', name: t('report:all')}, ...periods]}
                            onChange={id => {
                                const [from = 0, until = 0] = id.split('-').map(Number);
                                change({from, until});
                            }}
                        />
                    )}
                {isFiltered(filter) && (
                    <button type="button" className="btn btn-link" onClick={() => onChange(NO_FILTER)}>{t('report:reset')}</button>
                )}
            </div>
            {!named && <p className="as:mt-2 as:mb-0 as:text-sm as:text-muted">{t('report:onefilter')}</p>}
        </fieldset>
    );
}

function DateField({label, value, onChange}: {label: string; value: number; onChange: (value: number) => void}) {
    const id = useId();
    return (
        <div>
            <label htmlFor={id} className="as:mb-1 as:block as:text-sm as:font-medium">{label}</label>
            <input
                id={id} type="date" className="form-control" value={formatDate(value)}
                onChange={event => onChange(parseDate(event.target.value))}
            />
        </div>
    );
}
