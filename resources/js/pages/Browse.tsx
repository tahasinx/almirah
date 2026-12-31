import { Head, Link, router, usePage } from '@inertiajs/react'
import { ArrowDown, ArrowDownToLine, ArrowUp, ChevronRight, Copy, Download, EllipsisVertical, FolderInput, FolderOpen, HardDrive, Info, Keyboard, LayoutGrid, Link2, List as ListIcon, Pencil, RotateCcw, Star, StarOff, Trash2, UserMinus, UserPlus, Users, X } from 'lucide-react'
import { useCallback, useEffect, useMemo, useRef, useState, type DragEvent, type MouseEvent, type PointerEvent } from 'react'
import * as act from '@/components/actions'
import { DetailsPanel } from '@/components/DetailsPanel'
import { Confirm, FolderDialog, Keys, NameDialog, ShareDialog } from '@/components/dialogs'
import { drag, dragged, hasFiles, hasItems } from '@/components/drag'
import { Preview } from '@/components/Preview'
import { Shell } from '@/components/Shell'
import { Avatar, KindIcon, Menu, Meter, type MenuEntry } from '@/components/ui'
import { api } from '@/lib/api'
import { count, size, t, when } from '@/lib/i18n'
import { canWrite } from '@/lib/kinds'
import { failed, toast } from '@/lib/toast'
import type { Item, Shared, SortKey, View } from '@/lib/types'
import { fromDrop, upload } from '@/lib/uploads'

interface Props { view: View; folder: Item | null; path: { id: string; name: string }[]; items: Item[]; next: number | null; sort: { by: SortKey; down: boolean } | null; q: string | null }

const titles: Record<View, string> = { drive: 'My Drive', folder: '', recent: 'Recent', starred: 'Starred', shared: 'Shared with me', trash: 'Trash', storage: 'Storage', search: 'Results' }
const empty: Record<View, [string, string]> = {
    drive: ['Your almirah is empty', 'Drop files here, or press "New".'], folder: ['Nothing in this folder', 'Drop files here, or press "New".'],
    recent: ['Nothing yet', 'Files that you open or change show up here.'], starred: ['No stars yet', 'Give a star to what you need often.'],
    shared: ['Nobody has shared anything with you yet', 'What others share with you shows up here.'], trash: ['The trash is empty', 'What you throw away stays here for 30 days.'],
    storage: ['No files yet', 'The largest files show up here first.'], search: ['Nothing found', 'Try fewer words, or look at the filters.'],
}

/** What was cut or copied, until it is pasted somewhere. */
let clipboard: { items: Item[]; how: 'move' | 'copy' } | null = null

type Open = { kind: 'share' | 'rename' | 'move' | 'copy' | 'delete' | 'empty' | 'keys' } | null

export default function Browse({ view, folder, path, items: first, next: firstNext, sort, q }: Props) {
    const { props: { me }, url } = usePage<Shared>()
    const [more, setMore] = useState<{ items: Item[]; next: number | null }>({ items: [], next: firstNext })
    const items = useMemo(() => { const seen = new Set(first.map(i => i.id)); return [...first, ...more.items.filter(i => !seen.has(i.id))] }, [first, more.items])
    const [chosen, setChosen] = useState<Set<string>>(new Set())
    const [cursor, setCursor] = useState<string | null>(null)
    const [grid, setGrid] = useState(() => { try { return localStorage.getItem('layout') !== 'list' } catch { return true } })
    const [info, setInfo] = useState(() => { try { return localStorage.getItem('details') === 'open' && innerWidth > 1100 } catch { return false } })
    const [menu, setMenu] = useState<{ x: number; y: number; items: MenuEntry[] } | null>(null)
    const [open, setOpen] = useState<Open>(null)
    const [shown, setShown] = useState<string | null>(null)
    const [dropping, setDropping] = useState(false)
    const [box, setBox] = useState<{ x: number; y: number; w: number; h: number } | null>(null)
    const area = useRef<HTMLDivElement>(null)

    const place = url
    useEffect(() => { setMore({ items: [], next: firstNext }) }, [first, firstNext])
    useEffect(() => { setChosen(new Set()); setCursor(null); setShown(null) }, [place])

    const selected = useMemo(() => items.filter(i => chosen.has(i.id)), [items, chosen])
    const writable = view === 'drive' || (!!folder && canWrite(folder))
    const here = { id: folder?.id ?? null, name: folder?.name ?? t('My Drive'), writable: view === 'folder' ? writable : true }
    const preview = items.find(i => i.id === shown)
    const files = useMemo(() => items.filter(i => !i.folder), [items])
    const subject = selected.length === 1 ? selected[0] : selected.length === 0 ? folder : null

    const layout = (to: boolean) => { setGrid(to); try { localStorage.setItem('layout', to ? 'grid' : 'list') } catch { /* private window */ } }
    const details = (to: boolean) => { setInfo(to); try { localStorage.setItem('details', to ? 'open' : '') } catch { /* private window */ } }
    const enter = useCallback((item: Item) => {
        if (item.trashed) { toast(t('Restore it from the trash to open it.')); return }
        if (item.folder) router.visit(`/folders/${item.id}`)
        else setShown(item.id)
    }, [])
    const sortBy = (by: SortKey) => {
        const down = sort?.by === by ? !sort.down : by !== 'name'
        const to = new URL(location.href)
        to.searchParams.set('sort', by); to.searchParams.set('dir', down ? 'desc' : 'asc')
        router.visit(to.pathname + to.search, { preserveState: true, replace: true })
    }

    // The next hundred, when the end of the list comes near
    const loading = useRef(false)
    const loadMore = useCallback(async () => {
        if (!more.next || loading.current) return
        loading.current = true
        try {
            const to = new URL(location.href)
            to.searchParams.set('page', String(more.next))
            const page = await api<{ items: Item[]; next: number | null }>('GET', to.pathname + to.search)
            setMore(m => ({ items: [...m.items, ...page.items], next: page.next }))
        } catch (error) { failed(error) } finally { loading.current = false }
    }, [more.next])
    const end = useRef<HTMLDivElement>(null)
    useEffect(() => {
        if (!end.current || !more.next) return
        const observer = new IntersectionObserver(([e]) => { if (e.isIntersecting) void loadMore() }, { rootMargin: '600px' })
        observer.observe(end.current)
        return () => observer.disconnect()
    }, [loadMore, more.next])

    const pick = (item: Item, e: { ctrlKey: boolean; metaKey: boolean; shiftKey: boolean }) => {
        if (e.shiftKey && cursor) {
            const [a, b] = [items.findIndex(i => i.id === cursor), items.findIndex(i => i.id === item.id)].sort((x, y) => x - y)
            setChosen(new Set(items.slice(a, b + 1).map(i => i.id)))
            return
        }
        if (e.ctrlKey || e.metaKey) { const to = new Set(chosen); if (!to.delete(item.id)) to.add(item.id); setChosen(to) }
        else setChosen(new Set([item.id]))
        setCursor(item.id)
    }

    const options = useCallback((of: Item[]): MenuEntry[] => {
        if (!of.length) return []
        const one = of.length === 1 ? of[0] : null
        if (of.every(i => i.trashed)) return [
            { label: t('Restore'), icon: RotateCcw, onClick: () => void act.restore(of) },
            { label: t('Delete forever'), icon: Trash2, danger: true, onClick: () => setOpen({ kind: 'delete' }) },
        ]
        const signed = !!me, writes = of.every(canWrite), starred = of.every(i => i.starred)
        return [
            ...(one ? [{ label: t('Open'), icon: FolderOpen, keys: 'Enter', onClick: () => enter(one) }] : []),
            { label: t('Download'), icon: Download, onClick: () => act.download(of) },
            ...(one ? [{ label: t('Copy link'), icon: Link2, onClick: () => void act.copyLink(one) }] : []),
            ...(signed && one ? [{ label: t('Share'), icon: UserPlus, onClick: () => setOpen({ kind: 'share' }) }] : []),
            ...(signed ? ['line' as const] : []),
            ...(signed && one && writes ? [{ label: t('Rename'), icon: Pencil, keys: 'N', onClick: () => setOpen({ kind: 'rename' }) }] : []),
            ...(signed && writes ? [{ label: t('Move'), icon: FolderInput, onClick: () => setOpen({ kind: 'move' }) }] : []),
            ...(signed ? [{ label: t('Make a copy'), icon: Copy, onClick: () => setOpen({ kind: 'copy' }) }] : []),
            ...(signed ? [{ label: starred ? t('Remove the star') : t('Star'), icon: starred ? StarOff : Star, keys: 'S', onClick: () => void act.star(of, !starred) }] : []),
            ...(signed && writes && of.some(i => i.folder) ? [{ label: t('Color of the folder'), colors: { value: one?.color ?? null, onPick: (c: string | null) => void act.recolor(of, c) } }] : []),
            ...(signed && one ? [{ label: t('Details'), icon: Info, keys: 'D', onClick: () => details(true) }] : []),
            ...(signed ? ['line' as const] : []),
            ...(signed && view === 'shared' ? [{ label: t('Take off my list'), icon: UserMinus, onClick: () => void act.leave(of) }] : []),
            ...(signed && writes && view !== 'shared' ? [{ label: t('Move to the trash'), icon: Trash2, keys: 'Del', danger: true, onClick: () => void act.trash(of) }] : []),
        ].filter((x, i, all) => x !== 'line' || (i < all.length - 1 && all[i + 1] !== 'line')) as MenuEntry[]
    }, [me, view, enter])

    const showMenu = (item: Item, at: { x: number; y: number }) => {
        const of = chosen.has(item.id) ? selected : [item]
        if (!chosen.has(item.id)) { setChosen(new Set([item.id])); setCursor(item.id) }
        setMenu({ ...at, items: options(of) })
    }

    // Keys
    const columns = () => {
        if (!grid) return 1
        const nodes = [...area.current!.querySelectorAll<HTMLElement>('[data-id]')]
        return Math.max(1, nodes.filter(x => x.offsetTop === nodes[0]?.offsetTop).length)
    }
    const go = (by: number, e: globalThis.KeyboardEvent) => {
        e.preventDefault()
        const at = items.findIndex(i => i.id === cursor)
        const to = items[Math.max(0, Math.min(items.length - 1, at < 0 ? 0 : at + by))]
        if (!to) return
        if (e.shiftKey) setChosen(new Set([...chosen, to.id]))
        else setChosen(new Set([to.id]))
        setCursor(to.id)
        area.current?.querySelector<HTMLElement>(`[data-id="${to.id}"]`)?.focus()
    }
    // For the whole page: right after a folder opens, nothing in it has the focus yet.
    const keys = (e: globalThis.KeyboardEvent) => {
        const at = e.target as HTMLElement
        if (open || menu || shown || e.defaultPrevented || at.closest('input, textarea, select, dialog') || (at.closest('button, a') && (e.key === 'Enter' || e.key.startsWith('Arrow')))) return
        const mod = e.ctrlKey || e.metaKey
        if (mod && e.key === 'a') { e.preventDefault(); setChosen(new Set(items.map(i => i.id))) }
        else if (mod && (e.key === 'x' || e.key === 'c') && selected.length && me && view !== 'trash') {
            clipboard = { items: selected, how: e.key === 'x' ? 'move' : 'copy' }
            toast(e.key === 'x' ? count('{n} item cut. Go to a folder and press Ctrl V.', '{n} items cut. Go to a folder and press Ctrl V.', selected.length) : count('{n} item copied. Go to a folder and press Ctrl V.', '{n} items copied. Go to a folder and press Ctrl V.', selected.length))
        } else if (mod && e.key === 'v' && clipboard && writable && me) {
            const { items: of, how } = clipboard
            if (how === 'move') { void act.move(of, here); clipboard = null } else void act.copy(of, here.id)
        } else if (mod || e.altKey) return
        else if (e.key === 'ArrowDown') go(columns(), e)
        else if (e.key === 'ArrowUp') go(-columns(), e)
        else if (e.key === 'ArrowRight' && grid) go(1, e)
        else if (e.key === 'ArrowLeft' && grid) go(-1, e)
        else if (e.key === 'Enter' && selected.length === 1) { e.preventDefault(); enter(selected[0]) }
        else if (e.key === 'Escape') setChosen(new Set())
        else if (e.key === '?') setOpen({ kind: 'keys' })
        else if (e.key.toLowerCase() === 'd' && me) details(!info)
        else if (!selected.length || !me) return
        else if (e.key === 'Delete' || e.key === 'Backspace') { if (view === 'trash') setOpen({ kind: 'delete' }); else if (view !== 'shared' && selected.every(canWrite)) void act.trash(selected) }
        else if ((e.key.toLowerCase() === 'n' || e.key === 'F2') && selected.length === 1 && canWrite(selected[0]) && view !== 'trash') { e.preventDefault(); setOpen({ kind: 'rename' }) }
        else if (e.key.toLowerCase() === 's' && view !== 'trash') void act.star(selected, !selected.every(i => i.starred))
    }

    const latest = useRef(keys)
    useEffect(() => { latest.current = keys })
    useEffect(() => {
        const listen = (e: globalThis.KeyboardEvent) => latest.current(e)
        addEventListener('keydown', listen)
        return () => removeEventListener('keydown', listen)
    }, [])

    // A frame drawn with the mouse chooses what it touches
    const frame = (e: PointerEvent) => {
        if (e.pointerType !== 'mouse' || e.button !== 0 || (e.target as HTMLElement).closest('[data-id], button, a, input, select, .details, th')) return
        const start = { x: e.clientX, y: e.clientY }
        const before = e.ctrlKey || e.metaKey ? new Set(chosen) : new Set<string>()
        setChosen(before)
        const at = [...area.current!.querySelectorAll<HTMLElement>('[data-id]')].map(x => ({ id: x.dataset.id!, r: x.getBoundingClientRect() }))
        const drawing = (m: globalThis.PointerEvent) => {
            const b = { x: Math.min(start.x, m.clientX), y: Math.min(start.y, m.clientY), w: Math.abs(m.clientX - start.x), h: Math.abs(m.clientY - start.y) }
            if (b.w + b.h < 6) return
            setBox(b)
            setChosen(new Set([...before, ...at.filter(({ r }) => r.left < b.x + b.w && r.right > b.x && r.top < b.y + b.h && r.bottom > b.y).map(x => x.id)]))
        }
        const stop = () => { setBox(null); removeEventListener('pointermove', drawing); removeEventListener('pointerup', stop) }
        addEventListener('pointermove', drawing); addEventListener('pointerup', stop)
    }

    // Files from the computer
    const dropFiles = async (e: DragEvent, parent: string | null) => { const picked = await fromDrop(e.dataTransfer); if (picked.length) upload(picked, parent) }
    const outside = writable && me ? {
        onDragOver: (e: DragEvent) => { if (hasFiles(e)) { e.preventDefault(); setDropping(true) } },
        onDragLeave: (e: DragEvent) => { if (!(e.currentTarget as HTMLElement).contains(e.relatedTarget as Node)) setDropping(false) },
        onDrop: (e: DragEvent) => { setDropping(false); if (hasFiles(e)) { e.preventDefault(); void dropFiles(e, here.id) } },
    } : {}

    const entry = (item: Item) => ({
        item, chosen: chosen.has(item.id), view,
        focusable: cursor === item.id || (!cursor && items[0]?.id === item.id),
        onPick: (e: MouseEvent) => {
            // A finger opens at once; a mouse chooses first. While something is chosen, a finger chooses more.
            if (matchMedia('(pointer: coarse)').matches) { if (chosen.size) pick(item, { ctrlKey: true, metaKey: false, shiftKey: false }); else enter(item) } else pick(item, e)
        },
        onHold: () => pick(item, { ctrlKey: true, metaKey: false, shiftKey: false }),
        onOpen: () => enter(item),
        onMenu: (at: { x: number; y: number }) => showMenu(item, at),
        onDrag: (e: DragEvent) => { const of = chosen.has(item.id) ? selected : [item]; if (!chosen.has(item.id)) setChosen(new Set([item.id])); drag(e, of) },
        onDropInto: (e: DragEvent) => { const of = dragged(e).filter(i => i.id !== item.id); if (of.length) void act.move(of, item); else if (hasFiles(e)) void dropFiles(e, item.id) },
        draggable: !!me && !item.trashed,
    })

    const title = folder?.name ?? (view === 'search' ? t('Results for "{q}"', { q: q ?? '' }) : t(titles[view]))
    return (
        <Shell here={here} q={q ?? ''}>
            <Head title={title} />
            <div className="browse" {...outside} data-dropping={dropping || undefined} onPointerDown={frame} ref={area}>
                <section className="list-side" onContextMenu={e => { if (!(e.target as HTMLElement).closest('[data-id], input')) { e.preventDefault(); setChosen(new Set()) } }}>
                    <div className="head">
                        {selected.length > 0 ? (
                            <div className="bar" role="toolbar" aria-label={t('Actions for the selection')}>
                                <button className="icon-button" onClick={() => setChosen(new Set())} aria-label={t('Clear the selection')}><X /></button>
                                <strong>{count('{n} selected', '{n} selected', selected.length)}</strong>
                                {view === 'trash' ? <>
                                    <button className="icon-button" onClick={() => void act.restore(selected)} title={t('Restore')} aria-label={t('Restore')}><RotateCcw /></button>
                                    <button className="icon-button" onClick={() => setOpen({ kind: 'delete' })} title={t('Delete forever')} aria-label={t('Delete forever')}><Trash2 /></button>
                                </> : <>
                                    {me && selected.length === 1 && <button className="icon-button" onClick={() => setOpen({ kind: 'share' })} title={t('Share')} aria-label={t('Share')}><UserPlus /></button>}
                                    <button className="icon-button" onClick={() => act.download(selected)} title={t('Download')} aria-label={t('Download')}><ArrowDownToLine /></button>
                                    {me && selected.every(canWrite) && <button className="icon-button" onClick={() => setOpen({ kind: 'move' })} title={t('Move')} aria-label={t('Move')}><FolderInput /></button>}
                                    {me && selected.every(canWrite) && view !== 'shared' && <button className="icon-button" onClick={() => void act.trash(selected)} title={t('Move to the trash')} aria-label={t('Move to the trash')}><Trash2 /></button>}
                                    <button className="icon-button" aria-label={t('More')} title={t('More')} onClick={e => { const b = e.currentTarget.getBoundingClientRect(); setMenu({ x: b.left, y: b.bottom + 4, items: options(selected) }) }}><EllipsisVertical /></button>
                                </>}
                            </div>
                        ) : view === 'folder' ? <Crumbs path={path} own={!!folder?.owner.me} signed={!!me} /> : <h1>{title}</h1>}
                        <div className="head-end">
                            {view === 'trash' && items.length > 0 && !selected.length && <button className="button small" onClick={() => setOpen({ kind: 'empty' })}>{t('Empty the trash')}</button>}
                            {!me && folder && <a className="button" href={`/items/${folder.id}/download`}><Download />{t('Download all')}</a>}
                            <span className="layout" role="group" aria-label={t('Layout')}>
                                <button className="icon-button" aria-pressed={!grid} onClick={() => layout(false)} aria-label={t('List')} title={t('List')}><ListIcon /></button>
                                <button className="icon-button" aria-pressed={grid} onClick={() => layout(true)} aria-label={t('Shelves')} title={t('Shelves')}><LayoutGrid /></button>
                            </span>
                            {me && <button className="icon-button" aria-pressed={info} onClick={() => details(!info)} aria-label={t('Details')} title={t('Details')}><Info /></button>}
                            <button className="icon-button not-small" onClick={() => setOpen({ kind: 'keys' })} aria-label={t('Keys')} title={t('Keys')}><Keyboard /></button>
                        </div>
                    </div>
                    {view === 'trash' && items.length > 0 && <p className="hint pad">{t('What lies here is deleted for good after 30 days.')}</p>}
                    {view === 'storage' && me && <div className="storage"><p><strong>{size(me.usage)}</strong> {me.quota === null ? t('in use, without a limit') : t('of {all} in use', { all: size(me.quota) })}</p>{me.quota !== null && <Meter value={me.usage} max={me.quota} />}<p className="hint">{t('Older versions and the trash count too. The same content counts once.')}</p></div>}

                    {items.length === 0 ? <Empty view={view} writable={writable && !!me} />
                        : grid ? <Shelves items={items} sort={sort} onSort={sortBy} entry={entry} />
                        : <Table items={items} view={view} sort={sort} onSort={sortBy} entry={entry} />}
                    {more.next && <div ref={end} className="loading">{t('Loading')}</div>}
                </section>
                {info && me && (subject ? <DetailsPanel key={subject.id} item={subject} onClose={() => details(false)} onShare={subject === folder || selected.length === 1 ? () => { if (subject === folder) setChosen(new Set()); setOpen({ kind: 'share' }) } : undefined} />
                    : <aside className="details blank"><button className="icon-button" onClick={() => details(false)} aria-label={t('Close the details')}><X /></button><Info /><p>{selected.length ? count('{n} selected', '{n} selected', selected.length) : t('Select something to see its details.')}</p></aside>)}
                {dropping && <div className="drop-note"><ArrowDownToLine /><p>{t('Drop to put it into "{name}"', { name: here.name })}</p></div>}
                {box && <i className="frame" style={{ left: box.x, top: box.y, width: box.w, height: box.h }} />}
            </div>

            {menu && <Menu at={menu} items={menu.items} onClose={() => setMenu(null)} />}
            {preview && <Preview item={preview} items={files} onGo={to => { setShown(to.id); setChosen(new Set([to.id])); setCursor(to.id) }} onClose={() => { setShown(null); setTimeout(() => area.current?.querySelector<HTMLElement>(`[data-id="${preview.id}"]`)?.focus()) }} />}
            {open?.kind === 'share' && (subject) && <ShareDialog item={subject} onClose={() => setOpen(null)} />}
            {open?.kind === 'rename' && selected[0] && <NameDialog item={selected[0]} onClose={() => setOpen(null)} />}
            {open?.kind === 'move' && <FolderDialog items={selected} action="move" onClose={() => setOpen(null)} onChoose={to => void act.move(selected, to)} />}
            {open?.kind === 'copy' && <FolderDialog items={selected} action="copy" onClose={() => setOpen(null)} onChoose={to => void act.copy(selected, to.id)} />}
            {open?.kind === 'delete' && selected.length > 0 && <Confirm title={t('Delete forever?')} text={count('{n} item will be gone, and nobody can bring it back.', '{n} items will be gone, and nobody can bring them back.', selected.length)} action={t('Delete forever')} onClose={() => setOpen(null)} onYes={() => void act.deleteForever(selected)} />}
            {open?.kind === 'empty' && <Confirm title={t('Empty the trash?')} text={t('Everything in it will be gone, and nobody can bring it back.')} action={t('Empty the trash')} onClose={() => setOpen(null)} onYes={() => void api('DELETE', '/trash').then(() => { toast(t('The trash is empty')); act.refresh() }, failed)} />}
            {open?.kind === 'keys' && <Keys onClose={() => setOpen(null)} />}
        </Shell>
    )
}

function Crumbs({ path, own, signed }: { path: Props['path']; own: boolean; signed: boolean }) {
    const all = [...(own ? [{ id: null, name: t('My Drive'), href: '/drive' }] : signed ? [{ id: undefined, name: t('Shared with me'), href: '/shared' }] : []), ...path.map(p => ({ ...p, href: `/folders/${p.id}` }))]
    return (
        <nav className="crumbs" aria-label={t('Path')}>
            {all.map((c, i) => (
                <span key={c.href}>
                    {i > 0 && <ChevronRight aria-hidden />}
                    {i === all.length - 1 ? <h1>{c.name}</h1> : <CrumbLink href={c.href} name={c.name} target={c.id === undefined ? undefined : { id: c.id, name: c.name }} icon={i === 0} own={own} />}
                </span>
            ))}
        </nav>
    )
}

function CrumbLink({ href, name, target, icon, own }: { href: string; name: string; target?: { id: string | null; name: string }; icon: boolean; own: boolean }) {
    const [over, setOver] = useState(false)
    return (
        <Link href={href} className={over ? 'over' : undefined} onDragOver={e => { if (target && hasItems(e)) { e.preventDefault(); setOver(true) } }} onDragLeave={() => setOver(false)}
            onDrop={e => { setOver(false); const items = dragged(e); if (target && items.length) { e.preventDefault(); void act.move(items, target) } }}>
            {icon && (own ? <HardDrive aria-hidden /> : <Users aria-hidden />)}{name}
        </Link>
    )
}

interface Entry {
    item: Item; chosen: boolean; view: View; focusable: boolean; draggable: boolean
    onPick: (e: MouseEvent) => void; onHold: () => void; onOpen: () => void; onMenu: (at: { x: number; y: number }) => void; onDrag: (e: DragEvent) => void; onDropInto: (e: DragEvent) => void
}
type ListProps = { items: Item[]; sort: Props['sort']; onSort: (by: SortKey) => void; entry: (item: Item) => Entry }

/** What a row and a tile have in common. */
function useEntry({ item, chosen, focusable, draggable, onPick, onHold, onOpen, onMenu, onDrag, onDropInto }: Entry) {
    const [over, setOver] = useState(false)
    const hold = useRef<ReturnType<typeof setTimeout>>(undefined)
    const held = useRef(false)
    const takes = item.folder && canWrite(item) && !item.trashed
    return {
        'data-id': item.id, 'data-over': over || undefined, 'aria-selected': chosen, tabIndex: focusable ? 0 : -1, draggable,
        onClick: (e: MouseEvent) => { if (held.current) { held.current = false; return } onPick(e) },
        onDoubleClick: () => { if (!matchMedia('(pointer: coarse)').matches) onOpen() },
        onContextMenu: (e: MouseEvent) => { e.preventDefault(); if (!matchMedia('(pointer: coarse)').matches) onMenu({ x: e.clientX, y: e.clientY }) },
        onPointerDown: (e: PointerEvent) => { if (e.pointerType === 'touch') { held.current = false; hold.current = setTimeout(() => { held.current = true; navigator.vibrate?.(15); onHold() }, 450) } },
        onPointerUp: () => clearTimeout(hold.current), onPointerCancel: () => clearTimeout(hold.current), onPointerMove: (e: PointerEvent) => { if (Math.abs(e.movementX) + Math.abs(e.movementY) > 4) clearTimeout(hold.current) },
        onDragStart: (e: DragEvent) => { if (matchMedia('(pointer: coarse)').matches) e.preventDefault(); else onDrag(e) },
        ...(takes ? {
            onDragOver: (e: DragEvent) => { if (hasItems(e) || hasFiles(e)) { e.preventDefault(); e.stopPropagation(); setOver(true) } },
            onDragLeave: () => setOver(false),
            onDrop: (e: DragEvent) => { e.preventDefault(); e.stopPropagation(); setOver(false); onDropInto(e) },
        } : {}),
    }
}

function More({ name, onMenu }: { name: string; onMenu: Entry['onMenu'] }) {
    return <button className="icon-button more" tabIndex={-1} aria-label={t('More for "{name}"', { name })} onClick={e => { e.stopPropagation(); const b = e.currentTarget.getBoundingClientRect(); onMenu({ x: b.left, y: b.bottom + 4 }) }} onDoubleClick={e => e.stopPropagation()}><EllipsisVertical /></button>
}

const Marks = ({ item }: { item: Item }) => <>{item.shared && <Users className="mark-shared" aria-label={t('Shared')} />}{item.starred && <Star className="mark-star" aria-label={t('With a star')} />}</>

function Shelves({ items, sort, onSort, entry }: ListProps) {
    const folders = items.filter(i => i.folder), files = items.filter(i => !i.folder)
    return (
        <>
            {sort && <div className="sorting"><label>{t('Sort by')} <select value={sort.by} onChange={e => onSort(e.target.value as SortKey)}>{(['name', 'modified', 'size'] as SortKey[]).map(k => <option key={k} value={k}>{t({ name: 'Name', modified: 'Modified', size: 'Size' }[k])}</option>)}</select></label><button className="icon-button" onClick={() => onSort(sort.by)} aria-label={t('Reverse the order')}>{sort.down ? <ArrowDown /> : <ArrowUp />}</button></div>}
            {folders.length > 0 && <section className="shelf-part"><h2>{t('Folders')}</h2><div className="folders" role="grid" aria-multiselectable aria-label={t('Folders')}>{folders.map(i => <FolderTile key={i.id} {...entry(i)} />)}</div></section>}
            {files.length > 0 && <section className="shelf-part"><h2>{t('Files')}</h2><div className="shelves" role="grid" aria-multiselectable aria-label={t('Files')}>{files.map(i => <Tile key={i.id} {...entry(i)} />)}</div></section>}
        </>
    )
}

function FolderTile(entry: Entry) {
    const { item, onMenu } = entry
    return <div className="folder-tile" role="row" {...useEntry(entry)}><span role="gridcell"><KindIcon item={item} /><span className="name" title={item.name}>{item.name}</span><Marks item={item} /><More name={item.name} onMenu={onMenu} /></span></div>
}

function Tile(entry: Entry) {
    const { item, onMenu } = entry
    // A drawing in SVG is its own small picture.
    const picture = item.thumbnail ?? (item.mime === 'image/svg+xml' && item.size < 200_000 ? `/items/${item.id}/content?v=${item.version}` : null)
    return (
        <div className="tile" role="row" {...useEntry(entry)}><span role="gridcell">
            <div className="tile-face">{picture ? <img src={picture} alt="" loading="lazy" draggable={false} /> : <KindIcon item={item} />}</div>
            <div className="tile-label"><KindIcon item={item} /><span className="name" title={item.name}>{item.name}</span><Marks item={item} /><More name={item.name} onMenu={onMenu} /></div>
        </span></div>
    )
}

function Table({ items, view, sort, onSort, entry }: ListProps & { view: View }) {
    const head = (key: SortKey, label: string) => sort
        ? <button onClick={() => onSort(key)}>{t(label)}{sort.by === key && (sort.down ? <ArrowDown aria-hidden /> : <ArrowUp aria-hidden />)}</button> : t(label)
    const order = (key: SortKey) => sort?.by === key ? (sort.down ? 'descending' : 'ascending') : undefined
    return (
        <table className="rows" aria-multiselectable role="grid">
            <thead><tr><th aria-sort={order('name')}>{head('name', 'Name')}</th><th className="c-owner">{t('Owner')}</th><th className="c-date" aria-sort={order('modified')}>{head('modified', view === 'trash' ? 'Deleted' : 'Modified')}</th><th className="c-size" aria-sort={order('size')}>{head('size', 'Size')}</th><th><span className="unseen">{t('More')}</span></th></tr></thead>
            <tbody>{items.map(i => <Row key={i.id} {...entry(i)} />)}</tbody>
        </table>
    )
}

function Row(entry: Entry) {
    const { item, view, onMenu } = entry
    return (
        <tr {...useEntry(entry)}>
            <td><span className="row-name"><KindIcon item={item} /><span className="name">{item.name}</span><Marks item={item} /></span><small className="only-small">{when(item.modified)}{!item.folder && ` · ${size(item.size)}`}</small></td>
            <td className="c-owner"><span className="row-owner"><Avatar name={item.owner.name} />{item.owner.me ? t('me') : item.owner.name}</span></td>
            <td className="c-date">{when(view === 'trash' && item.trashed ? item.trashed : item.modified)}{item.editor && view !== 'trash' && <small> {item.editor}</small>}</td>
            <td className="c-size">{item.folder ? '–' : size(item.size)}</td>
            <td><More name={item.name} onMenu={onMenu} /></td>
        </tr>
    )
}

function Empty({ view, writable }: { view: View; writable: boolean }) {
    const [title, text] = empty[view]
    return (
        <div className="empty-shelf">
            <svg viewBox="0 0 240 150" aria-hidden><path d="M20 20h200v116H20z" /><path className="plank" d="M20 58h200M20 97h200" /><path className="cloth" d="M150 58V40h34v18M156 40v-5h22v5M44 97V84h40v13M50 84v-6h28v6" /></svg>
            <h2>{t(title)}</h2>{(view !== 'folder' || writable) && <p>{t(text)}</p>}
        </div>
    )
}
