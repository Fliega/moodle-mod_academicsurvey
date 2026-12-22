import type {ReactNode} from 'react';
import type {MessageAction, Quota, WebhookAction} from '../types/schema';
import {elementId, useBuilder, useTexts} from './context';
import {nextKey} from './edit';
import {EntryProblems} from './EntryProblems';
import {IconButton, NumberField, Section, SelectField, TextField} from './fields';
import {namesBefore} from './names';
import {RuleEditor} from './RuleEditor';

const LIMIT_ACTIONS = ['close_survey', 'skip_to_end', 'hide_branch'] as const satisfies readonly Quota['action'][];
const MAX_LIMITS = 20;
const MAX_ACTIONS = 50;

interface EntryProps {
    title: string;
    path: string;
    onRemove: () => void;
    children: ReactNode;
}

function Entry({title, path, onRemove, children}: EntryProps) {
    const t = useTexts();
    return (
        <div role="group" aria-label={title} className="as:flex as:flex-col as:gap-2 as:rounded as:border as:border-line as:p-2">
            <div className="as:flex as:items-center as:justify-between as:gap-2">
                <strong>{title}</strong>
                <IconButton icon="fa-trash" label={t('entrydelete', title)} onClick={onRemove} />
            </div>
            {children}
            <EntryProblems path={path} />
        </div>
    );
}

/** What happens when there are enough responses. */
export function Limits() {
    const {survey, change} = useBuilder();
    const t = useTexts();
    const list = survey.quotas ?? [];
    const add = (): void => change(old => ({
        ...old,
        quotas: [...list, {
            key: nextKey('limit', list.map(({key}) => key)), label: t('limit', list.length + 1), target: 100, action: 'close_survey',
        }],
    }));
    return (
        <Section title={t('limits')}>
            <p className="as:mb-0 as:text-sm as:text-muted">{t('limits_hint')}</p>
            {list.map((quota, i) => <LimitEditor key={quota.key} quota={quota} index={i} />)}
            <button type="button" className="btn btn-secondary btn-sm as:self-start" disabled={list.length >= MAX_LIMITS} onClick={add}>
                {t('limitadd')}
            </button>
        </Section>
    );
}

function LimitEditor({quota, index}: {quota: Quota; index: number}) {
    const {survey, data, change} = useBuilder();
    const t = useTexts();
    const list = survey.quotas ?? [];
    const update = (part: Partial<Quota>): void => change(
        old => ({...old, quotas: list.with(index, {...quota, ...part})}),
        elementId(quota.key, Object.keys(part)[0] ?? ''),
    );
    const status = data.limits.find(({key}) => key === quota.key);
    const pages = survey.pages.map(({id, title}, i) => ({id, name: [t('page', i + 1), title].filter(Boolean).join(': ')}));
    const names = namesBefore(survey, quota.action === 'hide_branch' && quota.page ? {page: quota.page} : 'end');
    return (
        <Entry
            title={t('limit', index + 1)} path={`quotas.${index}`}
            onRemove={() => change(old => ({...old, quotas: list.filter(other => other !== quota)}))}
        >
            {status && (
                <div className="as:text-sm">
                    {status.isfull && <strong className="as:me-2">{t('limitfull')}</strong>}
                    {status.taken === null ? t('limittaken_hidden') : t('limittaken', {taken: status.taken, target: quota.target})}
                </div>
            )}
            <div className="as:flex as:flex-wrap as:items-end as:gap-2">
                <TextField label={t('limitname')} value={quota.label} maxLength={255} onChange={label => update({label})} />
                <NumberField
                    label={t('limittarget')} value={quota.target} min={1} max={1000000} isWhole
                    onChange={target => target !== undefined && update({target})}
                />
            </div>
            <div className="as:flex as:flex-wrap as:items-end as:gap-2">
                <SelectField<Quota['action']>
                    label={t('limitaction')} value={quota.action} items={LIMIT_ACTIONS.map(id => ({id, name: t(`limitaction_${id}`)}))}
                    onChange={action => update({action, page: action === 'hide_branch' ? survey.pages.at(-1)?.id : undefined})}
                />
                {quota.action === 'hide_branch' && (
                    <SelectField label={t('limitpage')} value={quota.page ?? ''} items={pages} onChange={page => update({page})} />
                )}
            </div>
            <Section title={t('limitrule')}>
                <RuleEditor rule={quota.rule} names={names} always="limitalways" matches="limitmatch" onChange={rule => update({rule})} />
            </Section>
        </Entry>
    );
}

/** Messages to staff, and data for other servers. */
export function Actions() {
    const {survey, data, change} = useBuilder();
    const t = useTexts();
    const list = survey.actions ?? [];
    const id = nextKey('action', list.map(action => action.id));
    const add = (action: MessageAction | WebhookAction): void => change(old => ({...old, actions: [...list, action]}));
    const [role] = data.recipients;
    const isFull = list.length >= MAX_ACTIONS;
    return (
        <Section title={t('actions')}>
            <p className="as:mb-0 as:text-sm as:text-muted">{t('actions_hint')} {!data.named && t('actions_unnamed')}</p>
            {!role && <p className="as:mb-0 as:text-sm as:text-muted">{t('messages_norole')}</p>}
            {list.map((action, i) => <ActionEditor key={action.id} action={action} index={i} />)}
            <div className="as:flex as:flex-wrap as:gap-2">
                <button
                    type="button" className="btn btn-secondary btn-sm" disabled={!role || isFull}
                    onClick={() => role && add({id, type: 'moodle_message', targetRole: role.id, subject: '', body: ''})}
                >
                    {t('messageadd')}
                </button>
                {data.webhooks && (
                    <button type="button" className="btn btn-secondary btn-sm" disabled={isFull} onClick={() => add({id, type: 'webhook', url: ''})}>
                        {t('webhookadd')}
                    </button>
                )}
            </div>
        </Section>
    );
}

function ActionEditor({action, index}: {action: MessageAction | WebhookAction; index: number}) {
    const {survey, data, change} = useBuilder();
    const t = useTexts();
    const list = survey.actions ?? [];
    const update = (part: Partial<MessageAction> | Partial<WebhookAction>): void => change(
        old => ({...old, actions: list.with(index, {...action, ...part} as MessageAction | WebhookAction)}),
        elementId(action.id, Object.keys(part)[0] ?? ''),
    );
    const names = namesBefore(survey, 'end');
    return (
        <Entry
            title={t(action.type === 'webhook' ? 'webhook' : 'message', index + 1)} path={`actions.${index}`}
            onRemove={() => change(old => ({...old, actions: list.filter(other => other !== action)}))}
        >
            {action.type === 'webhook' ? (
                <TextField
                    label={t('webhookurl')} hint={t(data.named ? 'webhookurl_hint' : 'webhookurl_unnamed')} value={action.url}
                    maxLength={1000} placeholder="https://" onChange={url => update({url: url.trim()})}
                />
            ) : <MessageFields action={action} update={update} />}
            <Section title={t('actionrule')}>
                <RuleEditor
                    rule={action.triggerIf} names={names} always="actionalways" matches="actionmatch"
                    onChange={triggerIf => update({triggerIf})}
                />
            </Section>
        </Entry>
    );
}

function MessageFields({action, update}: {action: MessageAction; update: (part: Partial<MessageAction>) => void}) {
    const {survey, data} = useBuilder();
    const t = useTexts();
    // Without names, a message is about several people.
    const placeholders = data.named
        ? [...data.fields, ...namesBefore(survey, 'end').map(({name, label}) => ({id: name, name: label}))]
        : data.fields.filter(({id}) => id.startsWith('course.'));
    return (
        <>
            <SelectField label={t('messagerole')} value={action.targetRole} items={data.recipients} onChange={targetRole => update({targetRole})} />
            <TextField label={t('messagesubject')} value={action.subject} maxLength={255} onChange={subject => update({subject})} />
            <TextField label={t('messagebody')} value={action.body} maxLength={5000} rows={3} onChange={body => update({body})} />
            <SelectField
                label={t('messageplaceholder')} hint={t('messageplaceholder_hint')} value=""
                items={[{id: '', name: t('choose')}, ...placeholders]}
                onChange={name => name && update({body: `${action.body.trimEnd()} {{${name}}}`.trimStart()})}
            />
        </>
    );
}
