import { Link, router, usePage } from '@inertiajs/react'
import { Clock, FolderPlus, FolderUp, HardDrive, Languages, LogOut, Menu as MenuIcon, Moon, Plus, Search, Settings, ShieldCheck, SlidersHorizontal, Star, Sun, Trash2, Upload, Users, X, type LucideIcon } from 'lucide-react'
import { createContext, useContext, useEffect, useRef, useState, type DragEvent, type FormEvent, type ReactNode } from 'react'
import { size, t } from '@/lib/i18n'
import { dismiss, toast, useToasts } from '@/lib/toast'
import { fromInput, upload } from '@/lib/uploads'
import type { Shared } from '@/lib/types'
import { move, trash } from './actions'
import { dragged, hasItems } from './drag'
import { NameDialog } from './dialogs'
import { UploadTray } from './UploadTray'
import { Avatar, Dialog, Mark, Menu, Meter, type MenuEntry } from './ui'

/** The folder where new things go. */
export interface Here { id: string | null; name: string; writable: boolean }
export const HereContext = createContext<Here>({ id: null, name: '', writable: true })

const places: { href: string; icon: LucideIcon; label: string; drop?: 'root' | 'trash' }[] = [
    { href: '/drive', icon: HardDrive, label: 'My Drive', drop: 'root' },
    { href: '/shared', icon: Users, label: 'Shared with me' },
    { href: '/recent', icon: Clock, label: 'Recent' },
    { href: '/starred', icon: Star, label: 'Starred' },
    { href: '/trash', icon: Trash2, label: 'Trash', drop: 'trash' },
]

export function toggleTheme() {
    const dark = document.documentElement.dataset.theme !== 'dark'
    document.documentElement.dataset.theme = dark ? 'dark' : ''
    try { localStorage.setItem('theme', dark ? 'dark' : 'light') } catch { /* private window */ }
}

export const switchLanguage = (locale: 'en' | 'bn') => router.post('/locale', { locale: locale === 'en' ? 'bn' : 'en' }, { preserveScroll: true, onSuccess: () => location.reload() })

export function Shell({ here = { id: null, name: '', writable: true }, q = '', children }: { here?: Here; q?: string; children: ReactNode }) {
    const { props: { me, app, locale, notice }, url } = usePage<Shared>()
    const [open, setOpen] = useState(false)
    const [menu, setMenu] = useState<{ x: number; y: number; items: MenuEntry[] } | null>(null)
    const [naming, setNaming] = useState(false)
    const files = useRef<HTMLInputElement>(null), folder = useRef<HTMLInputElement>(null)
    useEffect(() => { setOpen(false) }, [url])
    useEffect(() => { if (notice) toast(notice) }, [notice])

    const below = (e: React.MouseEvent, items: MenuEntry[]) => {
        const box = e.currentTarget.getBoundingClientRect()
        setMenu({ x: box.left, y: box.bottom + 6, items })
    }
    const make: MenuEntry[] = [
        { label: t('New folder'), icon: FolderPlus, keys: 'Shift F', onClick: () => setNaming(true) }, 'line',
        { label: t('Upload files'), icon: Upload, onClick: () => files.current?.click() },
        { label: t('Upload a folder'), icon: FolderUp, onClick: () => folder.current?.click() },
    ]
    useEffect(() => {
        const keys = (e: globalThis.KeyboardEvent) => {
            if ((e.target as HTMLElement).closest('input, textarea, select, dialog, [role=menu]')) return
            if (e.key === 'F' && e.shiftKey && here.writable) { e.preventDefault(); setNaming(true) }
            if (e.key === '/') { e.preventDefault(); document.querySelector<HTMLInputElement>('#search')?.focus() }
        }
        addEventListener('keydown', keys)
        return () => removeEventListener('keydown', keys)
    }, [here.writable])

    return (
        <HereContext value={here}>
            <div className="shell" data-open={open || undefined}>
                <a className="skip" href="#main">{t('Skip to the content')}</a>
                <aside className="door">
                    <Link href="/drive" className="brand"><Mark /><span>{app}</span></Link>
                    {me && <button className="new" onClick={e => below(e, make)} disabled={!here.writable} title={here.writable ? undefined : t('You can only view this folder.')}><Plus />{t('New')}</button>}
                    <nav aria-label={t('Places')}>
                        {me && places.map(p => <Place key={p.href} {...p} active={url.split('?')[0] === p.href} />)}
                    </nav>
                    {me && (
                        <Link href="/storage" className="room" aria-label={t('Storage')}>
                            {me.quota !== null && <Meter value={me.usage} max={me.quota} />}
                            <span>{me.quota === null ? t('{used} in use', { used: size(me.usage) }) : t('{used} of {all} in use', { used: size(me.usage), all: size(me.quota) })}</span>
                        </Link>
                    )}
                </aside>
                <div className="veil" onClick={() => setOpen(false)} />
                <header className="top">
                    {me && <button className="icon-button only-small" onClick={() => setOpen(true)} aria-label={t('Menu')}><MenuIcon /></button>}
                    {me ? <SearchBox q={q} /> : <Link href="/" className="brand"><Mark /><span>{app}</span></Link>}
                    <div className="top-end">
                        <button className="icon-button" onClick={toggleTheme} aria-label={t('Light or dark')} title={t('Light or dark')}><Sun className="when-dark" /><Moon className="when-light" /></button>
                        <button className="icon-button language" onClick={() => switchLanguage(locale)} aria-label={locale === 'en' ? 'বাংলা' : 'English'} title={locale === 'en' ? 'বাংলা' : 'English'}><Languages /></button>
                        {me ? (
                            <button className="account" aria-label={t('Account of {name}', { name: me.name })} onClick={e => below(e, [
                                { label: t('Settings'), icon: Settings, onClick: () => router.visit('/settings') },
                                ...(me.admin ? [{ label: t('Administration'), icon: ShieldCheck, onClick: () => router.visit('/admin') }] : []), 'line',
                                { label: t('Sign out'), icon: LogOut, onClick: () => router.post('/logout') },
                            ])}><Avatar name={me.name} /></button>
                        ) : <Link href="/login" className="button">{t('Sign in')}</Link>}
                    </div>
                </header>
                <main id="main" tabIndex={-1}>{children}</main>
            </div>
            <input ref={files} type="file" multiple hidden onChange={e => { if (e.target.files) upload(fromInput(e.target.files), here.id); e.target.value = '' }} data-testid="files" />
            <input ref={folder} type="file" hidden {...{ webkitdirectory: '' }} onChange={e => { if (e.target.files) upload(fromInput(e.target.files), here.id); e.target.value = '' }} />
            {menu && <Menu at={menu} items={menu.items} onClose={() => setMenu(null)} />}
            {naming && <NameDialog parent={here.id} onClose={() => setNaming(false)} />}
            <UploadTray />
            <Toasts />
        </HereContext>
    )
}

function Place({ href, icon: Icon, label, active, drop }: { href: string; icon: LucideIcon; label: string; active: boolean; drop?: 'root' | 'trash' }) {
    const [over, setOver] = useState(false)
    const target = drop ? {
        onDragOver: (e: DragEvent) => { if (hasItems(e)) { e.preventDefault(); setOver(true) } },
        onDragLeave: () => setOver(false),
        onDrop: (e: DragEvent) => {
            setOver(false)
            const items = dragged(e)
            if (!items.length) return
            e.preventDefault()
            if (drop === 'trash') void trash(items)
            else void move(items, { id: null, name: t('My Drive') })
        },
    } : {}
    return <Link href={href} className={over ? 'over' : undefined} aria-current={active ? 'page' : undefined} {...target}><Icon /><span>{t(label)}</span></Link>
}

function SearchBox({ q }: { q: string }) {
    const [text, setText] = useState(q)
    const [filters, setFilters] = useState(false)
    useEffect(() => setText(q), [q])
    const go = (to: string) => router.get('/search', { q: to }, { preserveState: true })
    return (<>
        <form className="search" role="search" onSubmit={e => { e.preventDefault(); if (text.trim()) go(text.trim()) }}>
            <button className="icon-button" aria-label={t('Search')}><Search /></button>
            <input id="search" type="search" value={text} onChange={e => setText(e.target.value)} placeholder={t('Search names and contents')} aria-label={t('Search names and contents')} autoComplete="off" />
            {text && <button type="button" className="icon-button" onClick={() => { setText(''); if (q) router.visit('/drive') }} aria-label={t('Clear the search')}><X /></button>}
            <button type="button" className="icon-button" onClick={() => setFilters(true)} aria-label={t('Search filters')} title={t('Search filters')}><SlidersHorizontal /></button>
        </form>
        {filters && <Filters text={text} onClose={() => setFilters(false)} onSearch={to => { setFilters(false); go(to) }} />}
    </>)
}

function Filters({ text, onClose, onSearch }: { text: string; onClose: () => void; onSearch: (q: string) => void }) {
    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault()
        const data = Object.fromEntries(new FormData(e.currentTarget)) as Record<string, string>
        const parts = [data.words.trim(), data.type && `type:${data.type}`, data.owner, data.after && `after:${data.after}`, data.before && `before:${data.before}`, data.starred && 'is:starred']
        const q = parts.filter(Boolean).join(' ')
        if (q) onSearch(q)
    }
    const words = text.replace(/(-?)(type|owner|is|in|before|after):("[^"]*"|\S+)/g, '').replace(/\s+/g, ' ').trim()
    return (
        <Dialog title={t('Search filters')} onClose={onClose}>
            <form className="stack" onSubmit={submit}>
                <div className="field"><label htmlFor="f-words">{t('Words')}</label><input id="f-words" name="words" defaultValue={words} autoFocus /></div>
                <div className="field"><label htmlFor="f-type">{t('Kind')}</label>
                    <select id="f-type" name="type">
                        <option value="">{t('Any')}</option>
                        {[['folder', 'Folder'], ['document', 'Document'], ['spreadsheet', 'Spreadsheet'], ['presentation', 'Presentation'], ['pdf', 'PDF'], ['image', 'Picture'], ['video', 'Video'], ['audio', 'Sound'], ['archive', 'Archive']].map(([v, l]) => <option key={v} value={v}>{t(l)}</option>)}
                    </select></div>
                <div className="field"><label htmlFor="f-owner">{t('Owner')}</label>
                    <select id="f-owner" name="owner"><option value="">{t('Anybody')}</option><option value="owner:me">{t('Me')}</option><option value="-owner:me">{t('Somebody else')}</option></select></div>
                <div className="two">
                    <div className="field"><label htmlFor="f-after">{t('Modified from')}</label><input id="f-after" name="after" type="date" /></div>
                    <div className="field"><label htmlFor="f-before">{t('Modified before')}</label><input id="f-before" name="before" type="date" /></div>
                </div>
                <label className="check"><input type="checkbox" name="starred" /> {t('With a star')}</label>
                <footer><button type="button" className="button quiet" onClick={onClose}>{t('Cancel')}</button><button className="button primary">{t('Search')}</button></footer>
            </form>
        </Dialog>
    )
}

export function Toasts() {
    const toasts = useToasts()
    return (
        <div className="toasts" role="status" aria-live="polite">
            {toasts.map(x => (
                <div key={x.id} className={x.bad ? 'toast bad' : 'toast'}>
                    <span>{x.text}</span>
                    {x.undo && <button onClick={() => { dismiss(x.id); x.undo!() }}>{t('Undo')}</button>}
                    <button className="icon-button" onClick={() => dismiss(x.id)} aria-label={t('Close')}><X /></button>
                </div>
            ))}
        </div>
    )
}

export const useHere = () => useContext(HereContext)
