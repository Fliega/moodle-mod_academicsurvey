import type {CalculatedField, HiddenVariable, Settings} from '../types/schema';
import {Actions, Limits} from './Automation';
import {elementId, useBuilder, useTexts} from './context';
import {nextKey, takenKeys} from './edit';
import {Check, IconButton, JsonField, Section, SelectField, TextField} from './fields';
import {OPERATIONS, readFormula, writeFormula} from './formulas';
import {KeyField} from './KeyField';
import {EntryProblems} from './EntryProblems';
import {namesForFormula} from './names';

/** Settings that belong to the questions, not to the activity. */
export function SurveySettings() {
    const {survey, isAdvanced, change} = useBuilder();
    const t = useTexts();
    const settings = survey.settings ?? {};
    const update = (part: Partial<Settings>): void => change(old => ({...old, settings: {...old.settings, ...part}}));
    return (
        <details className="as:mb-4 as:rounded-lg as:border as:border-line as:p-3" data-academicsurvey-region="settings">
            <summary className="as:font-bold">{t('settings')}</summary>
            <div className="as:mt-3">
                <Section title={t('answering')}>
                    <SelectField<NonNullable<Settings['renderMode']>>
                        label={t('mode')} value={settings.renderMode ?? 'classic'}
                        items={(['classic', 'conversational'] as const).map(id => ({id, name: t(`mode_${id}`)}))}
                        onChange={renderMode => update({renderMode})}
                    />
                    <Check label={t('modeswitch')} checked={settings.allowModeSwitch === true} onChange={allowModeSwitch => update({allowModeSwitch})} />
                    <Check label={t('showprogress')} checked={settings.showProgressBar !== false} onChange={showProgressBar => update({showProgressBar})} />
                    <Check label={t('savedrafts')} checked={settings.autoSaveDrafts !== false} onChange={autoSaveDrafts => update({autoSaveDrafts})} />
                    <Check label={t('receipt')} checked={settings.sendReceipt === true} onChange={sendReceipt => update({sendReceipt})} />
                </Section>
                {isAdvanced && <Variables />}
                {isAdvanced && <Calculated />}
                {isAdvanced && <Limits />}
                {isAdvanced && <Actions />}
            </div>
        </details>
    );
}

/** Values that are stored with a response without a question. */
function Variables() {
    const {survey, data, change} = useBuilder();
    const t = useTexts();
    const list = survey.hiddenVariables ?? [];
    const update = (index: number, part: Partial<HiddenVariable>): void => change(
        old => ({...old, hiddenVariables: list.with(index, {...list[index]!, ...part})}),
        elementId('variable', `${index}-${Object.keys(part)[0]}`),
    );
    const add = (): void => {
        const key = nextKey('variable', takenKeys(survey, data.used));
        change(old => ({...old, hiddenVariables: [...list, {key, source: 'moodle_context', field: data.fields[0]?.id}]}));
    };
    const sources = [
        ...data.fields.map(({id, name}) => ({id: `field/${id}`, name})),
        ...(data.urlparams ? [{id: 'param', name: t('variable_param')}] : []),
    ];
    return (
        <Section title={t('variables')}>
            <p className="as:mb-0 as:text-sm as:text-muted">{t('variables_hint')}</p>
            {list.map((variable, i) => (
                <div key={i} role="group" aria-label={variable.key} className="as:flex as:flex-col as:gap-2 as:rounded as:border as:border-line as:p-2">
                    <KeyField value={variable.key} />
                    <div className="as:flex as:flex-wrap as:items-end as:gap-2">
                        <SelectField
                            label={t('variable_source')} items={sources}
                            value={variable.source === 'url_param' ? 'param' : `field/${variable.field ?? ''}`}
                            onChange={value => update(i, value === 'param'
                                ? {source: 'url_param', param: variable.param ?? variable.key, field: undefined}
                                : {source: 'moodle_context', field: value.slice('field/'.length), param: undefined})}
                        />
                        {variable.source === 'url_param' && (
                            <TextField
                                label={t('variable_name')} value={variable.param ?? ''} maxLength={64}
                                onChange={param => update(i, {param: param.toLowerCase().replace(/[^a-z0-9_]/g, '').replace(/^[^a-z]+/, '') || undefined})}
                            />
                        )}
                        <TextField
                            label={t('variable_default')} value={variable.default ?? ''} maxLength={255}
                            onChange={value => update(i, {default: value || undefined})}
                        />
                        <IconButton
                            icon="fa-trash" label={t('entrydelete', variable.key)}
                            onClick={() => change(old => ({...old, hiddenVariables: list.filter(other => other !== variable)}))}
                        />
                    </div>
                    <EntryProblems path={`hiddenVariables.${i}`} />
                </div>
            ))}
            <button type="button" className="btn btn-secondary btn-sm as:self-start" onClick={add}>{t('variableadd')}</button>
        </Section>
    );
}

/** Numbers that are worked out from answers. */
function Calculated() {
    const {survey, data, change} = useBuilder();
    const t = useTexts();
    const list = survey.calculatedFields ?? [];
    const add = (): void => {
        const key = nextKey('result', takenKeys(survey, data.used));
        change(old => ({...old, calculatedFields: [...list, {key, formula: writeFormula({operation: 'sum', names: numbers(list.length).slice(0, 1)})}]}));
    };
    const numbers = (index: number): string[] =>
        namesForFormula(survey, index).filter(({kind}) => kind === 'number').map(({name}) => name);
    const canAdd = numbers(list.length).length > 0;
    return (
        <Section title={t('calculated')}>
            <p className="as:mb-0 as:text-sm as:text-muted">{t(canAdd ? 'calculated_hint' : 'calculated_nonumbers')}</p>
            {list.map((field, i) => <CalculatedEditor key={i} field={field} index={i} />)}
            <button type="button" className="btn btn-secondary btn-sm as:self-start" disabled={!canAdd} onClick={add}>{t('calculatedadd')}</button>
        </Section>
    );
}

function CalculatedEditor({field, index}: {field: CalculatedField; index: number}) {
    const {survey, change} = useBuilder();
    const t = useTexts();
    const list = survey.calculatedFields ?? [];
    const formula = readFormula(field.formula);
    const names = namesForFormula(survey, index).filter(({kind}) => kind === 'number');
    const setFormula = (value: CalculatedField['formula']): void =>
        change(old => ({...old, calculatedFields: list.with(index, {...field, formula: value})}), elementId('calculated', String(index)));
    return (
        <div role="group" aria-label={field.key} className="as:flex as:flex-col as:gap-2 as:rounded as:border as:border-line as:p-2">
            <div className="as:flex as:items-start as:justify-between as:gap-2">
                <KeyField value={field.key} />
                <IconButton
                    icon="fa-trash" label={t('entrydelete', field.key)}
                    onClick={() => change(old => ({...old, calculatedFields: list.filter(other => other !== field)}))}
                />
            </div>
            {formula ? (
                <>
                    <SelectField
                        label={t('operation')} value={formula.operation} items={OPERATIONS.map(id => ({id, name: t(`operation_${id}`)}))}
                        onChange={operation => setFormula(writeFormula({...formula, operation}))}
                    />
                    <div role="group" aria-label={t('operands')}>
                        {names.map(({name, label}) => (
                            <Check
                                key={name} label={label} checked={formula.names.includes(name)}
                                onChange={checked => {
                                    const chosen = checked ? [...formula.names, name] : formula.names.filter(other => other !== name);
                                    // A formula needs at least one number.
                                    if (chosen.length > 0) {
                                        setFormula(writeFormula({...formula, names: chosen}));
                                    }
                                }}
                            />
                        ))}
                    </div>
                </>
            ) : (
                <JsonField label={t('formulajson')} hint={t('rulejson_hint')} error={t('jsonerror')} value={field.formula} onChange={setFormula} />
            )}
            <EntryProblems path={`calculatedFields.${index}`} />
        </div>
    );
}
