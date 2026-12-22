import {useEffect, useRef, useState} from 'react';
import {useStrings} from '../../strings';
import type {Option} from '../../types/schema';
import {OptionText} from './Choice';
import type {InputProps} from './types';

/** Options in the order of preference. People choose one after the other and can move them afterwards. */
export function Ranking(props: InputProps) {
    const {id, question, value, describedBy, fill, onAnswer} = props;
    const t = useStrings();
    const options = question.options ?? [];
    const ranked = (Array.isArray(value) ? value : [])
        .map(key => options.find(option => option.key === key)).filter(option => option !== undefined);
    const open = options.filter(option => !ranked.includes(option));
    const isFull = ranked.length >= (question.validation?.maxSelected ?? options.length);
    const [news, setNews] = useState('');
    // Buttons that can have the focus after a change, the first that can be used gets it.
    const targets = useRef<string[]>([]);
    useEffect(() => {
        const buttons = targets.current.map(name => document.getElementById(`${id}-${name}`) as HTMLButtonElement | null);
        targets.current = [];
        buttons.find(button => button && !button.disabled)?.focus();
    });

    const update = (list: Option[], option: Option, focus: string[]): void => {
        const place = list.indexOf(option) + 1;
        const label = fill(option.label);
        targets.current = focus;
        setNews(place ? t('rank_place', {option: label, place, total: list.length}) : t('rank_removed', label));
        onAnswer(list.length ? list.map(({key}) => key) : null);
    };
    const add = (option: Option): void => {
        const next = open[open.indexOf(option) + 1] ?? open[0];
        update([...ranked, option], option, [...(next && next !== option ? [`add-${next.key}`] : []), `up-${option.key}`, `remove-${option.key}`]);
    };
    const move = (from: number, by: 1 | -1): void => {
        const option = ranked[from]!;
        const names = by > 0 ? ['down', 'up'] : ['up', 'down'];
        update(ranked.toSpliced(from, 1).toSpliced(from + by, 0, option), option, names.map(name => `${name}-${option.key}`));
    };
    const remove = (option: Option): void => update(ranked.filter(other => other !== option), option, [`add-${option.key}`]);

    return (
        <div role="group" aria-labelledby={`${id}-label`} aria-describedby={describedBy} className="as:max-w-2xl">
            {ranked.length > 0 && (
                <ol className="as:m-0 as:mb-3 as:flex as:list-none as:flex-col as:gap-1 as:p-0">
                    {ranked.map((option, i) => {
                        const label = fill(option.label);
                        const button = (name: string, icon: string, onClick: () => void, isDisabled = false) => (
                            <button
                                type="button" id={`${id}-${name}-${option.key}`} disabled={isDisabled} onClick={onClick}
                                aria-label={t(`rank_${name}`, label)} title={t(`rank_${name}`, label)}
                                className="btn btn-link as:inline-flex as:size-9 as:shrink-0 as:items-center as:justify-center as:p-0"
                            >
                                <i className={`fa ${icon}`} aria-hidden="true" />
                            </button>
                        );
                        return (
                            <li key={option.key} className="as:rounded as:border as:border-line as:bg-raised as:px-2 as:py-1">
                                <div className="as:flex as:items-center as:gap-1">
                                    <span className="as:w-8 as:shrink-0 as:font-bold">{i + 1}.</span>
                                    <span className="as:min-w-0 as:grow as:break-words">{label}</span>
                                    {button('up', 'fa-arrow-up', () => move(i, -1), i === 0)}
                                    {button('down', 'fa-arrow-down', () => move(i, 1), i === ranked.length - 1)}
                                    {button('remove', 'fa-xmark fa-times', () => remove(option))}
                                </div>
                                {option.hasTextInput && <OptionText {...props} option={option} />}
                            </li>
                        );
                    })}
                </ol>
            )}
            <div className="as:flex as:flex-col as:items-start as:gap-1">
                {open.map(option => (
                    <button
                        key={option.key} type="button" id={`${id}-add-${option.key}`} disabled={isFull} onClick={() => add(option)}
                        className="btn btn-outline-secondary as:max-w-full as:text-start as:whitespace-normal"
                    >
                        <i className="fa fa-plus as:me-2" aria-hidden="true" />{fill(option.label)}
                    </button>
                ))}
            </div>
            <div role="status" className="visually-hidden sr-only">{news}</div>
        </div>
    );
}
