import {useState} from 'react';
import {fileName} from '../../engine/evaluate';
import {useStrings} from '../../strings';
import {checkFile} from '../files';
import type {InputProps} from './types';

/** Files. They are sent at once, the answer only has their names. */
export function Files({id, question, value, isWrong, describedBy, onAnswer, onUpload}: InputProps) {
    const t = useStrings();
    const [isBusy, setIsBusy] = useState(false);
    const [failure, setFailure] = useState('');
    const entries = (Array.isArray(value) ? value : []).filter(entry => typeof entry === 'string');
    const max = question.config?.maxFiles ?? 1;
    const isFull = entries.length >= max;

    const send = async(files: File[]): Promise<void> => {
        const wrong = files.map(file => checkFile(file, question.config ?? {}, t)).find(reason => reason !== null)
            ?? (entries.length + files.length > max ? t('error_toomany_files', max) : null);
        setFailure(wrong ?? '');
        if (wrong !== null || !files.length) {
            return;
        }
        setIsBusy(true);
        const result = await onUpload(files);
        if (result.entries.length) {
            onAnswer([...entries, ...result.entries]);
        }
        setFailure(result.failure ?? '');
        setIsBusy(false);
    };

    return (
        <>
            {entries.length > 0 && (
                <ul className="as:m-0 as:mb-2 as:flex as:list-none as:flex-col as:gap-1 as:p-0">
                    {entries.map(entry => (
                        <li key={entry} className="as:flex as:items-center as:gap-2">
                            <i className="fa fa-paperclip as:text-muted" aria-hidden="true" />
                            <span className="as:min-w-0 as:break-words">{fileName(entry)}</span>
                            <button
                                type="button" className="btn btn-link btn-sm as:shrink-0" disabled={isBusy}
                                aria-label={t('files_removename', fileName(entry))}
                                onClick={() => {
                                    const left = entries.filter(other => other !== entry);
                                    setFailure('');
                                    onAnswer(left.length ? left : null);
                                    setTimeout(() => document.getElementById(`${id}-input`)?.focus());
                                }}
                            >
                                {t('files_remove')}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            {/* The field stays in the page when it is full, because its label belongs to it. */}
            <input
                id={`${id}-input`} type="file" className="form-control as:h-auto as:max-w-xl" multiple={max > 1} disabled={isBusy || isFull}
                accept={question.config?.types?.join(',') || undefined} aria-describedby={describedBy} aria-invalid={isWrong}
                aria-required={question.required}
                onChange={event => {
                    const files = [...event.target.files ?? []];
                    // So that the same file can be chosen again.
                    event.target.value = '';
                    void send(files);
                }}
            />
            <div role="status" className="as:mt-1 as:text-sm as:text-muted">{isBusy ? t('files_uploading') : ''}</div>
            <div role="alert" className="as:font-bold as:text-danger">{failure}</div>
        </>
    );
}
