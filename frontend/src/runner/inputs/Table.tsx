import type {CSSProperties} from 'react';
import {useStrings} from '../../strings';
import type {Column} from '../../types/schema';
import type {InputProps} from './types';

const MOST_ROWS = 100;
const MOST_COLUMNS = 6;

type Cells = {[column: string]: unknown};

/** Rows that people fill in and add. In a narrow place the cells of a row are below each other, each with its label. */
export function Table({id, question, answers, isWrong, wrongCell, describedBy, fill, onAnswer}: InputProps) {
    const t = useStrings();
    const columns = question.columns ?? [];
    const {minRows = 0, maxRows = MOST_ROWS} = question.validation ?? {};
    // As entered, with rows that are still empty.
    const answer = answers[question.key];
    const entered = Array.isArray(answer) ? answer as Cells[] : [];
    const rows = Array.from({length: Math.max(entered.length, minRows, 1)}, (_value, i) => entered[i] ?? {});
    const setCell = (index: number, column: string, text: string): void =>
        onAnswer(rows.with(index, {...rows[index], [column]: text}));
    const add = (): void => {
        onAnswer([...rows, {}]);
        focusLater(`${id}-${rows.length}-${columns[0]?.key}`);
    };
    const remove = (index: number): void => {
        onAnswer(rows.toSpliced(index, 1));
        focusLater(`${id}-add`);
    };
    const label = (column: Column): string => fill(column.label) + (column.required ? ` (${t('required')})` : '');
    const isWide = columns.length <= MOST_COLUMNS;
    return (
        <div
            role="group" aria-labelledby={`${id}-label`} aria-describedby={describedBy} className="as:@container"
            data-academicsurvey-region="table"
        >
            <div className={isWide ? 'academicsurvey-table' : ''} style={{'--academicsurvey-columns': columns.length} as CSSProperties}>
                <div className="academicsurvey-table-head" aria-hidden="true" hidden={!isWide}>
                    {columns.map(column => <span key={column.key}>{label(column)}</span>)}
                </div>
                {rows.map((row, i) => (
                    <div key={i} role="group" aria-label={t('row', i + 1)} className="academicsurvey-table-row">
                        {columns.map(column => {
                            const cell = row[column.key];
                            const at = `${i}.${column.key}`;
                            return (
                                <div key={column.key} className="as:min-w-0">
                                    <label htmlFor={`${id}-${i}-${column.key}`} className="academicsurvey-table-label">{label(column)}</label>
                                    <Cell
                                        id={`${id}-${i}-${column.key}`} column={column} text={typeof cell === 'string' ? cell : ''} fill={fill}
                                        isWrong={isWrong && wrongCell === at} onChange={text => setCell(i, column.key, text)}
                                    />
                                </div>
                            );
                        })}
                        <button
                            type="button" className="btn btn-link as:inline-flex as:size-9 as:items-center as:justify-center as:p-0"
                            disabled={rows.length <= Math.max(minRows, 1)} aria-label={t('row_remove', i + 1)} title={t('row_remove', i + 1)}
                            onClick={() => remove(i)}
                        >
                            <i className="fa fa-xmark fa-times" aria-hidden="true" />
                        </button>
                    </div>
                ))}
            </div>
            <button
                type="button" id={`${id}-add`} className="btn btn-secondary btn-sm as:mt-2"
                // It stays usable, so the focus is not lost when the last possible row is added.
                aria-disabled={rows.length >= maxRows} onClick={() => rows.length < maxRows && add()}
            >
                <i className="fa fa-plus as:me-1" aria-hidden="true" />{t('row_add')}
            </button>
        </div>
    );
}

interface CellProps {
    id: string;
    column: Column;
    text: string;
    isWrong: boolean;
    fill: (text: string) => string;
    onChange: (text: string) => void;
}

function Cell({id, column, text, isWrong, fill, onChange}: CellProps) {
    const t = useStrings();
    const common = {id, value: text, 'aria-invalid': isWrong, 'aria-required': column.required === true};
    const border = isWrong ? 'as:border-danger' : '';
    if (column.type === 'choice') {
        return (
            <select {...common} className={`form-select as:max-w-full ${border}`} onChange={event => onChange(event.target.value)}>
                <option value="">{t('choose')}</option>
                {(column.options ?? []).map(({key, label}) => <option key={key} value={key}>{fill(label)}</option>)}
            </select>
        );
    }
    return (
        <input
            {...common} type={column.type === 'date' ? 'date' : 'text'} inputMode={column.type === 'number' ? 'decimal' : undefined}
            className={`form-control ${border}`} onChange={event => onChange(event.target.value)}
        />
    );
}

/** Move the focus to an element that only exists after the change. */
function focusLater(id: string): void {
    setTimeout(() => document.getElementById(id)?.focus());
}
