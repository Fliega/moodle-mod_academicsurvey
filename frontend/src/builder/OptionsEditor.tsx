import type {Option, Question, Row} from '../types/schema';
import {elementId, useBuilder, useTexts} from './context';
import {moveItem, nextPartKey, updateQuestion} from './edit';
import {Check, IconButton, NumberField, TextField} from './fields';

interface PartsProps {
    question: Question;
    list: 'options' | 'rows';
}

/** Options or rows of a question. */
export function PartsEditor({question, list}: PartsProps) {
    const {data, defaults, change, focus} = useBuilder();
    const t = useTexts();
    const parts: (Option | Row)[] = question[list] ?? [];
    const prefix = list === 'options' ? 'option' : 'row';
    const inputId = (part: string): string => elementId(question.key, `${prefix}-${part}`);
    const addId = elementId(question.key, `${prefix}-add`);
    const published = Object.hasOwn(data.used, question.key) ? data.used[question.key]!.parts : [];

    const update = (next: (Option | Row)[], tag?: string): void =>
        change(survey => updateQuestion(survey, question.key, {[list]: next}), tag);
    const setLabel = (index: number, label: string): void =>
        update(parts.with(index, {...parts[index]!, label}), inputId(parts[index]!.key));
    /** Several lines at once, for example from a document, become several options. */
    const insert = (index: number, labels: string[]): void => {
        const next = parts.slice(0, index);
        for (const label of labels) {
            next.push({key: nextPartKey(prefix, [...next, ...parts], published), label: label.slice(0, 1000)});
        }
        update([...next, ...parts.slice(index)]);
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
        <div role="group" aria-label={t(list)}>
            {parts.map((part, i) => (
                <div key={part.key} className="as:mb-1 as:flex as:items-center as:gap-1">
                    <TextField
                        id={inputId(part.key)} label={t(prefix, i + 1)} hidesLabel value={part.label} maxLength={1000}
                        onChange={label => setLabel(i, label)} onPaste={text => paste(i, text)}
                    />
                    <IconButton icon="fa-arrow-up" label={t('partup', i + 1)} disabled={i === 0} onClick={() => update(moveItem(parts, i, -1))} />
                    <IconButton
                        icon="fa-arrow-down" label={t('partdown', i + 1)} disabled={i === parts.length - 1}
                        onClick={() => update(moveItem(parts, i, 1))}
                    />
                    <IconButton
                        icon="fa-xmark fa-times" label={t('partdelete', i + 1)}
                        onClick={() => {
                            update(parts.filter(other => other !== part));
                            focus(addId);
                        }}
                    />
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

/** Numbers of options for reports, and which ones ask for a text. */
export function CodesEditor({question}: {question: Question}) {
    const {change} = useBuilder();
    const t = useTexts();
    const options = question.options ?? [];
    const update = (index: number, option: Partial<Option>): void =>
        change(survey => updateQuestion(survey, question.key, {options: options.with(index, {...options[index]!, ...option})}),
            elementId(question.key, `code-${index}`));
    return (
        <>
            <p className="as:mb-0 as:text-sm as:text-muted">{t('codes_hint')}</p>
            {options.map((option, i) => (
                <div key={option.key} role="group" aria-label={option.label} className="as:border-t as:border-line as:pt-2">
                    <div className="as:mb-1 as:font-medium as:break-words">{option.label}</div>
                    <div className="as:flex as:flex-wrap as:items-center as:gap-3">
                        <NumberField label={t('code')} value={option.code} onChange={code => update(i, {code})} />
                        {question.type !== 'likert_matrix' && (
                            <Check
                                label={t('hastext')} checked={option.hasTextInput === true}
                                onChange={checked => update(i, {hasTextInput: checked || undefined})}
                            />
                        )}
                    </div>
                </div>
            ))}
            <button
                type="button" className="btn btn-secondary btn-sm as:self-start"
                onClick={() => change(survey =>
                    updateQuestion(survey, question.key, {options: options.map((option, i) => ({...option, code: i + 1}))}))}
            >
                {t('codesfill')}
            </button>
        </>
    );
}
