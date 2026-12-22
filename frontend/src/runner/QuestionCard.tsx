import {useEffect, useMemo, useRef} from 'react';
import type {AnswerError} from '../engine/answers';
import type {Answers} from '../engine/evaluate';
import type {Value} from '../engine/values';
import {useStrings, type Translate} from '../strings';
import type {Question, QuestionType} from '../types/schema';
import {describeFiles} from './files';
import {Choice} from './inputs/Choice';
import {Files} from './inputs/Files';
import {Hotspot} from './inputs/Hotspot';
import {Matrix} from './inputs/Matrix';
import {Nps} from './inputs/Nps';
import {Ranking} from './inputs/Ranking';
import {Slider} from './inputs/Slider';
import {Table} from './inputs/Table';
import {LongText, ShortText} from './inputs/Text';
import type {InputProps, UploadResult} from './inputs/types';
import {describeError, describePoints, describeSelection} from './messages';
import {orderOptions} from './order';

/** ID of the element that gets the focus when there is a problem with a question. */
export function questionId(key: string): string {
    return `academicsurvey-${key}`;
}

const INPUTS: {[type in Exclude<QuestionType, 'section_info'>]: (props: InputProps) => React.ReactNode} = {
    single_choice: Choice,
    multi_choice: Choice,
    likert_matrix: Matrix,
    nps: Nps,
    slider: Slider,
    short_text: ShortText,
    long_text: LongText,
    ranked_choice: Ranking,
    repeating_table: Table,
    hotspot: Hotspot,
    file_upload: Files,
};

/** Types whose answer cannot be taken back in the input itself. */
const CLEARABLE: QuestionType[] = ['single_choice', 'likert_matrix', 'nps', 'slider'];

interface QuestionCardProps {
    question: Question;
    /** Answers as they were entered. */
    answers: Answers;
    /** The answer that counts. */
    value: Value | undefined;
    error: AnswerError | undefined;
    fill: (text: string, html?: boolean) => string;
    onAnswer: (question: string, name: string, value: unknown) => void;
    onUpload: (question: string, files: File[]) => Promise<UploadResult>;
    onContent: (node: HTMLElement) => void;
    /** Number for the random order of options. */
    seed: number;
    isAnonymous: boolean;
}

/** A question with its text, help and error. */
export function QuestionCard(props: QuestionCardProps) {
    const {question, answers, value, error, fill, onAnswer, onUpload, onContent, seed, isAnonymous} = props;
    const t = useStrings();
    const id = questionId(question.key);
    if (question.type === 'section_info') {
        return <Info question={question} fill={fill} onContent={onContent} />;
    }
    const Input = INPUTS[question.type];
    const help = [question.helpText ? fill(question.helpText) : '', hint(question, isAnonymous, t)].filter(text => text !== '');
    const describedBy = [help.length ? `${id}-help` : '', error ? `${id}-error` : ''].filter(Boolean).join(' ') || undefined;
    const label = (
        <>
            {fill(question.label)}
            {question.required && <span className="as:ms-2 as:text-sm as:font-normal as:text-muted">({t('required')})</span>}
        </>
    );
    const hasOneInput = ['slider', 'short_text', 'long_text', 'file_upload'].includes(question.type) || question.config?.display === 'dropdown';
    const labelClass = 'as:mb-1 as:block as:font-bold as:break-words';
    return (
        <div
            id={id} tabIndex={-1} data-academicsurvey-question={question.key}
            className={`as:mb-4 as:rounded-lg as:border as:bg-surface as:p-4 as:outline-none ${error ? 'as:border-danger' : 'as:border-line'}`}
        >
            {hasOneInput
                ? <label id={`${id}-label`} htmlFor={`${id}-input`} className={labelClass}>{label}</label>
                : <div id={`${id}-label`} className={labelClass}>{label}</div>}
            {help.length > 0 && (
                <div id={`${id}-help`} className="as:mb-2 as:text-sm as:whitespace-pre-line as:text-muted">{help.join('\n')}</div>
            )}
            <Input
                id={id} question={question.options ? {...question, options: orderOptions(question, seed)} : question}
                answers={answers} value={value ?? null} isWrong={error !== undefined} wrongCell={error?.at}
                describedBy={describedBy} fill={fill}
                onAnswer={(answer, name = question.key) => onAnswer(question.key, name, answer)}
                onUpload={files => onUpload(question.key, files)}
            />
            {!question.required && value !== undefined && CLEARABLE.includes(question.type) && !hasDropdown(question) && (
                <button
                    type="button" className="btn btn-link btn-sm as:mt-2 as:px-0" aria-describedby={`${id}-label`}
                    onClick={() => {
                        onAnswer(question.key, question.key, null);
                        document.getElementById(id)?.focus();
                    }}
                >
                    {t('clear')}
                </button>
            )}
            {error && (
                <div id={`${id}-error`} className="as:mt-2 as:font-bold as:text-danger">{describeError(error, question, t)}</div>
            )}
        </div>
    );
}

function hasDropdown(question: Question): boolean {
    return question.config?.display === 'dropdown';
}

function hint(question: Question, isAnonymous: boolean, t: Translate): string {
    switch (question.type) {
        case 'multi_choice':
            return describeSelection(question, t);
        case 'ranked_choice':
            return [t('rank_hint'), describeSelection(question, t)].filter(text => text !== '').join('\n');
        case 'hotspot':
            return describePoints(question, t);
        case 'file_upload':
            return [describeFiles(question.config ?? {}, t), isAnonymous ? t('files_anonymous') : ''].filter(text => text !== '').join('\n');
        default:
            return question.validation?.mask ? t('mask', question.validation.mask) : '';
    }
}

function Info({question, fill, onContent}: Pick<QuestionCardProps, 'question' | 'fill' | 'onContent'>) {
    const content = useRef<HTMLDivElement>(null);
    // The server has cleaned the HTML, and fill() escapes what it puts in.
    const html = fill(question.content ?? '', true);
    // React writes the HTML again whenever this object changes, which would undo what Moodle's filters have done.
    const inner = useMemo(() => ({__html: html}), [html]);
    useEffect(() => {
        if (content.current && html) {
            onContent(content.current);
        }
    }, [html, onContent]);
    return (
        <div id={questionId(question.key)} className="as:mb-4" data-academicsurvey-question={question.key}>
            {question.label && <h3 className="h5">{fill(question.label)}</h3>}
            <div ref={content} dangerouslySetInnerHTML={inner} />
        </div>
    );
}
