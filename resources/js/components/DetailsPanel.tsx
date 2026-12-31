import { Link, usePage } from '@inertiajs/react'
import { Download, EllipsisVertical, Pin, RotateCcw, Trash2, Upload, X } from 'lucide-react'
import { useCallback, useEffect, useRef, useState, type FormEvent } from 'react'
import { api } from '@/lib/api'
import { count, fullDate, size, t, when } from '@/lib/i18n'
import { canWrite, kindNames, kindOf } from '@/lib/kinds'
import { failed, toast } from '@/lib/toast'
import type { Details, Event, Item, Remark, Shared, Version } from '@/lib/types'
import { upload } from '@/lib/uploads'
import { refresh } from './actions'
import { Avatar, KindIcon, Menu, type MenuEntry } from './ui'

type Tab = 'details' | 'comments' | 'versions' | 'activity'

export function DetailsPanel({ item, onClose, onShare, start = 'details' }: { item: Item; onClose: () => void; onShare?: () => void; start?: Tab }) {
    const [tab, setTab] = useState<Tab>(start)
    const [details, setDetails] = useState<Details | null>(null)
    const load = useCallback(() => api<Details>('GET', `/items/${item.id}`).then(setDetails, failed), [item.id])
    useEffect(() => { setDetails(null); void load() }, [load, item.modified, item.name, item.version, item.shared])
    const tabs: [Tab, string][] = [['details', 'Details'], ['comments', 'Comments'], ...(item.folder ? [] : [['versions', 'Versions'] as [Tab, string]]), ['activity', 'History']]
    const shown = item.folder && tab === 'versions' ? 'details' : tab
    return (
        <aside className="details" aria-label={t('About "{name}"', { name: item.name })}>
            <header><KindIcon item={item} /><h2>{item.name}</h2><button className="icon-button" onClick={onClose} aria-label={t('Close the details')}><X /></button></header>
            <div className="tabs" role="tablist">{tabs.map(([key, label]) => <button key={key} role="tab" aria-selected={shown === key} onClick={() => setTab(key)}>{t(label)}</button>)}</div>
            <div className="tab" role="tabpanel">
                {shown === 'comments' ? <Comments item={item} />
                    : !details ? <p className="loading">{t('Loading')}</p>
                    : shown === 'versions' ? <Versions item={item} versions={details.versions} reload={load} />
                    : shown === 'activity' ? <Activity events={details.activity} />
                    : <Facts details={details} onShare={onShare} />}
            </div>
        </aside>
    )
}

function Facts({ details, onShare }: { details: Details; onShare?: () => void }) {
    const { item } = details
    const [text, setText] = useState(details.description ?? '')
    const save = () => { if (text !== (details.description ?? '')) api('PATCH', `/items/${item.id}`, { description: text || null }).then(() => toast(t('Saved.')), failed) }
    const people = [details.owner.name, ...details.people.map(p => p.name ?? p.email)]
    return (
        <>
            {item.thumbnail && <img className="details-picture" src={item.thumbnail} alt="" />}
            <section>
                <h3>{t('Who can open it')}</h3>
                <div className="faces">{people.slice(0, 6).map((p, i) => <Avatar key={i} name={p} title={p ?? ''} />)}{people.length > 6 && <span>+{people.length - 6}</span>}
                    {onShare && item.role !== null && <button className="button small" onClick={onShare}>{details.canShare ? t('Share') : t('See who')}</button>}</div>
                <p className="hint">{details.links.length ? t('Anybody who has the link can open this') : people.length > 1 ? count('Shared with {n} person', 'Shared with {n} people', people.length - 1) : t('Only you')}</p>
            </section>
            <dl className="facts">
                <div><dt>{t('Kind')}</dt><dd>{t(kindNames[kindOf(item)])}</dd></div>
                <div><dt>{t('Size')}</dt><dd>{details.content ? `${size(details.content.size)}, ${count('{n} file', '{n} files', details.content.files)}` : size(item.size)}</dd></div>
                {item.width && <div><dt>{t('Picture')}</dt><dd>{item.width} × {item.height}</dd></div>}
                <div><dt>{t('Location')}</dt><dd>{details.place ? <Link href={`/folders/${details.place.id}`}>{details.place.name}</Link> : item.owner.me ? <Link href="/drive">{t('My Drive')}</Link> : t('Shared with me')}</dd></div>
                <div><dt>{t('Owner')}</dt><dd>{item.owner.me ? t('Me') : item.owner.name}</dd></div>
                <div><dt>{t('Modified')}</dt><dd>{fullDate(item.modified)}{item.editor && <> · {item.editor}</>}</dd></div>
                <div><dt>{t('Added')}</dt><dd>{fullDate(item.created)}</dd></div>
            </dl>
            <section className="field">
                <label htmlFor="description">{t('Description')}</label>
                <textarea id="description" rows={3} value={text} onChange={e => setText(e.target.value)} onBlur={save} readOnly={!canWrite(item) || !!item.trashed} placeholder={canWrite(item) ? t('Add a description') : t('None')} />
            </section>
        </>
    )
}

function Versions({ item, versions, reload }: { item: Item; versions: Version[]; reload: () => void }) {
    const input = useRef<HTMLInputElement>(null)
    const [menu, setMenu] = useState<{ x: number; y: number; items: MenuEntry[] } | null>(null)
    const writes = canWrite(item) && !item.trashed
    const act = (work: Promise<unknown>, text: string) => work.then(() => { toast(text); reload(); refresh() }, failed)
    const options = (v: Version, current: boolean): MenuEntry[] => [
        { label: t('Download'), icon: Download, href: `/items/${item.id}/versions/${v.id}` },
        ...(writes && !current ? [{ label: t('Make this the current one'), icon: RotateCcw, onClick: () => act(api('POST', `/items/${item.id}/versions/${v.id}/restore`), t('The older version is back')) }] : []),
        ...(writes ? [{ label: t('Keep for good'), icon: Pin, checked: v.keep, onClick: () => act(api('PATCH', `/items/${item.id}/versions/${v.id}`, { keep: !v.keep }), t('Saved.')) }] : []),
        ...(writes && !current ? ['line' as const, { label: t('Delete this version'), icon: Trash2, danger: true, onClick: () => act(api('DELETE', `/items/${item.id}/versions/${v.id}`), t('Version deleted')) }] : []),
    ]
    return (
        <>
            {writes && <><button className="button small" onClick={() => input.current?.click()}><Upload />{t('Upload a new version')}</button>
                <input ref={input} type="file" hidden onChange={e => { if (e.target.files?.[0]) upload([{ file: e.target.files[0], path: [] }], null, item.id); e.target.value = '' }} /></>}
            <p className="hint">{t('Older versions go after 30 days, unless you keep them.')}</p>
            <ol className="versions">
                {versions.map((v, i) => (
                    <li key={v.id}><span><strong>{i === 0 ? t('Current version') : fullDate(v.at)}</strong><small>{i === 0 && `${fullDate(v.at)} · `}{v.by ?? t('Somebody')} · {size(v.size)}</small></span>
                        {v.keep && <Pin className="kept" aria-label={t('Kept for good')} />}
                        <button className="icon-button" aria-label={t('More')} onClick={e => { const b = e.currentTarget.getBoundingClientRect(); setMenu({ x: b.right - 200, y: b.bottom, items: options(v, i === 0) }) }}><EllipsisVertical /></button></li>
                ))}
            </ol>
            {menu && <Menu at={menu} items={menu.items} onClose={() => setMenu(null)} />}
        </>
    )
}

const sentences: Record<string, string> = {
    created: '{by} made this folder', uploaded: '{by} added this file', updated: '{by} uploaded a new version', version_restored: '{by} brought back an older version',
    renamed: '{by} renamed it from "{from}" to "{to}"', moved: '{by} moved it to "{to}"', trashed: '{by} put it in the trash', restored: '{by} took it out of the trash',
    shared: '{by} shared it with {with}', unshared: '{by} stopped sharing it with {with}', link_on: '{by} opened it to everybody with the link', link_off: '{by} closed the link', commented: '{by} wrote a comment',
}

function Activity({ events }: { events: Event[] }) {
    if (!events.length) return <p className="empty">{t('Nothing yet')}</p>
    return <ol className="activity">{events.map(e => <li key={e.id}><Avatar name={e.by} /><span>{t(sentences[e.action] ?? e.action, { ...e.data, to: e.data.to ?? t('My Drive'), by: e.by ?? t('Somebody') })}<time dateTime={e.at} title={fullDate(e.at)}>{when(e.at)}</time></span></li>)}</ol>
}

function Comments({ item }: { item: Item }) {
    const { me } = usePage<Shared>().props
    const [list, setList] = useState<Remark[] | null>(null)
    const load = useCallback(() => api<Remark[]>('GET', `/items/${item.id}/comments`).then(setList, failed), [item.id])
    useEffect(() => { setList(null); void load() }, [load])
    const may = item.role !== 'reader' && !item.trashed
    const act = (work: Promise<unknown>) => work.then(load, failed)
    return (
        <div className="comments">
            {may && <Write key={item.id} name={me?.name ?? ''} onSend={body => act(api('POST', `/items/${item.id}/comments`, { body }))} label={t('Write a comment')} />}
            {list?.length === 0 && <p className="empty">{t('No comments yet')}</p>}
            {list?.map(c => (
                <article key={c.id} data-resolved={c.resolved || undefined}>
                    <One remark={c} onDelete={() => act(api('DELETE', `/comments/${c.id}`))} canDelete={c.mine || item.role === 'owner'} />
                    {c.replies?.map(r => <One key={r.id} remark={r} onDelete={() => act(api('DELETE', `/comments/${r.id}`))} canDelete={r.mine || item.role === 'owner'} />)}
                    {may && <footer><button className="text-button" onClick={() => act(api('PATCH', `/comments/${c.id}`, { resolved: !c.resolved }))}>{c.resolved ? t('Open again') : t('Mark as done')}</button></footer>}
                    {may && !c.resolved && <Write name={me?.name ?? ''} small onSend={body => act(api('POST', `/items/${item.id}/comments`, { body, parent: c.id }))} label={t('Answer')} />}
                </article>
            ))}
        </div>
    )
}

const One = ({ remark, onDelete, canDelete }: { remark: Remark; onDelete: () => void; canDelete: boolean }) => (
    <div className="remark"><Avatar name={remark.by} /><div><strong>{remark.by}</strong><time dateTime={remark.at} title={fullDate(remark.at)}>{when(remark.at)}</time><p>{remark.body}</p></div>
        {canDelete && <button className="icon-button" onClick={onDelete} aria-label={t('Delete the comment')}><Trash2 /></button>}</div>
)

function Write({ onSend, label, small }: { name: string; onSend: (body: string) => Promise<unknown>; label: string; small?: boolean }) {
    const [text, setText] = useState('')
    const send = async (e: FormEvent) => { e.preventDefault(); if (!text.trim()) return; await onSend(text); setText('') }
    return (
        <form className={small ? 'write small' : 'write'} onSubmit={send}>
            <textarea rows={small ? 1 : 2} value={text} onChange={e => setText(e.target.value)} placeholder={label} aria-label={label} maxLength={5000} onKeyDown={e => { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) void send(e) }} />
            {text.trim() && <button className="button primary small">{t('Send')}</button>}
        </form>
    )
}

