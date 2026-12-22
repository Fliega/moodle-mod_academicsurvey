import type {CSSProperties} from 'react';
import type {Value} from '../../engine/values';
import {own} from '../../engine/values';
import {toggle, type InputProps} from './types';

const MOST_COLUMNS = 8;

/**
 * Rows with the same options. In a wide place it looks like a table, otherwise the options of a row are below each other. For
 * screen readers it is a group of radio buttons or checkboxes for each row in both cases.
 */
export function Matrix({id, question, value, describedBy, fill, onAnswer}: InputProps) {
    const options = question.options ?? [];
    const isMultiple = question.config?.multiple === true;
    const rows = typeof value === 'object' && value !== null && !Array.isArray(value) ? value : {};
    const change = (row: string, answer: Value): void => {
        const {[row]: _old, ...others} = rows;
        const result = answer === null ? others : {...others, [row]: answer};
        onAnswer(Object.keys(result).length ? result : null);
    };
    const isWide = options.length <= MOST_COLUMNS;
    return (
        <div role="group" aria-labelledby={`${id}-label`} aria-describedby={describedBy} className="as:@container">
            <div className={isWide ? 'academicsurvey-matrix' : ''} style={{'--academicsurvey-columns': options.length} as CSSProperties}>
                <div className="academicsurvey-matrix-head" aria-hidden="true" hidden={!isWide}>
                    <span />
                    {options.map(({key, label}) => <span key={key}>{fill(label)}</span>)}
                </div>
                {(question.rows ?? []).map(row => {
                    const chosen = own(rows, row.key) ?? null;
                    return (
                        <div
                            key={row.key} role={isMultiple ? 'group' : 'radiogroup'} aria-labelledby={`${id}-row-${row.key}`}
                            className="academicsurvey-matrix-row"
                        >
                            <span id={`${id}-row-${row.key}`} className="as:block as:font-medium as:break-words">{fill(row.label)}</span>
                            {options.map(option => (
                                <label key={option.key} className="academicsurvey-matrix-cell">
                                    <input
                                        type={isMultiple ? 'checkbox' : 'radio'} name={`${id}-${row.key}`}
                                        className="as:m-0 as:size-4 as:shrink-0 as:accent-accent"
                                        checked={Array.isArray(chosen) ? chosen.includes(option.key) : chosen === option.key}
                                        onChange={() => change(row.key, isMultiple ? toggle(chosen, option.key) : option.key)}
                                    />
                                    <span className="academicsurvey-matrix-label">{fill(option.label)}</span>
                                </label>
                            ))}
                        </div>
                    );
                })}
            </div>
        </div>
    );
}
