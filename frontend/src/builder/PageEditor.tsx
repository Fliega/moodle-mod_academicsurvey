import {useDroppable} from '@dnd-kit/core';
import {Fragment, useState} from 'react';
import type {Page, QuestionType} from '../types/schema';
import {elementId, useBuilder, useTexts} from './context';
import {createQuestion, insertQuestion, movePage, nextKey, removePage, takenKeys, TYPES, updatePage} from './edit';
import {IconButton, TextField} from './fields';
import {namesBefore} from './names';
import {QuestionEditor} from './QuestionEditor';
import {RuleEditor} from './RuleEditor';

const ICONS: {[type in typeof TYPES[number]]: string} = {
    single_choice: 'fa-circle-dot fa-dot-circle-o', multi_choice: 'fa-square-check fa-check-square-o', likert_matrix: 'fa-table',
    ranked_choice: 'fa-list-ol', repeating_table: 'fa-table-list fa-th-list', hotspot: 'fa-location-dot fa-map-marker', file_upload: 'fa-paperclip',
    nps: 'fa-gauge fa-tachometer', slider: 'fa-sliders', short_text: 'fa-font', long_text: 'fa-align-left', section_info: 'fa-circle-info fa-info-circle',
};

interface PageEditorProps {
    page: Page;
    index: number;
    /** Number of the first question. */
    first: number;
    selected: string | null;
    hasInspector: boolean;
    onSelect: (key: string) => void;
}

export function PageEditor({page, index, first, selected, hasInspector, onSelect}: PageEditorProps) {
    const {survey, data, problems, isAdvanced, change, focus} = useBuilder();
    const t = useTexts();
    const count = survey.pages.length;
    const hasLocked = page.questions.some(({key}) => data.locked.includes(key));
    const own = problems.filter(problem => problem.page === page.id && problem.question === null);
    const shift = (by: 1 | -1): void => {
        change(old => movePage(old, page.id, by));
        focus(elementId(page.id, by > 0 ? 'down' : 'up'));
    };
    return (
        <section aria-label={t('page', index + 1)} className="as:mb-6" data-academicsurvey-page={page.id}>
            <div className="as:mb-1 as:flex as:items-center as:gap-1">
                <span className="as:shrink-0 as:text-muted">{t('page', index + 1)}</span>
                <TextField
                    id={elementId(page.id, 'title')} label={t('pagetitle', index + 1)} hidesLabel value={page.title ?? ''} maxLength={255}
                    placeholder={t('pagetitle_placeholder')}
                    onChange={title => change(old => updatePage(old, page.id, {title: title || undefined}), elementId(page.id, 'title'))}
                />
                {count > 1 && (
                    <>
                        <IconButton id={elementId(page.id, 'up')} icon="fa-arrow-up" label={t('pageup', index + 1)} disabled={index === 0} onClick={() => shift(-1)} />
                        <IconButton id={elementId(page.id, 'down')} icon="fa-arrow-down" label={t('pagedown', index + 1)} disabled={index === count - 1} onClick={() => shift(1)} />
                        <IconButton
                            icon="fa-trash" label={t('pagedelete', index + 1)} disabled={hasLocked}
                            onClick={() => {
                                change(old => removePage(old, page.id));
                                focus(elementId('survey', 'addpage'));
                            }}
                        />
                    </>
                )}
            </div>
            {isAdvanced && index > 0 && (
                <details className="as:mb-1" open={page.visibleIf !== undefined && page.visibleIf !== null}>
                    <summary className="as:text-sm">{t('pagevisibleif')}</summary>
                    <fieldset disabled={hasLocked} className="as:flex as:min-w-0 as:flex-col as:gap-2 as:py-2">
                        <RuleEditor
                            rule={page.visibleIf} names={namesBefore(survey, {page: page.id})}
                            onChange={visibleIf => change(old => updatePage(old, page.id, {visibleIf}), elementId(page.id, 'rule'))}
                        />
                    </fieldset>
                </details>
            )}
            {own.length > 0 && (
                <ul className="as:mb-1 as:list-none as:p-0 as:text-sm as:text-danger">
                    {own.map(({path, text}, i) => <li key={`${path}-${i}`}>{text}</li>)}
                </ul>
            )}
            {page.questions.map((question, i) => (
                <Fragment key={question.key}>
                    <Slot page={page.id} index={i} />
                    <QuestionEditor
                        question={question} number={first + i} isFirst={index === 0 && i === 0}
                        isLast={index === count - 1 && i === page.questions.length - 1}
                        isSelected={selected === question.key} hasInspector={hasInspector && selected === question.key} onSelect={onSelect}
                    />
                </Fragment>
            ))}
            <Slot page={page.id} index={page.questions.length} />
            <AddQuestion page={page} />
        </section>
    );
}

/** Place between two questions where one can be dropped. */
function Slot({page, index}: {page: string; index: number}) {
    const {setNodeRef, isOver} = useDroppable({id: `${page}/${index}`, data: {page, index}});
    return (
        <div ref={setNodeRef} className="as:flex as:h-3 as:items-center" aria-hidden="true">
            <div className={`as:h-1 as:w-full as:rounded-full ${isOver ? 'as:bg-accent' : ''}`} />
        </div>
    );
}

function AddQuestion({page}: {page: Page}) {
    const {survey, data, defaults, change, focus} = useBuilder();
    const t = useTexts();
    const [isOpen, setIsOpen] = useState(false);
    const id = elementId(page.id, 'add');
    const add = (type: QuestionType): void => {
        const key = nextKey('q', takenKeys(survey, data.used));
        change(old => insertQuestion(old, page.id, page.questions.length, createQuestion(type, key, defaults)));
        setIsOpen(false);
        focus(elementId(key, 'label'));
    };
    return (
        <div>
            <button type="button" id={id} className="btn btn-secondary" aria-expanded={isOpen} onClick={() => setIsOpen(!isOpen)}>
                <i className="fa fa-plus as:me-1" aria-hidden="true" />{t('addquestion')}
            </button>
            {isOpen && (
                <div role="group" aria-label={t('type')} className="as:mt-2 as:grid as:gap-2 as:@md:grid-cols-2 as:@2xl:grid-cols-4">
                    {TYPES.map(type => (
                        <button
                            key={type} type="button" onClick={() => add(type)}
                            className="as:flex as:cursor-pointer as:items-center as:gap-2 as:rounded as:border as:border-solid as:border-line as:bg-surface as:p-2 as:text-start as:text-ink as:hover:bg-raised"
                        >
                            <i className={`fa ${ICONS[type]} as:w-5 as:text-center as:text-muted`} aria-hidden="true" />{t(`type_${type}`)}
                        </button>
                    ))}
                </div>
            )}
        </div>
    );
}
