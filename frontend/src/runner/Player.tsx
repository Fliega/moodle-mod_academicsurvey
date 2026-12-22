import {useEffect, useMemo, useRef, useState} from 'react';
import type {AnswerError} from '../engine/answers';
import {evaluate, type Answers} from '../engine/evaluate';
import {useStrings} from '../strings';
import type {Page} from '../types/schema';
import type {Client, Progress, SurveyData} from './client';
import {BrowserDrafts, DraftSaver, type DraftKey, type DraftStatus} from './drafts';
import {findPage, firstError} from './pages';
import {QuestionCard, questionId} from './QuestionCard';
import {Stopwatch} from './stopwatch';

interface PlayerProps {
    data: SurveyData;
    client: Client;
    editing: boolean;
    draftKey: DraftKey;
    onContent: (node: HTMLElement) => void;
    onDone: () => void;
}

/** Shows a survey page by page, with all questions of a page below each other. */
export function Player({data, client, editing, draftKey, onContent, onDone}: PlayerProps) {
    const t = useStrings();
    const {survey, context, hidden} = data;
    const [browserDrafts] = useState(() => data.drafts === 'browser' ? BrowserDrafts.open(draftKey) : null);
    const drafts = data.drafts === 'browser' && !browserDrafts ? 'none' : data.drafts;
    const [start] = useState(() => browserDrafts?.load() ?? data);
    const [answers, setAnswers] = useState<Answers>(start.answers);
    const [pageId, setPageId] = useState(start.pageId);
    const [stopwatch] = useState(() => new Stopwatch(start.duration));
    const [status, setStatus] = useState<DraftStatus>('idle');
    // Questions that were there when the person wanted to go on. One that appears later is not wrong yet.
    const [checked, setChecked] = useState<ReadonlySet<string>>(new Set());
    const [rejected, setRejected] = useState<{[key: string]: AnswerError}>({});
    const [problem, setProblem] = useState('');
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [focus, setFocus] = useState<{id: string} | null>(null);
    const heading = useRef<HTMLHeadingElement>(null);
    const hasUnsaved = useRef(false);

    const evaluation = useMemo(() => evaluate(survey, answers, hidden), [survey, answers, hidden]);
    const pages = useMemo(() => survey.pages.filter(({id}) => evaluation.pages.includes(id)), [survey, evaluation]);
    const index = findPage(survey, pages, pageId);
    const page = pages[index];
    const isLast = index >= pages.length - 1;
    const fill = (text: string, html = false): string => evaluation.fill(text, context, html);

    // The timer and the listeners below need the latest state, not that of the render they were created in.
    const current = useRef({answers, pageId});
    useEffect(() => {
        current.current = {answers, pageId: page?.id ?? ''};
    });
    const progress = (): Progress =>
        ({versionId: data.versionId, answers: current.current.answers, duration: stopwatch.read()});
    const [saver] = useState(() => new DraftSaver(() => {
        const {pageId: id} = current.current;
        return browserDrafts ? browserDrafts.save({...progress(), pageId: id}) : client.saveDraft(progress(), id);
    }, setStatus));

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
            if (!focus.id) {
                // The person is on another page now.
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

    const goTo = (target: string): void => {
        setPageId(target);
        setProblem('');
        setFocus({id: ''});
        noteChange();
    };

    /** Show what is wrong on a page. */
    const showErrors = (target: Page, question: string): void => {
        const shown = target.questions.map(({key}) => key).filter(key => evaluation.questions.includes(key));
        setPageId(target.id);
        setChecked(old => new Set([...old, ...shown]));
        setProblem(t('problems'));
        setFocus({id: questionId(question)});
    };

    const next = (): void => {
        const wrong = page && firstError(page, evaluation);
        if (page && wrong) {
            showErrors(page, wrong);
        } else {
            goTo(pages[index + 1]?.id ?? '');
        }
    };

    const submit = async(): Promise<void> => {
        for (const candidate of pages) {
            const wrong = firstError(candidate, evaluation);
            if (wrong) {
                showErrors(candidate, wrong);
                return;
            }
        }
        setIsSubmitting(true);
        setProblem('');
        await saver.stop();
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
            const target = pages.find(({questions}) =>
                questions.some(({key}) => errors[key] && evaluation.questions.includes(key)));
            const question = target?.questions.find(({key}) => errors[key]);
            if (target && question) {
                showErrors(target, question.key);
            } else {
                setProblem(t('outdated'));
            }
        } catch (error) {
            const reason = error instanceof Object && 'message' in error ? String(error.message) : '';
            setProblem(`${t('submiterror')} ${reason}`);
        }
        setIsSubmitting(false);
        saver.resume();
    };

    const settings = survey.settings ?? {};
    const position = t('page', {number: index + 1, total: Math.max(1, pages.length)});
    const statusText = {
        idle: drafts === 'browser' ? t('draft_browser') : '',
        saving: t('draft_saving'),
        saved: drafts === 'browser' ? t('draft_browser') : t('draft_saved'),
        error: t('draft_error'),
    }[status];

    return (
        <form
            noValidate className="as:text-ink" aria-busy={isSubmitting}
            onKeyDown={event => {
                // Enter in a text field would go on or submit, which is rarely what people want.
                if (event.key === 'Enter' && event.target instanceof HTMLInputElement) {
                    event.preventDefault();
                }
            }}
            onSubmit={event => {
                event.preventDefault();
                if (!isSubmitting) {
                    void (isLast ? submit() : next());
                }
            }}
        >
            {pages.length > 1 && settings.showProgressBar !== false && (
                <div className="as:mb-4">
                    <div
                        role="progressbar" aria-label={t('progress')} aria-valuemin={0} aria-valuemax={pages.length}
                        aria-valuenow={index + 1} aria-valuetext={position}
                        className="as:h-2 as:overflow-hidden as:rounded-full as:bg-line"
                    >
                        <div className="as:h-full as:bg-accent" style={{width: `${(index + 1) / pages.length * 100}%`}} />
                    </div>
                </div>
            )}
            <h2
                ref={heading} tabIndex={-1}
                className={page?.title || pages.length > 1 ? 'h3 as:mb-4 as:outline-none' : 'visually-hidden sr-only'}
            >
                {page?.title ? fill(page.title) : position}
                {page?.title && pages.length > 1 && (
                    <span className="as:block as:text-sm as:font-normal as:text-muted">{position}</span>
                )}
            </h2>
            {!page && <p>{t('empty')}</p>}
            {page?.questions.filter(({key}) => evaluation.questions.includes(key)).map(question => (
                <QuestionCard
                    key={question.key} question={question} answers={answers} value={evaluation.answers[question.key]}
                    error={rejected[question.key] ?? (checked.has(question.key) ? evaluation.errors[question.key] : undefined)}
                    fill={fill} onAnswer={answer} onContent={onContent}
                />
            ))}
            <div role="alert">{problem && <p className="alert alert-danger">{problem}</p>}</div>
            <div className="as:flex as:flex-wrap as:items-center as:gap-2">
                {index > 0 && (
                    <button
                        type="button" className="btn btn-secondary" disabled={isSubmitting}
                        onClick={() => goTo(pages[index - 1]?.id ?? '')}
                    >
                        {t('back')}
                    </button>
                )}
                <button type="submit" className="btn btn-primary" disabled={isSubmitting}>
                    {isSubmitting ? t('submitting') : t(isLast ? (editing ? 'update' : 'submit') : 'next')}
                </button>
                <span className="as:text-sm as:text-muted" data-academicsurvey-region="draft">{statusText}</span>
            </div>
        </form>
    );
}
