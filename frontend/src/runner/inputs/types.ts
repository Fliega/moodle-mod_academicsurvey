import type {Answers} from '../../engine/evaluate';
import type {Value} from '../../engine/values';
import type {Question} from '../../types/schema';

export interface UploadResult {
    /** Files that have arrived, as the answer has to contain them. */
    entries: string[];
    failure: string | null;
}

export interface InputProps {
    /** ID of the question. Its text has the ID with "-label", a single input has "-input". */
    id: string;
    question: Question;
    /** Answers as they were entered. */
    answers: Answers;
    /** The answer that counts. */
    value: Value;
    isWrong: boolean;
    /** IDs of help and error. */
    describedBy: string | undefined;
    fill: (text: string) => string;
    /** Change the answer, or another one that belongs to the question. Null takes it back. */
    onAnswer: (answer: unknown, name?: string) => void;
    /** Cell of a table that is wrong, as number of the row and key of the column: 0.name. */
    wrongCell: string | undefined;
    /** Upload files one after the other. Stops at the first that fails and says why. */
    onUpload: (files: File[]) => Promise<UploadResult>;
}

/** Attributes of a group of radio buttons or checkboxes. */
export function groupAttributes({id, question, isWrong, describedBy}: InputProps, isRadio: boolean) {
    return {
        'role': isRadio ? 'radiogroup' : 'group',
        'aria-labelledby': `${id}-label`,
        'aria-describedby': describedBy,
        ...(isRadio ? {'aria-required': question.required, 'aria-invalid': isWrong} : {}),
    };
}

/** Add an option to a list or remove it. */
export function toggle(chosen: Value, key: string): string[] | null {
    const list = Array.isArray(chosen) ? chosen as string[] : [];
    const result = list.includes(key) ? list.filter(item => item !== key) : [...list, key];
    return result.length ? result : null;
}
