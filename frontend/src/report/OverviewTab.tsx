import type {ReactNode} from 'react';
import {useStrings} from '../strings';
import {Bars, Figures, Matrix, Points, Score} from './charts';
import type {Item, Overview, QuestionResult} from './client';
import {canRead, formatNumber, formatScore, percent} from './values';

interface Props {
    data: Overview;
    isFiltered: boolean;
    /** Show the texts of an item. */
    onRead: (item: string) => void;
}

export function OverviewTab({data, isFiltered, onRead}: Props) {
    const t = useStrings();
    const {status, total, limit, turnout, responses, duration, flags} = data;
    if (status === 'empty') {
        return <p className="alert alert-info">{t('report:empty')}</p>;
    }
    const minutes = Math.floor((duration ?? 0) / 60);
    const seconds = Math.round((duration ?? 0) % 60);
    return (
        <>
            <dl className="as:mb-4 as:grid as:grid-cols-[repeat(auto-fit,minmax(11rem,1fr))] as:gap-3">
                <Tile label={t('report:responses')} value={String(responses ?? total)} />
                {turnout.invited > 0 && (
                    <Tile
                        label={t('report:turnout')} value={`${percent(turnout.answered, turnout.invited)}%`}
                        note={t('report:turnout_note', turnout)}
                    />
                )}
                {duration !== null && <Tile label={t('report:duration')} value={t('report:duration_value', {minutes, seconds})} />}
                {flags && <Tile label={t('report:speeders')} value={String(flags.speeder)} note={t('report:speeders_note')} />}
                {flags && (
                    <Tile
                        label={t('report:straightliners')} value={String(flags.straightliner)}
                        note={t('report:straightliners_note')}
                    />
                )}
            </dl>
            {status === 'few'
                ? <p className="alert alert-info">{t(isFiltered ? 'report:fewfiltered' : 'report:fewresponses', limit)}</p>
                : data.questions.map(question => <Question key={question.key} question={question} onRead={onRead} />)}
        </>
    );
}

function Tile({label, value, note}: {label: string; value: string; note?: string}) {
    return (
        <div className="as:rounded-md as:border as:border-solid as:border-line as:p-3">
            <dt className="as:text-sm as:font-normal as:text-muted">{label}</dt>
            <dd className="as:mb-0">
                <span className="as:block as:text-2xl as:font-semibold">{value}</span>
                {note && <span className="as:text-sm as:text-muted">{note}</span>}
            </dd>
        </div>
    );
}

function Question({question, onRead}: {question: QuestionResult; onRead: (item: string) => void}) {
    const t = useStrings();
    const {key, label, type, removed, items} = question;
    const note = [type === '' && t('report:variable'), removed && t('report:removed')].filter(Boolean).join(' ');
    return (
        <section
            className="as:mb-4 as:rounded-md as:border as:border-solid as:border-line as:p-4" data-academicsurvey-result={key}
            aria-labelledby={`academicsurvey-result-${key}`}
        >
            <h3 id={`academicsurvey-result-${key}`} className="as:mb-1 as:text-lg as:font-bold">{label}</h3>
            {note && <p className="as:mb-2 as:text-sm as:text-muted">{note}</p>}
            {type === 'likert_matrix'
                ? <Matrix caption={label} items={items} />
                : items.map(item => <Result key={item.id} item={item} question={question} onRead={onRead} />)}
        </section>
    );
}

function Result({item, question, onRead}: {item: Item; question: QuestionResult; onRead: (item: string) => void}) {
    const t = useStrings();
    const {answered = 0, hidden, scope, label} = item;
    // The text of an option that nobody has written needs no line of its own.
    if (scope === 'optiontext' && !hidden && answered === 0) {
        return null;
    }
    const isPart = scope === 'column' || scope === 'optiontext';
    return (
        <div className={isPart ? 'as:mt-3' : ''}>
            {isPart && (
                <h4 className="as:mb-1 as:text-base as:font-bold">
                    {scope === 'optiontext' ? t('report:optiontext', label) : label}
                </h4>
            )}
            {hidden
                ? <p className="as:mb-0 as:text-muted">{t('report:few')}</p>
                : (
                    <>
                        <p className="as:mb-2 as:text-sm as:text-muted">{t('report:answered', answered)}</p>
                        {answered > 0 && <Content item={item} question={question} />}
                        {answered > 0 && canRead(item) && (
                            <button type="button" className="btn btn-secondary btn-sm" onClick={() => onRead(item.id)}>
                                {t(item.kind === 'files' ? 'report:showfiles' : 'report:showcomments')}
                                <span className="visually-hidden sr-only">: {label}</span>
                            </button>
                        )}
                    </>
                )}
        </div>
    );
}

function Content({item, question}: {item: Item; question: QuestionResult}): ReactNode {
    const t = useStrings();
    const {answered = 0, label} = item;
    switch (item.kind) {
        case 'choice':
            return <Bars caption={label} heading={t('report:answer')} rows={item.options ?? []} total={answered} />;
        case 'score':
            return (
                <>
                    <Score item={item} score={formatScore(item.score ?? 0)} />
                    <Bars
                        caption={label} heading={t('report:answer')} total={answered}
                        rows={(item.counts ?? []).map((count, i) => ({key: String(i), label: String(i), count}))}
                    />
                </>
            );
        case 'number':
            return (
                <>
                    <Figures
                        figures={[
                            {label: t('report:mean'), value: item.mean}, {label: t('report:median'), value: item.median},
                            {label: t('report:min'), value: item.min}, {label: t('report:max'), value: item.max},
                        ]}
                    />
                    <Bars
                        caption={label} heading={t('report:answer')}
                        total={(item.bars ?? []).reduce((sum, {count}) => sum + count, 0)}
                        rows={(item.bars ?? []).map(({from, to, count}) => ({
                            key: String(from), count,
                            label: from === to ? formatNumber(from) : `${formatNumber(from)} \u2013 ${formatNumber(to)}`,
                        }))}
                    />
                </>
            );
        case 'ranking':
            return (
                <Bars
                    caption={label} heading={t('report:answer')} total={answered} extra={[t('report:first'), t('report:place')]}
                    rows={(item.options ?? []).map(({key, label: name, count, first = 0, mean}) => ({
                        key, label: name, count, extra: [first, typeof mean === 'number' ? formatNumber(mean) : ''],
                    }))}
                />
            );
        case 'points':
            return question.image
                ? <Points image={question.image} alt={question.imagealt ?? ''} points={item.points ?? []} />
                : null;
        default:
            return null;
    }
}
