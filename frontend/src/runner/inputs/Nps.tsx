import {groupAttributes, type InputProps} from './types';
import {ScaleLabels} from './ScaleLabels';

const NUMBERS = Array.from({length: 11}, (_value, i) => i);

/** Numbers from 0 to 10. */
export function Nps(props: InputProps) {
    const {id, question, value, fill, onAnswer} = props;
    return (
        <div className="as:w-fit as:max-w-full">
            <div {...groupAttributes(props, true)} className="as:flex as:flex-wrap as:gap-1">
                {NUMBERS.map(number => (
                    <label key={number} className="academicsurvey-number">
                        <input type="radio" name={id} checked={value === number} onChange={() => onAnswer(number)} />
                        <span>{number}</span>
                    </label>
                ))}
            </div>
            <ScaleLabels config={question.config} fill={fill} />
        </div>
    );
}
