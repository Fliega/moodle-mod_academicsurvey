import {useDraggable} from '@dnd-kit/core';
import {useState} from 'react';
import type {Config, Question, QuestionType, Validation} from '../types/schema';
import {htmlToText, textToHtml} from './content';
import {elementId, useBuilder, useTexts} from './context';
import {
    duplicateQuestion, nextKey, removeQuestion, shiftQuestion, switchType, takenKeys, TYPES, updateQuestion,
} from './edit';
import {Check, IconButton, NumberField, SelectField, TextField} from './fields';
import {FilesEditor, ImageEditor} from './FileEditors';
import {Inspector} from './Inspector';
import {ColumnsEditor, PartsEditor} from './OptionsEditor';

interface QuestionEditorProps {
    question: Question;
    number: number;
    isFirst: boolean;
    isLast: boolean;
    isSelected: boolean;
    /** Whether the details are shown in the card, because there is no space next to it. */
    hasInspector: boolean;
    onSelect: (key: string) => void;
}

/** A question on the canvas. Everything most surveys need can be edited here. */
export function QuestionEditor({question, number, isFirst, isLast, isSelected, hasInspector, onSelect}: QuestionEditorProps) {
    const {survey, data, defaults, problems, change, focus} = useBuilder();
    const t = useTexts();
    const {setNodeRef, setActivatorNodeRef, listeners, isDragging} = useDraggable({id: question.key});
    const {key} = question;
    const isLocked = data.locked.includes(key);
    const own = problems.filter(problem => problem.question === key);
    const update = (part: Partial<Question>, name: string): void =>
        change(old => updateQuestion(old, key, part), elementId(key, name));
    const freshKey = nextKey('q', takenKeys(survey, data.used));
    const shift = (by: 1 | -1): void => {
        change(old => shiftQuestion(old, key, by));
        focus(elementId(key, by > 0 ? 'down' : 'up'));
    };
    return (
        <section
            ref={setNodeRef} aria-label={t('questionnumber', number)} data-academicsurvey-build={key}
            onFocusCapture={() => onSelect(key)} onClick={() => onSelect(key)}
            className={`as:rounded-lg as:border as:bg-surface as:p-3 ${isSelected ? 'as:border-accent as:shadow' : 'as:border-line'} ${isDragging ? 'as:opacity-40' : ''}`}
        >
            <div className="as:mb-2 as:flex as:flex-wrap as:items-center as:gap-1">
                <span
                    ref={setActivatorNodeRef} {...listeners} aria-hidden="true" title={t('drag')}
                    className="as:flex as:size-8 as:cursor-grab as:touch-none as:items-center as:justify-center as:text-muted"
                >
                    <i className="fa fa-grip-vertical fa-ellipsis-v" />
                </span>
                <span className="as:me-1 as:text-muted">{number}.</span>
                <fieldset disabled={isLocked} className="as:min-w-0">
                    <SelectField<QuestionType>
                        label={t('type')} hidesLabel value={question.type} items={TYPES.map(type => ({id: type, name: t(`type_${type}`)}))}
                        onChange={type => {
                            const isRenamed = Object.hasOwn(data.used, key) && data.used[key]!.type !== type;
                            change(old => switchType(old, key, type, freshKey, data.used, defaults));
                            if (isRenamed) {
                                onSelect(freshKey);
                                focus(elementId(freshKey, 'label'));
                            }
                        }}
                    />
                </fieldset>
                <div className="as:ms-auto as:flex">
                    <IconButton id={elementId(key, 'up')} icon="fa-arrow-up" label={t('moveup', number)} disabled={isFirst} onClick={() => shift(-1)} />
                    <IconButton id={elementId(key, 'down')} icon="fa-arrow-down" label={t('movedown', number)} disabled={isLast} onClick={() => shift(1)} />
                    <IconButton
                        icon="fa-copy" label={t('duplicate', number)}
                        onClick={() => {
                            change(old => duplicateQuestion(old, key, freshKey));
                            focus(elementId(freshKey, 'label'));
                        }}
                    />
                    <IconButton
                        icon="fa-trash" label={t('delete', number)} disabled={isLocked}
                        onClick={() => {
                            const page = survey.pages.find(({questions}) => questions.includes(question));
                            change(old => removeQuestion(old, key));
                            focus(elementId(page?.id ?? '', 'add'));
                        }}
                    />
                </div>
            </div>
            {isLocked && <p className="as:mb-2 as:text-sm as:text-muted"><i className="fa fa-lock" aria-hidden="true" /> {t('locked')}</p>}
            <fieldset disabled={isLocked} className="as:min-w-0">
                <TextField
                    id={elementId(key, 'label')} label={t(question.type === 'section_info' ? 'heading' : 'question')} hidesLabel rows={1} maxLength={2000}
                    placeholder={t(question.type === 'section_info' ? 'heading' : 'question')} value={question.label}
                    className="as:font-bold" onChange={label => update({label}, 'label')}
                />
                <div className="as:mt-2">
                    <Body question={question} onChange={update} />
                </div>
                <div className="as:mt-2 as:flex as:flex-wrap as:items-center as:gap-4">
                    {question.type !== 'section_info' && (
                        <Check label={t('required')} checked={question.required === true} onChange={required => update({required}, 'required')} />
                    )}
                    {question.logic?.visibleIf !== undefined && question.logic.visibleIf !== null && (
                        <span className="as:text-sm as:text-muted"><i className="fa fa-code-branch fa-code-fork" aria-hidden="true" /> {t('conditional')}</span>
                    )}
                </div>
            </fieldset>
            {own.length > 0 && (
                <ul className="as:mt-2 as:mb-0 as:list-none as:p-0 as:text-sm as:text-danger">
                    {own.map(({path, code, text}, i) => <li key={`${path}-${code}-${i}`}>{text}</li>)}
                </ul>
            )}
            {hasInspector && <div className="as:mt-3 as:border-t as:border-line as:pt-2"><Inspector question={question} /></div>}
        </section>
    );
}

interface BodyProps {
    question: Question;
    onChange: (part: Partial<Question>, name: string) => void;
}

/** The part that depends on the type. */
function Body({question, onChange}: BodyProps) {
    const t = useTexts();
    const config = question.config ?? {};
    const setConfig = (part: Partial<Config>): void =>
        onChange({config: {...config, ...part}}, `config-${Object.keys(part)[0]}`);
    const scale = (
        <div className="as:flex as:flex-wrap as:gap-3">
            <TextField label={t('lowlabel')} value={config.lowLabel ?? ''} maxLength={255} onChange={text => setConfig({lowLabel: text || undefined})} />
            <TextField label={t('highlabel')} value={config.highLabel ?? ''} maxLength={255} onChange={text => setConfig({highLabel: text || undefined})} />
        </div>
    );
    switch (question.type) {
        case 'single_choice':
        case 'multi_choice':
        case 'ranked_choice':
            return <PartsEditor question={question} list="options" />;
        case 'likert_matrix':
            return (
                <div className="as:grid as:gap-4 as:@xl:grid-cols-2">
                    <div><div className="as:mb-1 as:text-sm as:font-medium">{t('rows')}</div><PartsEditor question={question} list="rows" /></div>
                    <div><div className="as:mb-1 as:text-sm as:font-medium">{t('columns')}</div><PartsEditor question={question} list="options" /></div>
                </div>
            );
        case 'repeating_table':
            return <ColumnsEditor question={question} />;
        case 'hotspot':
            return <ImageEditor question={question} onChange={setConfig} />;
        case 'file_upload':
            return <FilesEditor question={question} onChange={setConfig} />;
        case 'nps':
            return scale;
        case 'slider':
            return (
                <div className="as:flex as:flex-col as:gap-3">
                    <div className="as:flex as:flex-wrap as:gap-3">
                        <NumberField label={t('min')} value={config.min} onChange={min => min !== undefined && setConfig({min})} />
                        <NumberField label={t('max')} value={config.max} onChange={max => max !== undefined && setConfig({max})} />
                        <NumberField label={t('step')} value={config.step} min={0} onChange={step => setConfig({step})} />
                    </div>
                    {scale}
                </div>
            );
        case 'short_text': {
            const settings = question.validation ?? {};
            const formats = ['text', 'email', 'number', 'date'] as const;
            return (
                <SelectField<NonNullable<Validation['format']>>
                    label={t('format')} value={settings.format ?? 'text'} items={formats.map(id => ({id, name: t(`format_${id}`)}))}
                    // Limits of numbers mean nothing for dates, and the other way round.
                    onChange={format => onChange({validation: {format}}, 'format')}
                />
            );
        }
        case 'section_info':
            return <ContentEditor question={question} onChange={onChange} />;
        default:
            return <p className="as:mb-0 as:text-sm as:text-muted">{t('longtext_hint')}</p>;
    }
}

function ContentEditor({question, onChange}: BodyProps) {
    const {isAdvanced} = useBuilder();
    const t = useTexts();
    const [showsHtml, setShowsHtml] = useState(false);
    const html = question.content ?? '';
    const text = htmlToText(html);
    const isHtml = text === null || (isAdvanced && showsHtml);
    return (
        <>
            <TextField
                label={t(isHtml ? 'contenthtml' : 'content')} hint={isHtml ? undefined : t('content_hint')} rows={3} maxLength={50000}
                value={isHtml ? html : text} className={isHtml ? 'as:font-mono as:text-sm' : ''}
                onChange={value => onChange({content: (isHtml ? value : textToHtml(value)) || undefined}, 'content')}
            />
            {isAdvanced && text !== null && (
                <div className="as:mt-2"><Check label={t('showhtml')} checked={showsHtml} onChange={setShowsHtml} /></div>
            )}
        </>
    );
}
