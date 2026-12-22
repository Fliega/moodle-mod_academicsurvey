import {useState} from 'react';
import {useBuilder, useTexts} from './context';
import {renameKey, takenKeys} from './edit';
import {TextField} from './fields';

/** Name of a question, hidden variable or calculated field in rules, placeholders and exports. */
export function KeyField({value}: {value: string}) {
    const {survey, data, change} = useBuilder();
    const t = useTexts();
    const [draft, setDraft] = useState<string | null>(null);
    if (Object.hasOwn(data.used, value)) {
        return <p className="as:mb-0 as:text-sm as:text-muted">{t('key')}: <code>{value}</code>. {t('keypublished')}</p>;
    }
    const text = draft ?? value;
    const isTaken = text !== value && takenKeys(survey, data.used).includes(text);
    const isValid = /^[a-z][a-z0-9_]{0,63}$/.test(text) && !isTaken;
    return (
        <div>
            <TextField label={t('key')} hint={t('key_hint')} value={text} maxLength={64} onChange={setDraft} />
            {!isValid && <div role="alert" className="as:text-sm as:text-danger">{t(isTaken ? 'keytaken' : 'keywrong')}</div>}
            {text !== value && (
                <button
                    type="button" className="btn btn-secondary btn-sm as:mt-2" disabled={!isValid}
                    onClick={() => {
                        change(old => renameKey(old, value, text));
                        setDraft(null);
                    }}
                >
                    {t('keyrename')}
                </button>
            )}
        </div>
    );
}
