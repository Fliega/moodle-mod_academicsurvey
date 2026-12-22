import type {ReactNode} from 'react';
import type {Column, Option, Question} from '../types/schema';
import {elementId, useBuilder, useTexts} from './context';
import {moveItem, nextPartKey, switchColumn, updateQuestion, withOptions} from './edit';
import {Check, IconButton, NumberField, SelectField, TextField} from './fields';

type Part = {key: string; label: string};

interface PartListProps<T extends Part> {
    /** Name of the list for screen readers. */
    label: string;
    prefix: 'option' | 'row' | 'column';
    /** Start of the IDs of the elements. */
    id: string;
    parts: T[];
    /** Keys that are taken, because they were published. */
    published: string[];
    create: (part: Part) => T;
    onChange: (parts: T[], tag?: string) => void;
    /** More settings below an entry. */
    detail?: (part: T, index: number) => ReactNode;
}

/** Entries with a text that can be added, moved and deleted. */
function PartList<T extends Part>({label: name, prefix, id, parts, published, create, onChange, detail}: PartListProps<T>) {
    const {defaults, focus} = useBuilder();
    const t = useTexts();
    const inputId = (part: string): string => `${id}-${part}`;
    const addId = `${id}-add`;

    /** Several lines at once, for example from a document, become several entries. */
    const insert = (index: number, labels: string[]): void => {
        const next = parts.slice(0, index);
        for (const label of labels) {
            next.push(create({key: nextPartKey(prefix, [...next, ...parts], published), label: label.slice(0, 1000)}));
        }
        onChange([...next, ...parts.slice(index)]);
        focus(inputId(next.at(-1)!.key));
    };
    const paste = (index: number, text: string): boolean => {
        const lines = text.split(/\r?\n/).map(line => line.trim()).filter(line => line !== '');
        if (lines.length < 2) {
            return false;
        }
        insert(index + 1, lines);
        return true;
    };

    return (
        <div role="group" aria-label={name}>
            {parts.map((part, i) => (
                <div key={part.key} className={detail ? 'as:mb-2 as:rounded as:border as:border-line as:p-2' : 'as:mb-1'}>
                    <div className="as:flex as:items-center as:gap-1">
                        <TextField
                            id={inputId(part.key)} label={t(prefix, i + 1)} hidesLabel value={part.label} maxLength={1000}
                            onChange={label => onChange(parts.with(i, {...part, label}), inputId(part.key))} onPaste={text => paste(i, text)}
                        />
                        <IconButton icon="fa-arrow-up" label={t('partup', i + 1)} disabled={i === 0} onClick={() => onChange(moveItem(parts, i, -1))} />
                        <IconButton
                            icon="fa-arrow-down" label={t('partdown', i + 1)} disabled={i === parts.length - 1}
                            onClick={() => onChange(moveItem(parts, i, 1))}
                        />
                        <IconButton
                            icon="fa-xmark fa-times" label={t('partdelete', i + 1)}
                            onClick={() => {
                                onChange(parts.filter(other => other !== part));
                                focus(addId);
                            }}
                        />
                    </div>
                    {detail?.(part, i)}
                </div>
            ))}
            <button
                type="button" id={addId} className="btn btn-link btn-sm as:px-0"
                onClick={() => insert(parts.length, [defaults[prefix](parts.length + 1)])}
            >
                <i className="fa fa-plus as:me-1" aria-hidden="true" />{t(`${prefix}add`)}
            </button>
        </div>
    );
}

/** Keys of the parts of a question that were published. */
function usePublished(question: Question): string[] {
    const {data} = useBuilder();
    return Object.hasOwn(data.used, question.key) ? data.used[question.key]!.parts : [];
}

/** Options or rows of a question. */
export function PartsEditor({question, list}: {question: Question; list: 'options' | 'rows'}) {
    const {change} = useBuilder();
    const t = useTexts();
    const prefix = list === 'options' ? 'option' : 'row';
    return (
        <PartList<Part>
            label={t(list)} prefix={prefix} id={elementId(question.key, prefix)} parts={question[list] ?? []}
            published={usePublished(question)} create={part => part}
            onChange={(parts, tag) => change(
                survey => updateQuestion(survey, question.key, list === 'options' ? withOptions(question, parts) : {rows: parts}), tag,
            )}
        />
    );
}

const COLUMN_TYPES = ['text', 'number', 'date', 'choice'] as const satisfies readonly Column['type'][];

/** Columns of a table, with the options of those where people choose. */
export function ColumnsEditor({question}: {question: Question}) {
    const {defaults, change} = useBuilder();
    const t = useTexts();
    const published = usePublished(question);
    const columns = question.columns ?? [];
    const update = (next: Column[], tag?: string): void =>
        change(survey => updateQuestion(survey, question.key, {columns: next}), tag);
    return (
        <PartList<Column>
            label={t('columns')} prefix="column" id={elementId(question.key, 'column')} parts={columns} published={published}
            create={part => ({...part, type: 'text'})} onChange={update}
            detail={(column, i) => (
                <div className="as:mt-2 as:flex as:flex-col as:gap-2">
                    <div className="as:flex as:flex-wrap as:items-end as:gap-3">
                        <SelectField<Column['type']>
                            label={t('format')} value={column.type} items={COLUMN_TYPES.map(id => ({id, name: t(`format_${id}`)}))}
                            onChange={type => update(switchColumn(columns, i, type, published, defaults))}
                        />
                        <Check
                            label={t('required')} checked={column.required === true}
                            onChange={required => update(columns.with(i, {...column, required: required || undefined}))}
                        />
                    </div>
                    {column.type === 'choice' && (
                        <PartList<Option>
                            label={t('options')} prefix="option" id={elementId(question.key, `column-${column.key}-option`)}
                            parts={column.options ?? []} published={published} create={part => part}
                            onChange={(options, tag) => update(columns.with(i, {...column, options}), tag)}
                        />
                    )}
                </div>
            )}
        />
    );
}

/** Order of the options, their numbers for reports, and which ones ask for a text. */
export function CodesEditor({question}: {question: Question}) {
    const {change} = useBuilder();
    const t = useTexts();
    const options = question.options ?? [];
    const isMatrix = question.type === 'likert_matrix';
    const anchored = question.anchorLastOptions ?? [];
    const updateAll = (part: Partial<Question>): void => change(survey => updateQuestion(survey, question.key, part));
    const update = (index: number, option: Partial<Option>): void =>
        change(survey => updateQuestion(survey, question.key, {options: options.with(index, {...options[index]!, ...option})}),
            elementId(question.key, `code-${index}`));
    const anchor = (key: string, isAnchored: boolean): void => {
        const keys = isAnchored ? [...anchored, key] : anchored.filter(other => other !== key);
        updateAll({anchorLastOptions: keys.length ? keys : undefined});
    };
    return (
        <>
            {!isMatrix && (
                <Check
                    label={t('random')} hint={t('random_hint')} checked={question.randomizeOptions === true}
                    onChange={checked => updateAll({randomizeOptions: checked || undefined, ...(!checked && {anchorLastOptions: undefined})})}
                />
            )}
            <p className="as:mb-0 as:text-sm as:text-muted">{t('codes_hint')}</p>
            {options.map((option, i) => (
                <div key={option.key} role="group" aria-label={option.label} className="as:border-t as:border-line as:pt-2">
                    <div className="as:mb-1 as:font-medium as:break-words">{option.label}</div>
                    <div className="as:flex as:flex-wrap as:items-center as:gap-3">
                        <NumberField label={t('code')} value={option.code} onChange={code => update(i, {code})} />
                        {!isMatrix && (
                            <Check
                                label={t('hastext')} checked={option.hasTextInput === true}
                                onChange={checked => update(i, {hasTextInput: checked || undefined})}
                            />
                        )}
                        {question.randomizeOptions && (
                            <Check
                                label={t('anchored')} checked={anchored.includes(option.key)}
                                onChange={checked => anchor(option.key, checked)}
                            />
                        )}
                    </div>
                </div>
            ))}
            <button
                type="button" className="btn btn-secondary btn-sm as:self-start"
                onClick={() => updateAll({options: options.map((option, i) => ({...option, code: i + 1}))})}
            >
                {t('codesfill')}
            </button>
        </>
    );
}
