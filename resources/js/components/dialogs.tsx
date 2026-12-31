import { usePage } from '@inertiajs/react'
import { ChevronRight, Copy, FolderPlus, Globe, HardDrive, KeyRound, Link2, Lock, Mail, X } from 'lucide-react'
import { useCallback, useEffect, useId, useRef, useState, type FormEvent, type KeyboardEvent } from 'react'
import { api, ApiError } from '@/lib/api'
import { count, t } from '@/lib/i18n'
import { failed, toast } from '@/lib/toast'
import type { Details, Item, Role, Shared } from '@/lib/types'
import { copyLink, refresh } from './actions'
import { Avatar, Dialog, KindIcon } from './ui'

/** A new folder, or a new name for an item. */
export function NameDialog({ item, parent, onClose, onMade }: { item?: Item; parent?: string | null; onClose: () => void; onMade?: (made: Item) => void }) {
    const [name, setName] = useState(item?.name ?? t('Untitled folder'))
    const [error, setError] = useState<string>()
    const [busy, setBusy] = useState(false)
    const input = useRef<HTMLInputElement>(null)
    const id = useId()
    useEffect(() => {
        const dot = item && !item.folder ? item.name.lastIndexOf('.') : -1
        input.current?.focus()
        input.current?.setSelectionRange(0, dot > 0 ? dot : name.length)
        // eslint-disable-next-line
    }, [])
    const save = async (e: FormEvent) => {
        e.preventDefault()
        setBusy(true)
        try {
            const made = item ? await api<Item>('PATCH', `/items/${item.id}`, { name }) : await api<Item>('POST', '/folders', { name, parent })
            onMade?.(made)
            onClose()
            refresh()
        } catch (error) { setError((error as ApiError).message); setBusy(false) }
    }
    return (
        <Dialog title={item ? t('Rename') : t('New folder')} onClose={onClose}>
            <form className="stack" onSubmit={save}>
                <div className="field"><label htmlFor={id}>{t('Name')}</label><input id={id} ref={input} value={name} onChange={e => setName(e.target.value)} maxLength={255} aria-invalid={!!error} />{error && <p className="error">{error}</p>}</div>
                <footer><button type="button" className="button quiet" onClick={onClose}>{t('Cancel')}</button><button className="button primary" disabled={busy || !name.trim()}>{item ? t('Rename') : t('Make folder')}</button></footer>
            </form>
        </Dialog>
    )
}

export function Confirm({ title, text, action, onYes, onClose }: { title: string; text: string; action: string; onYes: () => void; onClose: () => void }) {
    return (
        <Dialog title={title} onClose={onClose}>
            <p>{text}</p>
            <footer><button className="button quiet" onClick={onClose} autoFocus>{t('Cancel')}</button><button className="button danger" onClick={() => { onClose(); onYes() }}>{action}</button></footer>
        </Dialog>
    )
}

type Step = { id: string | null; name: string }

/** Chooses a folder to move or copy to. */
export function FolderDialog({ items, action, onChoose, onClose }: { items: Item[]; action: 'move' | 'copy'; onChoose: (to: Step) => void; onClose: () => void }) {
    const [path, setPath] = useState<Step[]>([{ id: null, name: t('My Drive') }])
    const [list, setList] = useState<{ folders: Pick<Item, 'id' | 'name' | 'color'>[]; writable: boolean } | null>(null)
    const [naming, setNaming] = useState(false)
    const here = path[path.length - 1]
    const load = useCallback(() => { setList(null); api<typeof list>('GET', `/choose-folder${here.id ? `?in=${here.id}` : ''}`).then(setList, failed) }, [here.id])
    useEffect(load, [load])
    const own = new Set(items.map(i => i.id))
    const already = action === 'move' && items.every(i => i.parent === here.id)
    return (
        <Dialog title={action === 'move' ? count('Move {n} item', 'Move {n} items', items.length) : count('Copy {n} item', 'Copy {n} items', items.length)} onClose={onClose}>
            <nav className="crumbs small" aria-label={t('Path')}>{path.map((p, i) => <span key={p.id ?? 'root'}>{i > 0 && <ChevronRight aria-hidden />}<button onClick={() => setPath(path.slice(0, i + 1))} aria-current={i === path.length - 1 ? 'page' : undefined}>{i === 0 && <HardDrive />}{p.name}</button></span>)}</nav>
            <ul className="choose" aria-busy={!list}>
                {list?.folders.map(f => <li key={f.id}><button disabled={own.has(f.id)} onClick={() => setPath([...path, f])}><KindIcon item={{ ...f, folder: true, mime: '' }} /><span>{f.name}</span><ChevronRight aria-hidden /></button></li>)}
                {list?.folders.length === 0 && <li className="empty">{t('No folders in here')}</li>}
            </ul>
            <footer>
                <button className="button quiet start" onClick={() => setNaming(true)} disabled={!list?.writable}><FolderPlus />{t('New folder')}</button>
                <button className="button quiet" onClick={onClose}>{t('Cancel')}</button>
                <button className="button primary" disabled={!list?.writable || already} onClick={() => { onClose(); onChoose(here) }}>{action === 'move' ? t('Move here') : t('Copy here')}</button>
            </footer>
            {naming && <NameDialog parent={here.id} onClose={() => setNaming(false)} onMade={made => setPath([...path, made])} />}
        </Dialog>
    )
}

const roleNames: Record<Role, string> = { reader: 'Can view', commenter: 'Can comment', writer: 'Can edit', owner: 'Owner' }
const RoleOptions = () => <>{(['reader', 'commenter', 'writer'] as Role[]).map(r => <option key={r} value={r}>{t(roleNames[r])}</option>)}</>

export function ShareDialog({ item, onClose }: { item: Item; onClose: () => void }) {
    const { me } = usePage<Shared>().props
    const [details, setDetails] = useState<Details | null>(null)
    const load = useCallback(() => api<Details>('GET', `/items/${item.id}`).then(setDetails, error => { failed(error); onClose() }), [item.id, onClose])
    useEffect(() => { void load() }, [load])
    const act = async (work: Promise<unknown>) => { try { await work; await load(); refresh() } catch (error) { failed(error) } }

    const link = details?.links.find(l => !l.from), above = details?.links.find(l => l.from)
    return (
        <Dialog title={t('Share "{name}"', { name: item.name })} onClose={onClose} wide>
            {!details ? <p className="loading">{t('Loading')}</p> : (
                <div className="stack">
                    {details.canShare ? <Invite id={item.id} known={details.people.map(p => p.email ?? '')} onDone={() => act(Promise.resolve())} /> : <p className="hint">{t('Only the owner decides who can open this.')}</p>}
                    <section>
                        <h3>{t('People')}</h3>
                        <ul className="people">
                            <li><Avatar name={details.owner.name} /><span><strong>{details.owner.name}</strong><small>{details.owner.email}</small></span><em>{t('Owner')}</em></li>
                            {details.people.map(p => (
                                <li key={p.id}><Avatar name={p.name ?? p.email} />
                                    <span><strong>{p.name ?? p.email}{p.me && ` (${t('you')})`}</strong><small>{p.name ? p.email : t('Invited, has no account yet')}{p.from && ` · ${t('from the folder "{name}"', { name: p.from.name })}`}</small></span>
                                    {details.canShare && !p.from ? (
                                        <select value={p.role} aria-label={t('What {name} can do', { name: p.name ?? p.email ?? '' })} onChange={e => void act(e.target.value === 'none' ? api('DELETE', `/permissions/${p.id}`) : api('PATCH', `/permissions/${p.id}`, { role: e.target.value }))}>
                                            <RoleOptions /><option value="none">{t('Remove access')}</option>
                                        </select>
                                    ) : <em>{t(roleNames[p.role])}</em>}
                                </li>
                            ))}
                        </ul>
                    </section>
                    <section>
                        <h3>{t('Everybody with the link')}</h3>
                        <div className="link-row">
                            {link || above ? <Globe className="on" /> : <Lock />}
                            <span><strong>{link || above ? t('Anybody who has the link can open this') : t('Only the people above can open the link')}</strong>
                                {above && !link && <small>{t('from the folder "{name}"', { name: above.from!.name })}</small>}</span>
                            {details.canShare && me?.canLink && (
                                <select value={link?.role ?? 'none'} aria-label={t('What everybody with the link can do')} onChange={e => void act(e.target.value === 'none' ? (link ? api('DELETE', `/permissions/${link.id}`) : Promise.resolve()) : api('PUT', `/items/${item.id}/link`, { role: e.target.value }))}>
                                    <option value="none">{t('Nothing')}</option><RoleOptions />
                                </select>
                            )}
                        </div>
                        {link && details.canShare && <LinkLimits key={link.id} id={item.id} role={link.role} password={link.password} expires={link.expires} onSave={act} />}
                    </section>
                    <footer><button className="button start" onClick={() => void copyLink(item)}><Link2 />{t('Copy link')}</button><button className="button primary" onClick={onClose}>{t('Done')}</button></footer>
                </div>
            )}
        </Dialog>
    )
}

function LinkLimits({ id, role, password, expires, onSave }: { id: string; role: Role; password: boolean; expires: string | null; onSave: (work: Promise<unknown>) => void }) {
    const [text, setText] = useState('')
    const day = expires ? new Date(new Date(expires).getTime() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10) : ''
    return (
        <div className="limits">
            <form onSubmit={e => { e.preventDefault(); onSave(api('PUT', `/items/${id}/link`, { role, password: text })); setText('') }}>
                <label htmlFor="link-password">{t('Password')}</label>
                {password ? <button type="button" className="button small" onClick={() => onSave(api('PUT', `/items/${id}/link`, { role, password: null }))}><KeyRound />{t('Remove the password')}</button>
                    : <><input id="link-password" type="text" autoComplete="off" value={text} onChange={e => setText(e.target.value)} minLength={4} placeholder={t('None')} /><button className="button small" disabled={text.length < 4}>{t('Set')}</button></>}
            </form>
            <div>
                <label htmlFor="link-end">{t('Works until')}</label>
                <input id="link-end" type="date" value={day} min={new Date(Date.now() + 864e5).toISOString().slice(0, 10)} onChange={e => onSave(api('PUT', `/items/${id}/link`, { role, expires: e.target.value ? new Date(`${e.target.value}T23:59:59`).toISOString() : null }))} />
            </div>
        </div>
    )
}

function Invite({ id, known, onDone }: { id: string; known: string[]; onDone: () => void }) {
    const [chosen, setChosen] = useState<string[]>([])
    const [text, setText] = useState('')
    const [found, setFound] = useState<{ name: string; email: string }[]>([])
    const [role, setRole] = useState<Role>('reader')
    const [message, setMessage] = useState('')
    const [notify, setNotify] = useState(true)
    const [busy, setBusy] = useState(false)
    const list = useId()
    useEffect(() => {
        if (!text.trim()) { setFound([]); return }
        const stop = new AbortController()
        const wait = setTimeout(() => api<typeof found>('GET', `/people?q=${encodeURIComponent(text)}`, undefined, { signal: stop.signal }).then(setFound, () => undefined), 150)
        return () => { clearTimeout(wait); stop.abort() }
    }, [text])
    const add = (email: string) => { if (!chosen.includes(email)) setChosen([...chosen, email]); setText('') }
    const looksRight = /^\S+@\S+\.\S+$/.test(text.trim())
    const options = found.filter(f => !chosen.includes(f.email) && !known.includes(f.email))
    const keys = (e: KeyboardEvent) => {
        if ((e.key === 'Enter' || e.key === ',' || e.key === ' ') && looksRight) { e.preventDefault(); add(text.trim()) }
        else if (e.key === 'Enter' && options[0]) { e.preventDefault(); add(options[0].email) }
        else if (e.key === 'Backspace' && !text) setChosen(chosen.slice(0, -1))
    }
    const send = async (e: FormEvent) => {
        e.preventDefault()
        const emails = looksRight ? [...chosen, text.trim()] : chosen
        if (!emails.length) return
        setBusy(true)
        try {
            await api('POST', `/items/${id}/people`, { emails, role, message: message || null, notify })
            toast(count('Shared with {n} person', 'Shared with {n} people', emails.length))
            setChosen([]); setText(''); setMessage('')
            onDone()
        } catch (error) { failed(error) } finally { setBusy(false) }
    }
    return (
        <form className="invite" onSubmit={send}>
            <div className="invite-row">
                <div className="chips">
                    {chosen.map(email => <span key={email} className="chip">{email}<button type="button" onClick={() => setChosen(chosen.filter(x => x !== email))} aria-label={t('Remove {name}', { name: email })}><X /></button></span>)}
                    <input value={text} onChange={e => setText(e.target.value)} onKeyDown={keys} placeholder={chosen.length ? '' : t('Names or email addresses')} aria-label={t('Names or email addresses')} role="combobox" aria-expanded={options.length > 0} aria-controls={list} autoComplete="off" autoFocus />
                </div>
                <select value={role} onChange={e => setRole(e.target.value as Role)} aria-label={t('What they can do')}><RoleOptions /></select>
            </div>
            {options.length > 0 && <ul id={list} className="options" role="listbox">{options.map(f => <li key={f.email} role="option" aria-selected={false}><button type="button" onClick={() => add(f.email)}><Avatar name={f.name} /><span><strong>{f.name}</strong><small>{f.email}</small></span></button></li>)}</ul>}
            {(chosen.length > 0 || looksRight) && (
                <>
                    <textarea value={message} onChange={e => setMessage(e.target.value)} placeholder={t('A few words, if you like')} aria-label={t('Message')} rows={2} maxLength={2000} disabled={!notify} />
                    <div className="invite-end"><label className="check"><input type="checkbox" checked={notify} onChange={e => setNotify(e.target.checked)} /> <Mail aria-hidden /> {t('Tell them by email')}</label><button className="button primary" disabled={busy}>{t('Share')}</button></div>
                </>
            )}
        </form>
    )
}

export function Keys({ onClose }: { onClose: () => void }) {
    const all: [string, string][] = [['/', 'Search'], ['Shift F', 'New folder'], ['↑ ↓ ← →', 'Select the next item'], ['Enter', 'Open'], ['Ctrl A', 'Select all'], ['N', 'Rename'], ['S', 'Star'], ['D', 'Details'], ['Ctrl X, Ctrl V', 'Move to another folder'], ['Ctrl C, Ctrl V', 'Make a copy'], ['Delete', 'Move to the trash'], ['Esc', 'Clear the selection'], ['?', 'This list']]
    return <Dialog title={t('Keys')} onClose={onClose}><dl className="keys">{all.map(([k, what]) => <div key={k}><dt>{k.split(', ').map(x => <kbd key={x}>{x}</kbd>)}</dt><dd>{t(what)}</dd></div>)}</dl></Dialog>
}

export const CopyBox = ({ text }: { text: string }) => (
    <div className="copy-box"><code>{text}</code><button type="button" className="icon-button" aria-label={t('Copy')} onClick={() => void navigator.clipboard.writeText(text).then(() => toast(t('Copied')))}><Copy /></button></div>
)
