import {useEffect, useId, useState, type KeyboardEvent} from 'react';
import {messageOf} from '../builder/client';
import {SelectField} from '../builder/fields';
import {useStrings} from '../strings';
import type {Comment, Comments, Filter, Overview, ReportClient, Tag} from './client';
import {useLoaded} from './useLoaded';
import {canRead, firstToRead, itemMenu, knownTag, recount, toggleTag} from './values';

/** Tags that have a number key and a button at every text. */
const QUICK_TAGS = 9;

interface Props {
    overview: Overview;
    client: ReportClient;
    filter: Filter;
    /** Item whose texts are shown. Empty for the first one. */
    item: string;
    onItem: (item: string) => void;
}

export function CommentsTab({overview, client, filter, item, onItem}: Props) {
    const t = useStrings();
    const items = itemMenu(overview.questions, canRead);
    const chosen = item || firstToRead(overview.questions);
    if (overview.total === 0 || chosen === '') {
        return <p className="alert alert-info">{t(overview.total === 0 ? 'report:empty' : 'report:nocomments')}</p>;
    }
    return (
        <>
            <div className="as:mb-3">
                <SelectField label={t('report:question')} value={chosen} items={items} onChange={onItem} />
            </div>
            <List key={JSON.stringify([chosen, filter])} client={client} filter={filter} item={chosen} />
        </>
    );
}

function List({client, filter, item}: {client: ReportClient; filter: Filter; item: string}) {
    const t = useStrings();
    const [tag, setTag] = useState('');
    const [page, setPage] = useState(0);
    const {data, error, isLoading} = useLoaded(JSON.stringify([tag, page]), () => client.comments(filter, item, tag, page));
    if (error !== null) {
        return <p className="alert alert-danger" role="alert">{t('report:loaderror')} {error}</p>;
    }
    if (!data) {
        return <p role="status">{t('report:loading')}</p>;
    }
    if (data.status !== 'ready') {
        return (
            <p className="alert alert-info">
                {data.status === 'few' ? t('report:fewfiltered', data.limit) : t('report:noanswers')}
            </p>
        );
    }
    const filterBy = (name: string): void => {
        setTag(name);
        setPage(0);
    };
    return (
        <div aria-busy={isLoading}>
            <Page data={data} tag={tag} onTag={filterBy} save={(reference, tags) => client.tag(item, reference, tags)} />
            {data.pages > 1 && (
                <nav aria-label={t('report:pages')} className="as:mt-3 as:flex as:items-center as:gap-3">
                    <button type="button" className="btn btn-secondary" disabled={page === 0} onClick={() => setPage(page - 1)}>
                        {t('report:previous')}
                    </button>
                    <span role="status">{t('report:page', {number: page + 1, total: data.pages})}</span>
                    <button
                        type="button" className="btn btn-secondary" disabled={page + 1 >= data.pages}
                        onClick={() => setPage(page + 1)}
                    >
                        {t('report:next')}
                    </button>
                </nav>
            )}
        </div>
    );
}

interface PageProps {
    data: Comments;
    /** Tag that the shown texts have. Empty for all texts. */
    tag: string;
    onTag: (tag: string) => void;
    save: (reference: string, tags: string[]) => Promise<string[]>;
}

function Page({data, tag, onTag, save}: PageProps) {
    const t = useStrings();
    const [comments, setComments] = useState(data.comments);
    const [tags, setTags] = useState(data.tags);
    const [failure, setFailure] = useState<string | null>(null);
    const hintId = useId();
    const listId = useId();
    useEffect(() => {
        setComments(data.comments);
        setTags(data.tags);
    }, [data]);

    const change = async(comment: Comment, wanted: string[]): Promise<void> => {
        setFailure(null);
        try {
            const stored = await save(comment.reference, wanted);
            setComments(current => current.map(other => other.reference === comment.reference ? {...other, tags: stored} : other));
            setTags(current => recount(current, comment.tags, stored));
        } catch (error) {
            setFailure(messageOf(error));
        }
    };
    return (
        <>
            {tags.length > 0 && (
                <div role="group" aria-label={t('report:tagfilter')} className="as:mb-3 as:flex as:flex-wrap as:gap-2">
                    <TagButton isOn={tag === ''} onClick={() => onTag('')}>{t('report:alltags')}</TagButton>
                    {tags.map(({name, count}) => (
                        <TagButton key={name} isOn={tag === name} onClick={() => onTag(name)}>{name} ({count})</TagButton>
                    ))}
                </div>
            )}
            <p id={hintId} className="as:mb-3 as:text-sm as:text-muted">{t('report:taghint')}</p>
            {failure !== null && <p className="alert alert-danger" role="alert">{t('report:tagerror')} {failure}</p>}
            <datalist id={listId}>{tags.map(({name}) => <option key={name} value={name} />)}</datalist>
            <ul className="list-unstyled as:mb-0 as:flex as:flex-col as:gap-3">
                {comments.map((comment, i) => (
                    <li key={comment.reference}>
                        <Entry
                            comment={comment} tags={tags} hintId={hintId} listId={listId}
                            name={t('report:comment', {number: i + 1, total: comments.length})}
                            onChange={wanted => change(comment, wanted)}
                        />
                    </li>
                ))}
            </ul>
        </>
    );
}

interface EntryProps {
    comment: Comment;
    tags: Tag[];
    name: string;
    hintId: string;
    listId: string;
    onChange: (tags: string[]) => Promise<void>;
}

function Entry({comment, tags, name, hintId, listId, onChange}: EntryProps) {
    const t = useStrings();
    const [text, setText] = useState('');
    const [isSaving, setIsSaving] = useState(false);
    const quick = tags.slice(0, QUICK_TAGS).map(tag => tag.name);
    const shown = [...quick, ...comment.tags.filter(tag => !quick.includes(tag))];

    const toggle = async(tag: string): Promise<void> => {
        if (!isSaving) {
            setIsSaving(true);
            await onChange(toggleTag(comment.tags, tag));
            setIsSaving(false);
        }
    };
    const add = (): void => {
        const tag = knownTag(tags, text);
        setText('');
        if (tag !== '' && !comment.tags.includes(tag)) {
            void toggle(tag);
        }
    };
    // Only while the text itself has the focus, so typing a new tag does nothing else.
    const press = (event: KeyboardEvent<HTMLDivElement>): void => {
        if (event.target !== event.currentTarget || event.ctrlKey || event.metaKey || event.altKey) {
            return;
        }
        const tag = /^[1-9]$/.test(event.key) ? quick[Number(event.key) - 1] : undefined;
        const item = event.currentTarget.parentElement;
        const next = {ArrowDown: item?.nextElementSibling, ArrowUp: item?.previousElementSibling}[event.key]?.firstElementChild;
        if (tag !== undefined) {
            event.preventDefault();
            void toggle(tag);
        } else if (next instanceof HTMLElement) {
            event.preventDefault();
            next.focus();
        }
    };
    return (
        <div
            role="group" aria-label={name} aria-describedby={hintId} tabIndex={0} onKeyDown={press} data-academicsurvey-comment=""
            className="as:rounded-md as:border as:border-solid as:border-line as:p-3"
        >
            {comment.url
                ? <p className="as:mb-2"><a href={comment.url}>{comment.text}</a></p>
                : <p className="as:mb-2 as:break-words as:whitespace-pre-wrap">{comment.text}</p>}
            <div className="as:flex as:flex-wrap as:items-center as:gap-2">
                {shown.map((tag, i) => (
                    <TagButton key={tag} isOn={comment.tags.includes(tag)} onClick={() => toggle(tag)}>
                        {i < quick.length && <small aria-hidden="true">{i + 1} </small>}{tag}
                    </TagButton>
                ))}
                <form
                    className="as:flex as:gap-2"
                    onSubmit={event => {
                        event.preventDefault();
                        add();
                    }}
                >
                    <input
                        type="text" className="form-control form-control-sm as:w-36" value={text} maxLength={50} list={listId}
                        aria-label={t('report:newtag')} placeholder={t('report:newtag')}
                        onChange={event => setText(event.target.value)}
                    />
                    <button type="submit" className="btn btn-secondary btn-sm">{t('report:addtag')}</button>
                </form>
            </div>
        </div>
    );
}

function TagButton({isOn, onClick, children}: {isOn: boolean; onClick: () => void; children: React.ReactNode}) {
    return (
        <button
            type="button" aria-pressed={isOn} onClick={onClick}
            className={`btn btn-sm ${isOn ? 'btn-primary' : 'btn-outline-secondary'}`}
        >
            {children}
        </button>
    );
}
