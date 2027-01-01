import {closestCenter, DndContext, DragOverlay, PointerSensor, useSensor, useSensors, type DragEndEvent} from '@dnd-kit/core';
import {useEffect, useMemo, useRef, useState, type CSSProperties} from 'react';
import {DraftSaver, type DraftStatus} from '../runner/drafts';
import {explain} from '../runner/errors';
import type {Survey} from '../types/schema';
import {isConflict, type BuilderClient, type BuilderData, type SaveResult} from './client';
import {BuilderContext, elementId, useTexts, type BuilderContextValue} from './context';
import {addPage, moveQuestion, partsOf, questionsOf, type Used} from './edit';
import {IconButton} from './fields';
import {record, redo, startHistory, undo, type History} from './history';
import {Inspector} from './Inspector';
import {PageEditor} from './PageEditor';
import {distinctProblems, placeProblems} from './problems';
import {SurveySettings} from './SurveySettings';
import {TestDialog} from './TestDialog';

/** Width from which the details fit next to the questions. */
const WIDE = 900;
const ADVANCED = 'mod_academicsurvey/advanced';
/** Questions are dragged with a pointer only. The buttons in each card do the same for keyboards and screen readers. */
const SILENT = {
    announcements: {onDragStart: () => undefined, onDragOver: () => undefined, onDragEnd: () => undefined, onDragCancel: () => undefined},
    screenReaderInstructions: {draggable: ''},
};

interface BuilderProps {
    data: BuilderData;
    client: BuilderClient;
    notice: string;
    viewUrl: string;
    onContent: (node: HTMLElement) => void;
}

type Outcome = {type: 'none'} | {type: 'published' | 'conflict' | 'problems'} | {type: 'error'; reason: string};

export function Builder({data: initial, client, notice, viewUrl, onContent}: BuilderProps) {
    const t = useTexts();
    const [data, setData] = useState(initial);
    const [history, setHistory] = useState<History>(() => startHistory(initial.survey));
    const [problems, setProblems] = useState(() => placeProblems(initial.problems, initial.survey));
    const [status, setStatus] = useState<DraftStatus>('idle');
    const [reason, setReason] = useState('');
    const [isBlocked, setIsBlocked] = useState(false);
    const [outcome, setOutcome] = useState<Outcome>({type: 'none'});
    const message = useRef<HTMLDivElement>(null);
    const [isPublishing, setIsPublishing] = useState(false);
    const [isTesting, setIsTesting] = useState(false);
    const [isAdvanced, setIsAdvanced] = useState(readAdvanced);
    const [selected, setSelected] = useState<string | null>(null);
    const [dragged, setDragged] = useState<string | null>(null);
    const [target, setTarget] = useState<{id: string} | null>(null);
    const [root, isWide] = useIsWide();
    const survey = history.present;

    // The timer needs the latest state, not that of the render it was created in.
    const current = useRef(survey);
    const revision = useRef(initial.revision);
    const hasRejected = useRef(false);
    // Leaving while questions are being published could lose the latest changes.
    const isSending = useRef(false);
    useEffect(() => {
        current.current = survey;
    }, [survey]);

    const take = (result: SaveResult, sent: Survey): void => {
        revision.current = result.revision;
        const {saved: _saved, published: _published, ...stored} = result;
        setData(old => ({...old, ...stored, used: result.published ? addUsed(old.used, sent) : old.used}));
        setProblems(placeProblems(result.problems, sent));
        setIsBlocked(!result.saved);
        hasRejected.current = !result.saved;
    };
    const save = async(publish: boolean): Promise<SaveResult> => {
        const sent = current.current;
        try {
            const result = await client.save(sent, revision.current, publish);
            take(result, sent);
            return result;
        } catch (error) {
            if (isConflict(error)) {
                setOutcome({type: 'conflict'});
            }
            throw error;
        }
    };
    const [saver] = useState(() => new DraftSaver(async() => {
        await save(false);
    }, (now, why) => {
        setStatus(now);
        setReason(why);
    }));
    const hasConflict = outcome.type === 'conflict';
    useEffect(() => {
        if (hasConflict) {
            // Trying again would never work.
            void saver.stop();
        }
    }, [hasConflict, saver]);
    useEffect(() => {
        const onLeave = (event: BeforeUnloadEvent): void => {
            if (saver.isDirty || hasRejected.current || isSending.current) {
                event.preventDefault();
            }
        };
        window.addEventListener('beforeunload', onLeave);
        return () => window.removeEventListener('beforeunload', onLeave);
    }, [saver]);

    useEffect(() => {
        if (target) {
            const element = document.getElementById(target.id);
            element?.focus({preventScroll: true});
            element?.scrollIntoView({block: 'nearest'});
        }
    }, [target]);
    useEffect(() => {
        if (outcome.type !== 'none') {
            message.current?.scrollIntoView({block: 'nearest'});
        }
    }, [outcome]);

    const travel = (step: (history: History) => History): void => {
        setHistory(step);
        setOutcome(old => old.type === 'conflict' ? old : {type: 'none'});
        saver.changed();
    };
    const change: BuilderContextValue['change'] = (edit, tag) => travel(old => record(old, edit(old.present), tag));

    const publish = async(): Promise<void> => {
        setIsPublishing(true);
        setOutcome({type: 'none'});
        await saver.stop();
        saver.discard();
        isSending.current = true;
        try {
            const result = await save(true);
            isSending.current = false;
            setOutcome({type: result.published ? 'published' : 'problems'});
            setStatus('idle');
            saver.resume();
        } catch (error) {
            isSending.current = false;
            saver.changed();
            if (!isConflict(error)) {
                setOutcome({type: 'error', reason: explain(t('publisherror'), error)});
                saver.resume(error);
            }
        }
        setIsPublishing(false);
    };

    const drop = ({active, over}: DragEndEvent): void => {
        const place = over?.data.current as {page: string; index: number} | undefined;
        setDragged(null);
        if (place) {
            change(old => moveQuestion(old, String(active.id), place.page, place.index));
        }
    };
    const sensors = useSensors(useSensor(PointerSensor, {activationConstraint: {distance: 5}}));

    const context = useMemo((): BuilderContextValue => ({
        survey, data, problems, isAdvanced, change,
        defaults: {option: number => t('option', number), row: number => t('row', number), column: number => t('column', number)},
        uploadImage: client.uploadImage,
        focus: id => setTarget({id}),
    // The functions only use setters and the saver, which never change.
    }), [survey, data, problems, isAdvanced, client]);

    const isChanged = data.haschanges || history.past.length > 0 && survey !== initial.survey && status !== 'idle';
    const question = questionsOf(survey).find(({key}) => key === selected);
    const statusText = isBlocked ? t('blocked') : {
        idle: '', saving: t('saving'), saved: t('saved'), error: hasConflict ? '' : `${t('saveerror')} ${reason}`.trim(),
    }[status];
    const placeName = (key: string | null, page: string | null): string => key
        ? t('questionnumber', questionsOf(survey).findIndex(other => other.key === key) + 1)
        : t('page', survey.pages.findIndex(({id}) => id === page) + 1);
    let first = 1;

    return (
        <BuilderContext value={context}>
            <div ref={root} className="academicsurvey-builder as:@container as:text-ink" style={{'--academicsurvey-top': `${barHeight()}px`} as CSSProperties}>
                <div className="as:top-(--academicsurvey-top) as:z-10 as:mb-3 as:@2xl:sticky as:flex as:flex-wrap as:items-center as:gap-2 as:border-b as:border-line as:bg-surface as:py-2" data-academicsurvey-region="bar">
                    <span data-academicsurvey-region="version">
                        {data.version === 0 ? t('unpublished') : t(isChanged ? 'versionchanged' : 'version', data.version)}
                    </span>
                    <span role="status" className="as:text-sm as:text-muted" data-academicsurvey-region="draft">{statusText}</span>
                    <div className="as:ms-auto as:flex as:flex-wrap as:items-center as:gap-2">
                        <IconButton icon="fa-rotate-left fa-undo" label={t('undo')} disabled={history.past.length === 0} onClick={() => travel(undo)} />
                        <IconButton icon="fa-rotate-right fa-repeat" label={t('redo')} disabled={history.future.length === 0} onClick={() => travel(redo)} />
                        <button
                            type="button" className="btn btn-secondary" aria-pressed={isAdvanced}
                            onClick={() => {
                                setIsAdvanced(!isAdvanced);
                                writeAdvanced(!isAdvanced);
                            }}
                        >
                            {isAdvanced && <i className="fa fa-check as:me-1" aria-hidden="true" />}{t('advanced')}
                        </button>
                        <button type="button" className="btn btn-secondary" onClick={() => setIsTesting(true)}>{t('testopen')}</button>
                        <button type="button" className="btn btn-secondary" disabled={isPublishing || hasConflict} onClick={() => void saver.flush()}>
                            {t('savedraft')}
                        </button>
                        <button type="button" className="btn btn-primary" disabled={isPublishing || hasConflict} onClick={() => void publish()}>
                            {t(isPublishing ? 'publishing' : 'publish')}
                        </button>
                    </div>
                </div>
                <div ref={message} role="alert">
                    {outcome.type === 'published' && (
                        <p className="alert alert-success">{t('published', data.version)} <a href={viewUrl}>{t('view')}</a></p>
                    )}
                    {outcome.type === 'conflict' && (
                        <div className="alert alert-danger">
                            <p>{t('conflict')}</p>
                            <button type="button" className="btn btn-secondary" onClick={() => {
                                saver.discard();
                                hasRejected.current = false;
                                window.location.reload();
                            }}>{t('reload')}</button>
                        </div>
                    )}
                    {outcome.type === 'error' && <p className="alert alert-danger">{outcome.reason}</p>}
                    {outcome.type === 'problems' && problems.length > 0 && (
                        <div className="alert alert-warning">
                            <p>{t('problems')}</p>
                            <ul className="as:mb-0">
                                {distinctProblems(problems).map(({question: key, page, text}, i) => (
                                    <li key={i}>
                                        {(key || page) && <strong className="as:me-1">{placeName(key, page)}</strong>}
                                        {key || page
                                            ? <button type="button" className="btn btn-link as:p-0 as:text-start as:align-baseline" onClick={() => {
                                                setSelected(key);
                                                setTarget({id: key ? elementId(key, 'label') : elementId(page!, 'title')});
                                            }}>{text}</button>
                                            : text}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </div>
                <p className="as:text-sm as:text-muted">{t('notice', notice)}</p>
                <SurveySettings />
                <div className="as:flex as:items-start as:gap-6">
                    <div className="as:min-w-0 as:grow">
                        <DndContext
                            sensors={sensors} collisionDetection={closestCenter} accessibility={SILENT}
                            onDragStart={({active}) => setDragged(String(active.id))} onDragCancel={() => setDragged(null)} onDragEnd={drop}
                        >
                            {survey.pages.map((page, i) => {
                                const number = first;
                                first += page.questions.length;
                                return (
                                    <PageEditor
                                        key={page.id} page={page} index={i} first={number} selected={selected}
                                        hasInspector={isAdvanced && !isWide} onSelect={setSelected}
                                    />
                                );
                            })}
                            <DragOverlay dropAnimation={null}>
                                {dragged && (
                                    <div className="as:rounded-lg as:border as:border-accent as:bg-surface as:p-3 as:font-bold as:shadow">
                                        {questionsOf(survey).find(({key}) => key === dragged)?.label || t('question')}
                                    </div>
                                )}
                            </DragOverlay>
                        </DndContext>
                        <button
                            type="button" id={elementId('survey', 'addpage')} className="btn btn-link as:px-0"
                            onClick={() => {
                                const next = addPage(survey);
                                change(() => next);
                                setTarget({id: elementId(next.pages.at(-1)!.id, 'title')});
                            }}
                        >
                            <i className="fa fa-plus as:me-1" aria-hidden="true" />{t('addpage')}
                        </button>
                    </div>
                    {isAdvanced && isWide && (
                        <aside className="as:sticky as:top-[calc(var(--academicsurvey-top)+4.5rem)] as:max-h-[75vh] as:w-80 as:shrink-0 as:overflow-y-auto as:rounded-lg as:border as:border-line as:p-3">
                            {question ? <Inspector question={question} /> : <p className="as:mb-0 as:text-muted">{t('noselection')}</p>}
                        </aside>
                    )}
                </div>
                {isTesting && <TestDialog client={client} onContent={onContent} onClose={() => setIsTesting(false)} />}
            </div>
        </BuilderContext>
    );
}

/** Add the questions that were just published. */
function addUsed(used: Used, survey: Survey): Used {
    const result = {...used};
    for (const question of questionsOf(survey)) {
        const {key, type} = question;
        const parts = Object.hasOwn(used, key) ? used[key]!.parts : [];
        result[key] = {type, parts: [...new Set([...parts, ...partsOf(question)])]};
    }
    return result;
}

/** Height of the bar that Moodle keeps at the top of the window. Themes without one give 0. */
function barHeight(): number {
    return document.querySelector<HTMLElement>('.navbar.fixed-top')?.offsetHeight ?? 0;
}

/** Whether an element is wide enough for two columns. The window says little, because of Moodle's drawers. */
function useIsWide(): [(element: HTMLElement | null) => (() => void) | undefined, boolean] {
    const [isWide, setIsWide] = useState(false);
    const [observe] = useState(() => (element: HTMLElement | null) => {
        if (!element) {
            return undefined;
        }
        const observer = new ResizeObserver(([entry]) => setIsWide((entry?.contentRect.width ?? 0) >= WIDE));
        observer.observe(element);
        return () => observer.disconnect();
    });
    return [observe, isWide];
}

function readAdvanced(): boolean {
    try {
        return window.localStorage.getItem(ADVANCED) === '1';
    } catch {
        return false;
    }
}

function writeAdvanced(value: boolean): void {
    try {
        window.localStorage.setItem(ADVANCED, value ? '1' : '0');
    } catch {
        // The choice only lasts until the page is left then.
    }
}
