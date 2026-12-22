import {useStrings} from '../../strings';
import type {Option} from '../../types/schema';
import {groupAttributes, toggle, type InputProps} from './types';

/** One or several options. */
export function Choice(props: InputProps) {
    const {id, question, value, fill, onAnswer} = props;
    const isMultiple = question.type === 'multi_choice';
    if (!isMultiple && question.config?.display === 'dropdown') {
        return <Dropdown {...props} />;
    }
    const isChosen = (key: string): boolean => Array.isArray(value) ? value.includes(key) : value === key;
    return (
        <div {...groupAttributes(props, !isMultiple)}>
            {(question.options ?? []).map(option => (
                <div key={option.key}>
                    <label className="as:mb-0 as:flex as:cursor-pointer as:items-start as:gap-2 as:rounded as:px-2 as:py-1.5 as:hover:bg-raised">
                        <input
                            type={isMultiple ? 'checkbox' : 'radio'} name={id} checked={isChosen(option.key)}
                            className="as:m-0 as:mt-1 as:size-4 as:shrink-0 as:accent-accent"
                            onChange={() => onAnswer(isMultiple ? toggle(value, option.key) : option.key)}
                        />
                        <span className="as:min-w-0 as:break-words">{fill(option.label)}</span>
                    </label>
                    {option.hasTextInput && isChosen(option.key) && <OptionText {...props} option={option} />}
                </div>
            ))}
        </div>
    );
}

function Dropdown(props: InputProps) {
    const {id, question, value, isWrong, describedBy, fill, onAnswer} = props;
    const t = useStrings();
    const chosen = (question.options ?? []).find(({key}) => key === value);
    return (
        <>
            <select
                id={`${id}-input`} className="form-select as:max-w-full" value={chosen?.key ?? ''}
                aria-describedby={describedBy} aria-invalid={isWrong} aria-required={question.required}
                onChange={event => onAnswer(event.target.value || null)}
            >
                <option value="">{t('choose')}</option>
                {(question.options ?? []).map(({key, label}) => <option key={key} value={key}>{fill(label)}</option>)}
            </select>
            {chosen?.hasTextInput && <OptionText {...props} option={chosen} />}
        </>
    );
}

/** Text that belongs to an option such as "Other". */
export function OptionText({question, answers, fill, onAnswer, option}: InputProps & {option: Option}) {
    const t = useStrings();
    const name = `${question.key}:${option.key}`;
    const text = answers[name];
    return (
        <input
            type="text" className="form-control as:my-1 as:ms-8 as:w-auto as:max-w-full" maxLength={1000}
            aria-label={t('optiontext', fill(option.label))} value={typeof text === 'string' ? text : ''}
            onChange={event => onAnswer(event.target.value, name)}
        />
    );
}
