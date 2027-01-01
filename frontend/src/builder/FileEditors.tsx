import {useEffect, useId, useRef, useState} from 'react';
import type {Config, Question} from '../types/schema';
import {messageOf} from '../runner/errors';
import {elementId, useBuilder, useTexts} from './context';
import {parseTypes} from './content';
import {NumberField, TextField} from './fields';

interface EditorProps {
    question: Question;
    onChange: (part: Partial<Config>) => void;
}

/** The image that people mark points on. */
export function ImageEditor({question, onChange}: EditorProps) {
    const {data, uploadImage} = useBuilder();
    const t = useTexts();
    const id = useId();
    const [isBusy, setIsBusy] = useState(false);
    const [failure, setFailure] = useState('');
    const {image, imageAlt = ''} = question.config ?? {};
    // The description can change while the image is on its way, and must not go back to what it was.
    const latest = useRef(onChange);
    useEffect(() => {
        latest.current = onChange;
    });

    const send = async(file: File | undefined): Promise<void> => {
        if (!file) {
            return;
        }
        if (file.size > data.maximagebytes) {
            setFailure(t('image_toolarge', Math.floor(data.maximagebytes / 1048576)));
            return;
        }
        setIsBusy(true);
        setFailure('');
        try {
            const name = await uploadImage(file);
            latest.current({image: name});
        } catch (error) {
            setFailure(`${t('image_error')} ${messageOf(error)}`);
        }
        setIsBusy(false);
    };

    return (
        <div className="as:flex as:flex-col as:gap-3">
            {image && <img src={data.imageurl + image} alt={imageAlt} className="as:block as:max-h-64 as:max-w-full as:self-start as:rounded" />}
            <div>
                <label htmlFor={id} className="as:mb-1 as:block as:text-sm as:font-medium">{t(image ? 'image_replace' : 'image')}</label>
                <input
                    id={id} type="file" accept=".png,.jpg,.jpeg,.gif,.webp" disabled={isBusy} className="form-control as:h-auto as:max-w-xl"
                    onChange={event => {
                        const file = event.target.files?.[0];
                        event.target.value = '';
                        void send(file);
                    }}
                />
                <div role="status" className="as:text-sm as:text-muted">{isBusy ? t('image_uploading') : ''}</div>
                <div role="alert" className="as:text-sm as:text-danger">{failure}</div>
            </div>
            <TextField
                id={elementId(question.key, 'imagealt')} label={t('imagealt')} hint={t('imagealt_hint')} value={imageAlt} maxLength={1000}
                onChange={text => onChange({imageAlt: text || undefined})}
            />
        </div>
    );
}

/** Which files people can upload, and how many. */
export function FilesEditor({question, onChange}: EditorProps) {
    const t = useTexts();
    const {maxFiles, types = []} = question.config ?? {};
    // As typed, because a comma at the end is not a type yet.
    const [draft, setDraft] = useState<string | null>(null);
    return (
        <div className="as:flex as:flex-wrap as:gap-3" onBlur={() => setDraft(null)}>
            <NumberField label={t('maxfiles')} isWhole min={1} max={20} value={maxFiles ?? 1} onChange={value => onChange({maxFiles: value})} />
            <TextField
                label={t('filetypes')} hint={t('filetypes_hint')} value={draft ?? types.join(', ')} maxLength={500}
                onChange={text => {
                    const list = parseTypes(text);
                    setDraft(text);
                    onChange({types: list.length ? list : undefined});
                }}
            />
        </div>
    );
}
