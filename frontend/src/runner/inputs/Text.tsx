import {countCharacters, countWords} from '../../engine/values';
import {useStrings} from '../../strings';
import type {InputProps} from './types';

const TYPES = {text: 'text', email: 'email', number: 'text', date: 'date'} as const;

/** Text on one line. Numbers are texts too, so nothing gets lost while people type. */
export function ShortText({id, question, answers, isWrong, describedBy, fill, onAnswer}: InputProps) {
    const format = question.validation?.format ?? 'text';
    const text = answers[question.key];
    return (
        <input
            id={`${id}-input`} type={TYPES[format]} inputMode={format === 'number' ? 'decimal' : undefined}
            className={`form-control ${format === 'number' || format === 'date' ? 'as:w-auto' : 'as:max-w-xl'}`}
            placeholder={question.config?.placeholder ? fill(question.config.placeholder) : undefined}
            aria-describedby={describedBy} aria-invalid={isWrong} aria-required={question.required}
            value={typeof text === 'string' ? text : ''} onChange={event => onAnswer(event.target.value)}
        />
    );
}

/** Text on several lines. */
export function LongText({id, question, answers, isWrong, describedBy, onAnswer}: InputProps) {
    const t = useStrings();
    const answer = answers[question.key];
    const text = typeof answer === 'string' ? answer : '';
    const {minLength, maxLength, minWords, maxWords} = question.validation ?? {};
    const counters = [
        count(minLength, maxLength, 'characters', countCharacters(text)),
        count(minWords, maxWords, 'words', countWords(text)),
    ].filter(counter => counter !== null);
    return (
        <>
            <textarea
                id={`${id}-input`} rows={4} className="form-control" aria-describedby={describedBy} aria-invalid={isWrong}
                aria-required={question.required} value={text} onChange={event => onAnswer(event.target.value)}
            />
            {counters.length > 0 && (
                <div className="as:mt-1 as:text-sm as:text-muted">{counters.map(([name, a]) => t(name, a)).join(', ')}</div>
            )}
        </>
    );
}

/** Name and values of the text for a counter, or null if the question has no such limit. */
function count(min: number | undefined, max: number | undefined, unit: string, number: number) {
    if (max !== undefined) {
        return [`${unit}of`, {count: number, max}] as const;
    }
    return min === undefined ? null : [unit, number] as const;
}
