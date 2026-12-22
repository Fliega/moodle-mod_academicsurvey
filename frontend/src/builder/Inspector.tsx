import {useId, useState} from 'react';
import type {Question, Validation} from '../types/schema';
import {elementId, useBuilder, useTexts} from './context';
import {updateQuestion} from './edit';
import {Check, NumberField, Section, SelectField, TextField} from './fields';
import {KeyField} from './KeyField';
import {namesBefore} from './names';
import {CodesEditor} from './OptionsEditor';
import {RuleEditor} from './RuleEditor';

const TABS = ['general', 'logic', 'codes'] as const;
type Tab = typeof TABS[number];
const MEGABYTE = 1024 * 1024;

/** Details of a question that most surveys do not need. */
export function Inspector({question}: {question: Question}) {
    const {survey, data, change} = useBuilder();
    const t = useTexts();
    const id = useId();
    const [chosen, setChosen] = useState<Tab>('general');
    const tabs = TABS.filter(name => name !== 'codes' || question.options);
    const tab = tabs.includes(chosen) ? chosen : 'general';
    const move = (by: number): void => {
        const next = tabs[(tabs.indexOf(tab) + by + tabs.length) % tabs.length]!;
        setChosen(next);
        document.getElementById(`${id}-${next}`)?.focus();
    };
    return (
        <section aria-label={t('inspector')} data-academicsurvey-region="inspector">
            <div
                role="tablist" aria-label={t('inspector')} className="as:mb-3 as:flex as:gap-1 as:border-b as:border-line"
                onKeyDown={event => {
                    if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
                        event.preventDefault();
                        move(event.key === 'ArrowRight' ? 1 : -1);
                    }
                }}
            >
                {tabs.map(name => (
                    <button
                        key={name} type="button" role="tab" id={`${id}-${name}`} aria-selected={name === tab}
                        aria-controls={`${id}-panel`} tabIndex={name === tab ? 0 : -1} onClick={() => setChosen(name)}
                        className={`as:cursor-pointer as:border-0 as:border-b-2 as:border-solid as:bg-transparent as:px-3 as:py-2 as:text-ink ${name === tab ? 'as:border-accent as:font-bold' : 'as:border-transparent'}`}
                    >
                        {t(`tab_${name}`)}
                    </button>
                ))}
            </div>
            <div role="tabpanel" id={`${id}-panel`} aria-labelledby={`${id}-${tab}`}>
                <fieldset disabled={data.locked.includes(question.key)} className="as:flex as:min-w-0 as:flex-col as:gap-3">
                    <legend className="visually-hidden sr-only">{t(`tab_${tab}`)}</legend>
                    {tab === 'general' && <General key={question.key} question={question} />}
                    {tab === 'logic' && (
                        <Section title={t('visibleif')}>
                            <RuleEditor
                                rule={question.logic?.visibleIf} names={namesBefore(survey, {question: question.key})}
                                onChange={visibleIf => change(
                                    old => updateQuestion(old, question.key, {logic: visibleIf === undefined ? undefined : {visibleIf}}),
                                    elementId(question.key, 'rule'),
                                )}
                            />
                        </Section>
                    )}
                    {tab === 'codes' && <CodesEditor question={question} />}
                </fieldset>
            </div>
        </section>
    );
}

function General({question}: {question: Question}) {
    const {survey, data, change} = useBuilder();
    const t = useTexts();
    const update = (part: Partial<Question>, name: string): void =>
        change(old => updateQuestion(old, question.key, part), elementId(question.key, name));
    const placeholders = [
        ...data.fields,
        ...namesBefore(survey, {question: question.key}).filter(({kind}) => kind !== 'any').map(({name, label}) => ({id: name, name: label})),
    ];
    return (
        <>
            {question.type !== 'section_info' && (
                <TextField
                    label={t('helptext')} value={question.helpText ?? ''} rows={2} maxLength={5000}
                    onChange={helpText => update({helpText: helpText || undefined}, 'help')}
                />
            )}
            <SelectField
                label={t('placeholder')} hint={t('placeholder_hint')} value="" className="as:w-full"
                items={[{id: '', name: t('choose')}, ...placeholders]}
                onChange={name => name && update({label: `${question.label.trimEnd()} {{${name}}}`.trimStart()}, 'placeholder')}
            />
            <Limits question={question} onChange={update} />
            <KeyField value={question.key} />
        </>
    );
}

interface LimitsProps {
    question: Question;
    onChange: (part: Partial<Question>, name: string) => void;
}

/** What an answer has to look like. */
function Limits({question, onChange}: LimitsProps) {
    const t = useTexts();
    const settings = question.validation ?? {};
    const update = (part: Partial<Validation>): void =>
        onChange({validation: {...settings, ...part}}, `validation-${Object.keys(part)[0]}`);
    const range = (
        min: 'minSelected' | 'minLength' | 'minWords' | 'minRows' | 'minPoints',
        max: 'maxSelected' | 'maxLength' | 'maxWords' | 'maxRows' | 'maxPoints',
        limit: number,
    ) => (
        <div className="as:flex as:flex-wrap as:gap-3">
            <NumberField label={t(min.toLowerCase())} isWhole min={0} max={limit} value={settings[min]} onChange={value => update({[min]: value})} />
            <NumberField label={t(max.toLowerCase())} isWhole min={1} max={limit} value={settings[max]} onChange={value => update({[max]: value})} />
        </div>
    );
    switch (question.type) {
        case 'multi_choice':
        case 'ranked_choice':
            return range('minSelected', 'maxSelected', 200);
        case 'repeating_table':
            return range('minRows', 'maxRows', 100);
        case 'hotspot':
            return range('minPoints', 'maxPoints', 20);
        case 'file_upload': {
            const {maxBytes} = question.config ?? {};
            return (
                <NumberField
                    label={t('maxsize')} min={0.1} value={maxBytes && Math.round(maxBytes / MEGABYTE * 10) / 10}
                    onChange={size => onChange({config: {...question.config, maxBytes: size && Math.round(size * MEGABYTE)}}, 'maxsize')}
                />
            );
        }
        case 'long_text':
            return <>{range('minLength', 'maxLength', 50000)}{range('minWords', 'maxWords', 10000)}</>;
        case 'single_choice':
            return (
                <Check
                    label={t('dropdown')} checked={question.config?.display === 'dropdown'}
                    onChange={checked => onChange({config: {display: checked ? 'dropdown' : 'radio'}}, 'display')}
                />
            );
        case 'likert_matrix':
            return (
                <Check
                    label={t('multiple')} checked={question.config?.multiple === true}
                    onChange={multiple => onChange({config: {multiple}}, 'multiple')}
                />
            );
        case 'short_text': {
            const hasLimits = settings.format === 'number' || settings.format === 'date';
            return (
                <>
                    {hasLimits && (
                        <div className="as:flex as:flex-wrap as:gap-3">
                            <TextField label={t('min')} value={settings.min ?? ''} maxLength={20} onChange={min => update({min: min || undefined})} />
                            <TextField label={t('max')} value={settings.max ?? ''} maxLength={20} onChange={max => update({max: max || undefined})} />
                        </div>
                    )}
                    {hasLimits && settings.format === 'date' && <p className="as:mb-0 as:text-sm as:text-muted">{t('date_hint')}</p>}
                    {!hasLimits && range('minLength', 'maxLength', 1000)}
                    {!hasLimits && (
                        <>
                            <TextField
                                label={t('inputplaceholder')} value={question.config?.placeholder ?? ''} maxLength={255}
                                onChange={placeholder => onChange({config: {placeholder: placeholder || undefined}}, 'inputplaceholder')}
                            />
                            <TextField label={t('mask')} hint={t('mask_hint')} value={settings.mask ?? ''} maxLength={50} onChange={mask => update({mask: mask || undefined})} />
                            <TextField
                                label={t('pattern')} hint={t('pattern_hint')} value={settings.pattern ?? ''} maxLength={200}
                                onChange={pattern => update({pattern: pattern || undefined})}
                            />
                            {settings.pattern && (
                                <TextField
                                    label={t('patternmessage')} value={settings.patternMessage ?? ''} maxLength={255}
                                    onChange={patternMessage => update({patternMessage: patternMessage || undefined})}
                                />
                            )}
                        </>
                    )}
                </>
            );
        }
        default:
            return null;
    }
}
