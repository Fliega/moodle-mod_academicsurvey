import {useEffect, useMemo, useRef, useState} from 'react';
import type {AnswerError} from '../engine/answers';
import {evaluate, type Answers} from '../engine/evaluate';
import {useStrings} from '../strings';
import type {Client, Progress, SurveyData} from './client';
import {BrowserDrafts, DraftSaver, type DraftKey, type DraftStatus} from './drafts';
import {explain} from './errors';
import type {UploadResult} from './inputs/types';
import {readMode, writeMode} from './mode';
import {QuestionCard, questionId} from './QuestionCard';
import {findStep, firstError, resume, stepsOf, type Place, type Step} from './steps';
import {Stopwatch} from './stopwatch';

interface PlayerProps {
    data: SurveyData;
    client: Client;
    editing: boolean;
    draftKey: DraftKey;
    onContent: (node: HTMLElement) => void;
    onDone: () => void;
}

/** Shows a survey page by page, or in the conversational mode question by question. */
export function Player({data, client, editing, draftKey, onContent, onDone}: PlayerProps) {
    const t = useStrings();
    const {survey, context, hidden} = data;
    const [browserDrafts] = useState(() => data.drafts === 'browser' ? BrowserDrafts.open(draftKey) : null);
    const drafts = data.drafts === 'browser' && !browserDrafts ? 'none' : data.drafts;
    const [start] = useState(() => browserDrafts?.load() ?? data);
    const [answers, setAnswers] = useState<Answers>(start.answers);
    const settings = survey.settings ?? {};
    const [mode, setMode] = useState(() => readMode(settings));
    const [place, setPlace] = useState((): Place => {
        const evaluation = evaluate(survey, start.answers, hidden);
        return mode === 'classic' || !start.pageId
            ? {page: start.pageId, question: null}
            : resume(stepsOf(survey, evaluation, mode), evaluation, start.pageId);
    });
    const [stopwatch] = useState(() => new Stopwatch(start.duration));
    const [status, setStatus] = useState<DraftStatus>('idle');
    const [reason, setReason] = useState('');
    // Questions that were there when the person wanted to go on. One that appears later is not wrong yet.
    const [checked, setChecked] = useState<ReadonlySet<string>>(new Set());
    const [rejected, setRejected] = useState<{[key: string]: AnswerError}>({});
    const [problem, setProblem] = useState('');
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [isUploading, setIsUploading] = useState(false);
    const isBusy = isSubmitting || isUploading;
    // The heading gets the focus if there is no ID.
    const [focus, setFocus] = useState<{id?: string; saves?: boolean} | null>(null);
    const heading = useRef<HTMLHeadingElement>(null);
    const hasUnsaved = useRef(false);

    const evaluation = useMemo(() => evaluate(survey, answers, hidden), [survey, answers, hidden]);
    const steps = useMemo(() => stepsOf(survey, evaluation, mode), [survey, evaluation, mode]);
    const index = findStep(survey, steps, place);
    const step = steps[index];
    const page = step?.page;
    const isLast = index >= steps.length - 1;
    const fill = (text: string, html = false): string => evaluation.fill(text, context, html);

    // The timer and the listeners below need the latest state, not that of the render they were created in.
    const current = useRef({answers, pageId: page?.id ?? ''});
    useEffect(() => {
        current.current = {answers, pageId: page?.id ?? ''};
    });
    const progress = (): Progress =>
        ({versionId: data.versionId, answers: current.current.answers, duration: stopwatch.read()});
    const [saver] = useState(() => new DraftSaver(() => {
        const {pageId: id} = current.current;
        return browserDrafts ? browserDrafts.save({...progress(), pageId: id}) : client.saveDraft(progress(), id);
    }, (now, why) => {
        setStatus(now);
        setReason(why);
    }));

    useEffect(() => {
        const onVisibility = (): void => {
            if (document.hidden) {
                stopwatch.pause();
                void saver.flush();
            } else {
                stopwatch.start();
            }
        };
        const onLeave = (event: BeforeUnloadEvent): void => {
            if (saver.isDirty || hasUnsaved.current) {
                event.preventDefault();
            }
        };
        onVisibility();
        document.addEventListener('visibilitychange', onVisibility);
        window.addEventListener('beforeunload', onLeave);
        return () => {
            document.removeEventListener('visibilitychange', onVisibility);
            window.removeEventListener('beforeunload', onLeave);
            void saver.stop();
        };
    }, [saver, stopwatch]);

    useEffect(() => {
        if (focus) {
            const element = focus.id ? document.getElementById(focus.id) : heading.current;
            element?.focus({preventScroll: true});
            element?.scrollIntoView({block: focus.id ? 'center' : 'start'});
            if (focus.saves) {
                void saver.flush();
            }
        }
    }, [focus, saver]);

    const noteChange = (): void => {
        if (drafts === 'none') {
            hasUnsaved.current = true;
        } else {
            saver.changed();
        }
    };

    const answer = (question: string, name: string, value: unknown): void => {
        setAnswers(old => ({...old, [name]: value}));
        setRejected(({[question]: _corrected, ...others}) => others);
        setProblem('');
        noteChange();
    };

    const upload = async(question: string, files: File[]): Promise<UploadResult> => {
        const result: UploadResult = {entries: [], failure: null};
        // Going on now would lose the files that are on their way.
        setIsUploading(true);
        try {
            for (const file of files) {
                result.entries.push(await client.upload(data.versionId, question, file));
            }
        } catch (error) {
            result.failure = explain(t('files_error'), error);
        }
        setIsUploading(false);
        return result;
    };

    /** Place of a step. A whole page starts at its top, whatever is hidden there. */
    const placeOf = ({page: {id}, questions}: Step): Place =>
        ({page: id, question: mode === 'classic' ? null : questions[0]!.key});

    const goTo = (target: Step | undefined): void => {
        if (!target) {
            return;
        }
        setPlace(placeOf(target));
        setProblem('');
        setFocus({saves: target.page.id !== page?.id});
        noteChange();
    };

    const switchMode = (): void => {
        const next = mode === 'classic' ? 'conversational' : 'classic';
        setMode(next);
        writeMode(next);
        if (page) {
            setPlace(next === 'classic'
                ? {page: page.id, question: null}
                : resume(stepsOf(survey, evaluation, next), evaluation, page.id));
        }
        setProblem('');
        setFocus({});
    };

    /** Show what is wrong in a step. */
    const showErrors = (target: Step, question: string): void => {
        setPlace(placeOf(target));
        setChecked(old => new Set([...old, ...target.questions.map(({key}) => key)]));
        setProblem(t('problems'));
        setFocus({id: questionId(question)});
    };

    const next = (): void => {
        const wrong = step && firstError(step, evaluation);
        if (step && wrong) {
            showErrors(step, wrong);
        } else {
            goTo(steps[index + 1]);
        }
    };

    const submit = async(): Promise<void> => {
        for (const candidate of steps) {
            const wrong = firstError(candidate, evaluation);
            if (wrong) {
                showErrors(candidate, wrong);
                return;
            }
        }
        setIsSubmitting(true);
        setProblem('');
        await saver.stop();
        let failure: unknown = null;
        try {
            const errors = await client.submit(progress());
            if (!errors) {
                browserDrafts?.clear();
                saver.discard();
                hasUnsaved.current = false;
                onDone();
                return;
            }
            setRejected(errors);
            const target = steps.find(({questions}) => questions.some(({key}) => errors[key]));
            const question = target?.questions.find(({key}) => errors[key]);
            if (target && question) {
                showErrors(target, question.key);
            } else {
                setProblem(t('outdated'));
            }
        } catch (error) {
            failure = error;
            setProblem(explain(t('submiterror'), error));
        }
        setIsSubmitting(false);
        // Drafts in the browser need no login.
        saver.resume(browserDrafts ? null : failure);
    };

    const isClassic = mode === 'classic';
    const position = t(isClassic ? 'page' : 'step', {number: index + 1, total: Math.max(1, steps.length)});
    const statusText = {
        idle: drafts === 'browser' ? t('draft_browser') : '',
        saving: t('draft_saving'),
        saved: drafts === 'browser' ? t('draft_browser') : t('draft_saved'),
        error: `${t('draft_error')} ${reason}`.trim(),
    }[status];

    return (
        <form
            noValidate className="as:text-ink" aria-busy={isSubmitting}
            onKeyDown={event => {
                const {key, target} = event;
                // Buttons for files open with this key.
                if (key !== 'Enter' || !(target instanceof HTMLInputElement) || target.type === 'file') {
                    return;
                }
                // Enter in a field would go on or submit. People only want that if the field is all there is to do.
                if (isClassic || isLast || target.closest('[data-academicsurvey-region="table"]')) {
                    event.preventDefault();
                }
            }}
            onSubmit={event => {
                event.preventDefault();
                if (!isBusy) {
                    void (isLast ? submit() : next());
                }
            }}
        >
            {settings.allowModeSwitch && (
                <div className="as:mb-2 as:text-end">
                    <button type="button" className="btn btn-link btn-sm as:px-0" disabled={isBusy} onClick={switchMode}>
                        {t(isClassic ? 'mode_conversational' : 'mode_classic')}
                    </button>
                </div>
            )}
            {steps.length > 1 && settings.showProgressBar !== false && (
                <div className="as:mb-4">
                    <div
                        role="progressbar" aria-label={t('progress')} aria-valuemin={0} aria-valuemax={steps.length}
                        aria-valuenow={index + 1} aria-valuetext={position}
                        className="as:h-2 as:overflow-hidden as:rounded-full as:bg-line"
                    >
                        <div className="as:h-full as:bg-accent" style={{width: `${(index + 1) / steps.length * 100}%`}} />
                    </div>
                </div>
            )}
            <h2
                ref={heading} tabIndex={-1}
                className={page?.title || steps.length > 1 ? 'h3 as:mb-4 as:outline-none' : 'visually-hidden'}
            >
                {page?.title ? fill(page.title) : position}
                {page?.title && steps.length > 1 && (
                    <span className="as:block as:text-sm as:font-normal as:text-muted">{position}</span>
                )}
            </h2>
            {!step && <p>{t('empty')}</p>}
            {step?.questions.map(question => (
                <QuestionCard
                    key={question.key} question={question} answers={answers} value={evaluation.answers[question.key]}
                    error={rejected[question.key] ?? (checked.has(question.key) ? evaluation.errors[question.key] : undefined)}
                    fill={fill} onAnswer={answer} onUpload={upload} onContent={onContent}
                    seed={data.seed} isAnonymous={data.anonymous}
                />
            ))}
            <div role="alert">{problem && <p className="alert alert-danger">{problem}</p>}</div>
            <div className="as:flex as:flex-wrap as:items-center as:gap-2">
                {index > 0 && (
                    <button
                        type="button" className="btn btn-secondary" disabled={isBusy}
                        onClick={() => goTo(steps[index - 1])}
                    >
                        {t(isClassic ? 'back' : 'step_back')}
                    </button>
                )}
                <button type="submit" className="btn btn-primary" disabled={isBusy}>
                    {isSubmitting ? t('submitting') : t(isLast ? (editing ? 'update' : 'submit') : (isClassic ? 'next' : 'step_next'))}
                </button>
                <span className="as:text-sm as:text-muted" data-academicsurvey-region="draft">{statusText}</span>
            </div>
        </form>
    );
}
