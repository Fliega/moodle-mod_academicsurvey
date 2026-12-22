import {useId, useState, type ReactNode} from 'react';

const LABEL = 'as:mb-1 as:block as:text-sm as:font-medium';

interface TextFieldProps {
    label: string;
    value: string;
    onChange: (value: string) => void;
    id?: string;
    hint?: string;
    hidesLabel?: boolean;
    placeholder?: string;
    maxLength?: number;
    /** Lines to show at least. One line without it. */
    rows?: number;
    className?: string;
    onPaste?: (text: string) => boolean;
}

export function TextField(props: TextFieldProps) {
    const {label, value, onChange, hint, hidesLabel, placeholder, maxLength, rows, className = '', onPaste} = props;
    const generated = useId();
    const id = props.id ?? generated;
    const common = {
        id, value, placeholder, maxLength, className: `form-control ${className}`, 'aria-describedby': hint ? `${id}-hint` : undefined,
        onPaste: (event: React.ClipboardEvent) => {
            if (onPaste?.(event.clipboardData.getData('text/plain'))) {
                event.preventDefault();
            }
        },
    };
    return (
        <div className="as:min-w-0 as:grow">
            <label htmlFor={id} className={hidesLabel ? 'visually-hidden sr-only' : LABEL}>{label}</label>
            {rows
                ? <textarea {...common} rows={rows} style={{fieldSizing: 'content'}} onChange={event => onChange(event.target.value)} />
                : <input {...common} type="text" onChange={event => onChange(event.target.value)} />}
            <Hint id={id} text={hint} />
        </div>
    );
}

interface NumberFieldProps {
    label: string;
    value: number | undefined;
    /** Gets undefined if the field is empty. */
    onChange: (value: number | undefined) => void;
    min?: number;
    max?: number;
    isWhole?: boolean;
    hidesLabel?: boolean;
    className?: string;
}

/** A number. What is not a number yet, such as a single minus, stays in the field until it is left, and changes nothing. */
export function NumberField({label, value, onChange, min, max, isWhole, hidesLabel, className = ''}: NumberFieldProps) {
    const id = useId();
    const [draft, setDraft] = useState<string | null>(null);
    const isValid = (number: number): boolean =>
        Number.isFinite(number) && (!isWhole || Number.isInteger(number)) && number >= (min ?? -1e12) && number <= (max ?? 1e12);
    return (
        <div>
            <label htmlFor={id} className={hidesLabel ? 'visually-hidden sr-only' : LABEL}>{label}</label>
            <input
                id={id} type="number" step={isWhole ? 1 : 'any'} min={min} max={max} value={draft ?? String(value ?? '')}
                className={`form-control as:w-28 ${className}`}
                onChange={event => {
                    const {value: text, validity} = event.target;
                    const number = text === '' ? undefined : Number(text);
                    setDraft(text);
                    if (!validity.badInput && (number === undefined || isValid(number))) {
                        onChange(number);
                    }
                }}
                onBlur={() => setDraft(null)}
            />
        </div>
    );
}

interface CheckProps {
    label: string;
    checked: boolean;
    onChange: (checked: boolean) => void;
    hint?: string;
}

export function Check({label, checked, onChange, hint}: CheckProps) {
    const id = useId();
    return (
        <div>
            <label className="as:mb-0 as:inline-flex as:cursor-pointer as:items-center as:gap-2">
                <input
                    type="checkbox" checked={checked} className="as:m-0 as:size-4 as:accent-accent"
                    aria-describedby={hint ? `${id}-hint` : undefined} onChange={event => onChange(event.target.checked)}
                />
                <span>{label}</span>
            </label>
            <Hint id={id} text={hint} />
        </div>
    );
}

interface SelectFieldProps<T extends string> {
    label: string;
    value: T;
    items: {id: T; name: string}[];
    onChange: (value: T) => void;
    hidesLabel?: boolean;
    className?: string;
    hint?: string;
}

export function SelectField<T extends string>(props: SelectFieldProps<T>) {
    const {label, value, items, onChange, hidesLabel, className = '', hint} = props;
    const id = useId();
    return (
        <div className="as:min-w-0">
            <label htmlFor={id} className={hidesLabel ? 'visually-hidden sr-only' : LABEL}>{label}</label>
            <select
                id={id} value={value} className={`form-select as:max-w-full ${className}`} aria-describedby={hint ? `${id}-hint` : undefined}
                onChange={event => onChange(event.target.value as T)}
            >
                {/* A value that no longer exists must not look like the first one. */}
                {!items.some(item => item.id === value) && <option value={value}>{value || '-'}</option>}
                {items.map(({id: item, name}) => <option key={item} value={item}>{name}</option>)}
            </select>
            <Hint id={id} text={hint} />
        </div>
    );
}

interface JsonFieldProps<T> {
    label: string;
    hint: string;
    error: string;
    value: T;
    onChange: (value: T) => void;
}

/** A rule as JSON, for those that the visual editors cannot show. */
export function JsonField<T>({label, hint, error, value, onChange}: JsonFieldProps<T>) {
    const id = useId();
    const [draft, setDraft] = useState<string | null>(null);
    const [isWrong, setIsWrong] = useState(false);
    return (
        <div>
            <label htmlFor={id} className={LABEL}>{label}</label>
            <textarea
                id={id} rows={4} spellCheck={false} className="form-control as:font-mono as:text-sm" aria-invalid={isWrong}
                aria-describedby={`${id}-hint`} value={draft ?? JSON.stringify(value, null, 2)}
                onChange={event => setDraft(event.target.value)}
                onBlur={() => {
                    if (draft === null) {
                        return;
                    }
                    try {
                        onChange(JSON.parse(draft) as T);
                        setDraft(null);
                        setIsWrong(false);
                    } catch {
                        setIsWrong(true);
                    }
                }}
            />
            <Hint id={id} text={hint} />
            {isWrong && <div role="alert" className="as:text-sm as:text-danger">{error}</div>}
        </div>
    );
}

interface IconButtonProps {
    icon: string;
    label: string;
    onClick: () => void;
    id?: string;
    disabled?: boolean;
}

export function IconButton({icon, label, onClick, id, disabled}: IconButtonProps) {
    return (
        <button
            type="button" id={id} className="btn btn-link as:inline-flex as:size-8 as:items-center as:justify-center as:p-0 as:text-muted"
            aria-label={label} title={label} disabled={disabled} onClick={onClick}
        >
            <i className={`fa ${icon}`} aria-hidden="true" />
        </button>
    );
}

export function Section({title, children}: {title: string; children: ReactNode}) {
    return (
        <fieldset className="as:mb-4 as:min-w-0">
            <legend className="as:mb-2 as:text-base as:font-bold">{title}</legend>
            <div className="as:flex as:flex-col as:gap-3">{children}</div>
        </fieldset>
    );
}

function Hint({id, text}: {id: string; text: string | undefined}) {
    return text ? <div id={`${id}-hint`} className="as:mt-1 as:text-sm as:text-muted">{text}</div> : null;
}
