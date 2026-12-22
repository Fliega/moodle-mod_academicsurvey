import type {Rule} from '../types/schema';
import {useTexts} from './context';
import {IconButton, JsonField, NumberField, SelectField, TextField} from './fields';
import type {Name} from './names';
import {createCondition, needsValue, OPERATORS, toConditions, toRule, type Condition, type Conditions} from './rules';

interface RuleEditorProps {
    rule: Rule | undefined;
    /** What the conditions can use. */
    names: Name[];
    onChange: (rule: Rule | undefined) => void;
    /** Names of the texts for no condition, and in front of the choice between all and any. */
    always?: string;
    matches?: string;
}

/** Edits a condition, by default for when something is shown. */
export function RuleEditor({rule, names, onChange, always = 'rulealways', matches = 'rulematch'}: RuleEditorProps) {
    const t = useTexts();
    const conditions = toConditions(rule);
    if (!conditions) {
        return (
            <>
                <JsonField
                    label={t('rulejson')} hint={t('rulejson_hint')} error={t('jsonerror')} value={rule ?? null}
                    onChange={value => onChange(value ?? undefined)}
                />
                <button type="button" className="btn btn-secondary btn-sm as:self-start" onClick={() => onChange(undefined)}>
                    {t('ruleremove')}
                </button>
            </>
        );
    }
    const {match, list} = conditions;
    const update = (next: Partial<Conditions>): void => onChange(toRule({match, list, ...next}));
    const [first] = names;
    if (!first && list.length === 0) {
        return <p className="as:mb-0 as:text-muted">{t('rulenonames')}</p>;
    }
    return (
        <>
            {list.length === 0 && <p className="as:mb-0 as:text-muted">{t(always)}</p>}
            {list.length > 1 && (
                <SelectField
                    label={t(matches)} value={match} onChange={value => update({match: value})}
                    items={[{id: 'and', name: t('rulematch_and')}, {id: 'or', name: t('rulematch_or')}]}
                />
            )}
            {list.map((condition, i) => (
                <ConditionEditor
                    key={i} condition={condition} names={names} number={i + 1}
                    onChange={value => update({list: list.with(i, value)})}
                    onRemove={() => update({list: list.filter((_condition, other) => other !== i)})}
                />
            ))}
            {first && (
                <button
                    type="button" className="btn btn-secondary btn-sm as:self-start"
                    onClick={() => update({list: [...list, createCondition(names.at(-1) ?? first)]})}
                >
                    {t('ruleadd')}
                </button>
            )}
        </>
    );
}

interface ConditionEditorProps {
    condition: Condition;
    names: Name[];
    number: number;
    onChange: (condition: Condition) => void;
    onRemove: () => void;
}

function ConditionEditor({condition, names, number, onChange, onRemove}: ConditionEditorProps) {
    const t = useTexts();
    const source = names.find(({name}) => name === condition.name);
    const operators = source ? OPERATORS[source.kind] : [condition.operator];
    return (
        <div role="group" aria-label={t('rulecondition', number)} className="as:rounded as:border as:border-line as:p-2">
            <div className="as:flex as:items-start as:gap-1">
                <div className="as:min-w-0 as:grow">
                    <SelectField
                        label={t('rulequestion')} hidesLabel value={condition.name} className="as:w-full"
                        items={names.map(({name, label}) => ({id: name, name: label}))}
                        onChange={name => {
                            const next = names.find(item => item.name === name);
                            if (next) {
                                onChange(createCondition(next));
                            }
                        }}
                    />
                </div>
                <IconButton icon="fa-xmark fa-times" label={t('ruledelete', number)} onClick={onRemove} />
            </div>
            <div className="as:mt-2 as:flex as:flex-wrap as:gap-2">
                <SelectField
                    label={t('ruleoperator')} hidesLabel value={condition.operator}
                    items={operators.map(operator => ({id: operator, name: t(`operator_${operator}`)}))}
                    onChange={operator => onChange({...condition, operator})}
                />
                {needsValue(condition.operator) && <ValueEditor condition={condition} source={source} onChange={onChange} />}
            </div>
        </div>
    );
}

function ValueEditor({condition, source, onChange}: Pick<ConditionEditorProps, 'condition' | 'onChange'> & {source: Name | undefined}) {
    const t = useTexts();
    const common = {label: t('rulevalue'), hidesLabel: true};
    if (source?.options) {
        return (
            <SelectField
                {...common} value={String(condition.value)} items={source.options.map(({key, label}) => ({id: key, name: label}))}
                onChange={value => onChange({...condition, value})}
            />
        );
    }
    if (source?.kind === 'number') {
        return (
            <NumberField
                {...common} value={Number(condition.value)}
                onChange={value => onChange({...condition, value: value ?? 0})}
            />
        );
    }
    return <TextField {...common} value={String(condition.value)} maxLength={1000} onChange={value => onChange({...condition, value})} />;
}
