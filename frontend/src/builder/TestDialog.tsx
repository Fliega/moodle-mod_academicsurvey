import {useEffect, useRef, useState} from 'react';
import {evaluate, type Answers} from '../engine/evaluate';
import {format, own, type Value} from '../engine/values';
import type {Client, SurveyData} from '../runner/client';
import {Player} from '../runner/Player';
import type {Question} from '../types/schema';
import {messageOf} from '../runner/errors';
import type {BuilderClient} from './client';
import {useBuilder, useTexts} from './context';
import {SelectField, TextField} from './fields';

const NO_DRAFT = {cmid: 0, userId: 0};

interface TestDialogProps {
    client: BuilderClient;
    onContent: (node: HTMLElement) => void;
    onClose: () => void;
}

/** Answers the current questions like a respondent, without storing anything. */
export function TestDialog({client, onContent, onClose}: TestDialogProps) {
    const {survey, data} = useBuilder();
    const t = useTexts();
    const dialog = useRef<HTMLDialogElement>(null);
    const [role, setRole] = useState(data.roles[0]?.id ?? '0');
    const [group, setGroup] = useState('0');
    const [params, setParams] = useState<{[name: string]: string}>({});
    const [run, setRun] = useState(0);
    const [test, setTest] = useState<{run: number; data: SurveyData} | null>(null);
    const [failure, setFailure] = useState('');
    const [answers, setAnswers] = useState<Answers | null>(null);
    const names = [...new Set((survey.hiddenVariables ?? []).flatMap(({source, param}) => source === 'url_param' && param ? [param] : []))];

    const start = async(): Promise<void> => {
        const persona = {
            roleid: Number(role), groupid: Number(group), params: names.map(name => ({name, value: params[name] ?? ''})),
        };
        setFailure('');
        setAnswers(null);
        setTest(null);
        try {
            const loaded = await client.preview(survey, persona);
            setTest({run, data: loaded});
            setRun(run + 1);
        } catch (error) {
            setFailure(messageOf(error));
        }
    };
    const begin = useRef(start);
    useEffect(() => {
        const element = dialog.current;
        element?.showModal();
        void begin.current();
        return () => element?.close();
    }, []);

    const [player] = useState((): Client => ({
        load: () => Promise.reject(new Error('Not used in a test.')),
        saveDraft: () => Promise.resolve(),
        submit: progress => {
            setAnswers(progress.answers);
            return Promise.resolve(null);
        },
        upload: (_versionId, _question, file) => Promise.resolve(`${'0'.repeat(32)}/${file.name}`),
    }));

    return (
        <dialog
            ref={dialog} aria-labelledby="academicsurvey-build-test" onClose={onClose}
            className="as:m-auto as:h-[90vh] as:w-full as:max-w-4xl as:rounded-lg as:border as:border-line as:bg-surface as:p-0 as:text-ink"
        >
            <div className="as:border-b as:border-line as:bg-raised as:p-3">
                <div className="as:flex as:items-center as:justify-between">
                    <h2 id="academicsurvey-build-test" className="h4 as:mb-0">{t('test')}</h2>
                    <button type="button" className="btn btn-secondary" onClick={() => dialog.current?.close()}>{t('close')}</button>
                </div>
                <p className="as:mb-2 as:text-sm as:text-muted">{t('test_hint')}</p>
                <div className="as:flex as:flex-wrap as:items-end as:gap-2">
                    <SelectField label={t('test_role')} value={role} items={data.roles} onChange={setRole} />
                    <SelectField label={t('test_group')} value={group} items={[{id: '0', name: t('test_nogroup')}, ...data.groups]} onChange={setGroup} />
                    {names.map(name => (
                        <TextField
                            key={name} label={t('test_param', name)} value={params[name] ?? ''} maxLength={255}
                            onChange={value => setParams({...params, [name]: value})}
                        />
                    ))}
                    <button type="button" className="btn btn-primary" onClick={() => void start()}>{t('test_restart')}</button>
                </div>
            </div>
            <div className="as:p-4">
                {failure && <p role="alert" className="alert alert-danger">{failure}</p>}
                {!test && !failure && <p role="status">{t('test_loading')}</p>}
                {test && !answers && (
                    <Player
                        key={test.run} data={test.data} client={player} editing={false} draftKey={NO_DRAFT} onContent={onContent}
                        onDone={() => undefined}
                    />
                )}
                {test && answers && <Result data={test.data} answers={answers} />}
            </div>
        </dialog>
    );
}

/** Rows of a table or points on an image, one on each line. Null for other answers. */
function describeEntries({type, columns = []}: Question, value: Value | undefined): string | null {
    if (type !== 'repeating_table' && type !== 'hotspot') {
        return null;
    }
    const entries = (Array.isArray(value) ? value : []) as {[key: string]: string | number}[];
    if (type === 'hotspot') {
        return entries.map(({x, y}) => `${format(Number(x))} % / ${format(Number(y))} %`).join('\n');
    }
    return entries.map(cells => columns.map(({key, options}) => {
        const cell = String(own(cells, key) ?? '');
        return options?.find(option => option.key === cell)?.label ?? cell;
    }).join(' | ')).join('\n');
}

/** What a response with these answers would contain. */
function Result({data, answers}: {data: SurveyData; answers: Answers}) {
    const t = useTexts();
    const heading = useRef<HTMLHeadingElement>(null);
    useEffect(() => heading.current?.focus(), []);
    const evaluation = evaluate(data.survey, answers, data.hidden);
    const asked = data.survey.pages.flatMap(page => page.questions)
        .filter(({key, type}) => type !== 'section_info' && evaluation.questions.includes(key));
    const describe = (value: unknown): string => typeof value === 'number' ? format(value) : String(value ?? '');
    const rows = [
        ...asked.flatMap(question => {
            const {key, label, type, rows: parts} = question;
            return type === 'likert_matrix'
                ? (parts ?? []).map(row => [`${key}.${row.key}`, `${label}: ${row.label}`, evaluation.fill(`{{${key}.${row.key}}}`)])
                : [[key, evaluation.fill(label, data.context), describeEntries(question, evaluation.answers[key]) ?? evaluation.fill(`{{${key}}}`)]];
        }),
        ...Object.entries(evaluation.calculated).map(([key, value]) => [key, key, describe(value)]),
        ...Object.entries(data.hidden).map(([key, value]) => [key, key, value]),
    ];
    return (
        <>
            <h3 ref={heading} tabIndex={-1} className="h5 as:outline-none">{t('test_done')}</h3>
            <p>{t('test_result')}</p>
            <table className="table">
                <thead><tr><th scope="col">{t('question')}</th><th scope="col">{t('test_answer')}</th></tr></thead>
                <tbody>
                    {rows.map(([key, label, text]) => (
                        <tr key={key}>
                            <th scope="row" className="as:font-normal as:break-words">{label}</th>
                            <td className="as:break-words as:whitespace-pre-line">{text || <span className="as:text-muted">{t('test_noanswer')}</span>}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </>
    );
}
