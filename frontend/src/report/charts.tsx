/** Charts as tables: every number can be read, and a bar or a tint shows its size. */

import type {CSSProperties, ReactNode} from 'react';
import {useStrings} from '../strings';
import type {Item} from './client';
import {Scroller} from './Scroller';
import {formatNumber, percent} from './values';

interface BarRow {
    key: string;
    label: string;
    count: number;
    /** More columns. */
    extra?: ReactNode[];
}

interface BarsProps {
    caption: string;
    heading: string;
    rows: BarRow[];
    /** Number of people that is 100 percent. */
    total: number;
    /** Headings of the additional columns. */
    extra?: string[];
}

export function Bars({caption, heading, rows, total, extra = []}: BarsProps) {
    const t = useStrings();
    return (
        <Scroller label={caption}>
            <table className="academicsurvey-chart">
                <caption className="visually-hidden sr-only">{caption}</caption>
                <thead>
                    <tr>
                        <th scope="col">{heading}</th>
                        <td />
                        <th scope="col" className="academicsurvey-figure">{t('report:share')}</th>
                        <th scope="col" className="academicsurvey-figure">{t('report:people')}</th>
                        {extra.map(name => <th key={name} scope="col" className="academicsurvey-figure">{name}</th>)}
                    </tr>
                </thead>
                <tbody>
                    {rows.map(row => (
                        <tr key={row.key}>
                            <th scope="row">{row.label}</th>
                            <td className="academicsurvey-bar" aria-hidden="true">
                                <div style={{width: `${total ? row.count * 100 / total : 0}%`}} />
                            </td>
                            <td className="academicsurvey-figure">{percent(row.count, total)}%</td>
                            <td className="academicsurvey-figure">{row.count}</td>
                            {row.extra?.map((value, i) => <td key={i} className="academicsurvey-figure">{value}</td>)}
                        </tr>
                    ))}
                </tbody>
            </table>
        </Scroller>
    );
}

/** A cell with a share. The tint stays light enough for the text on it. */
export function ShareCell({count, total}: {count: number; total: number}) {
    const share = percent(count, total);
    return (
        <td className="academicsurvey-share" style={{'--academicsurvey-tint': `${share * 0.4}%`} as CSSProperties}>
            {share}% <small className="as:text-ink">({count})</small>
        </td>
    );
}

/** All rows of a matrix. */
export function Matrix({caption, items}: {caption: string; items: Item[]}) {
    const t = useStrings();
    const options = items.find(item => item.options)?.options ?? [];
    return (
        <Scroller label={caption}>
            <table className="table table-sm as:mb-0">
                <caption className="visually-hidden sr-only">{caption}</caption>
                <thead>
                    <tr>
                        <td />
                        {options.map(({key, label}) => <th key={key} scope="col" className="academicsurvey-figure">{label}</th>)}
                        <th scope="col" className="academicsurvey-figure">{t('report:people')}</th>
                    </tr>
                </thead>
                <tbody>
                    {items.map(({id, label, hidden, answered = 0, options: results}) => (
                        <tr key={id}>
                            <th scope="row" className="as:font-normal">{label}</th>
                            {results
                                ? results.map(({key, count}) => <ShareCell key={key} count={count} total={answered} />)
                                : <td colSpan={options.length} className="as:text-muted">
                                    {t(hidden ? 'report:few' : 'report:noanswers')}
                                </td>}
                            <td className="academicsurvey-figure">{hidden ? '' : answered}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </Scroller>
    );
}

/** Net Promoter Score with its three groups. */
export function Score({item, score}: {item: Item; score: string}) {
    const t = useStrings();
    const {answered = 0} = item;
    const groups = (['promoters', 'passives', 'detractors'] as const).map(name => ({name, count: item[name] ?? 0}));
    return (
        <div className="as:mb-3">
            <p className="as:mb-2">{t('report:score')}: <strong className="as:text-xl">{score}</strong></p>
            <div className="academicsurvey-parts" aria-hidden="true">
                {groups.filter(({count}) => count > 0).map(({name, count}) => (
                    <div key={name} className={`academicsurvey-${name}`} style={{flexGrow: count}} />
                ))}
            </div>
            <ul className="list-unstyled as:mt-2 as:mb-0 as:flex as:flex-wrap as:gap-x-4 as:gap-y-1 as:text-sm">
                {groups.map(({name, count}) => (
                    <li key={name} className="as:flex as:items-center as:gap-2">
                        <span className={`academicsurvey-key academicsurvey-${name}`} aria-hidden="true" />
                        {t(`report:${name}`)}: {percent(count, answered)}%
                    </li>
                ))}
            </ul>
        </div>
    );
}

/** Points that people have set on an image. */
export function Points({image, alt, points}: {image: string; alt: string; points: [number, number][]}) {
    return (
        <div className="as:relative as:inline-block as:max-w-full">
            <img src={image} alt={alt} className="as:block as:max-w-full" />
            {points.map(([x, y], i) => (
                <span key={i} className="academicsurvey-spot" style={{left: `${x}%`, top: `${y}%`}} aria-hidden="true" />
            ))}
        </div>
    );
}

export function Figures({figures}: {figures: {label: string; value: number | undefined}[]}) {
    return (
        <dl className="as:mb-3 as:flex as:flex-wrap as:gap-x-6 as:gap-y-1">
            {figures.map(({label, value}) => value === undefined ? null : (
                <div key={label} className="as:flex as:gap-2">
                    <dt className="as:font-normal as:text-muted">{label}</dt>
                    <dd className="as:mb-0 as:font-bold">{formatNumber(value)}</dd>
                </div>
            ))}
        </dl>
    );
}
