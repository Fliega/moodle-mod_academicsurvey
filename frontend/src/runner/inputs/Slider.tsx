import {format} from '../../engine/values';
import {useStrings} from '../../strings';
import {ScaleLabels} from './ScaleLabels';
import type {InputProps} from './types';

/**
 * A number on a scale. Until people touch the slider it has no answer, although the browser has to show the handle somewhere.
 */
export function Slider({id, question, value, isWrong, describedBy, fill, onAnswer}: InputProps) {
    const t = useStrings();
    const {min = 0, max = 0, step = 1} = question.config ?? {};
    const isAnswered = typeof value === 'number';
    const middle = min + Math.floor((max - min) / step / 2) * step;
    const text = isAnswered ? format(value) : t('notanswered');
    const take = (input: HTMLInputElement): void => onAnswer(input.valueAsNumber);
    return (
        <div className="as:max-w-2xl">
            <div className="as:flex as:items-center as:gap-3">
                <span className="as:text-muted">{format(min)}</span>
                <input
                    id={`${id}-input`} type="range" min={min} max={max} step={step} value={isAnswered ? value : middle}
                    className={`as:w-full as:accent-accent ${isAnswered ? '' : 'as:opacity-50'}`}
                    aria-valuetext={text} aria-describedby={describedBy} aria-invalid={isWrong}
                    onChange={event => take(event.target)}
                    // The value in the middle is an answer too, but choosing it changes nothing.
                    onClick={event => take(event.currentTarget)}
                    onKeyDown={event => {
                        if (event.key === ' ' || event.key === 'Enter') {
                            event.preventDefault();
                            take(event.currentTarget);
                        }
                    }}
                />
                <span className="as:text-muted">{format(max)}</span>
            </div>
            <ScaleLabels config={question.config} fill={fill} />
            <output htmlFor={`${id}-input`} className={isAnswered ? 'as:block as:font-bold' : 'as:block as:text-muted'}>{text}</output>
        </div>
    );
}
