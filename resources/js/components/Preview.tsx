import { usePage } from '@inertiajs/react'
import { ArrowLeft, ChevronLeft, ChevronRight, Download, Info, Link2, UserPlus, ZoomIn, ZoomOut } from 'lucide-react'
import { useCallback, useEffect, useRef, useState } from 'react'
import { size, n, t } from '@/lib/i18n'
import { previewOf } from '@/lib/kinds'
import { parseCsv, parseMarkdown, type Inline } from '@/lib/parse'
import type { Item, Shared } from '@/lib/types'
import { copyLink } from './actions'
import { ShareDialog } from './dialogs'
import { DetailsPanel } from './DetailsPanel'
import { KindIcon } from './ui'

/** One file on a dark table, with the others of the folder left and right of it. */
export function Preview({ item, items = [item], onGo, onClose, alone }: { item: Item; items?: Item[]; onGo?: (to: Item) => void; onClose: () => void; alone?: boolean }) {
    const { me } = usePage<Shared>().props
    const [info, setInfo] = useState(false)
    const [sharing, setSharing] = useState(false)
    const ref = useRef<HTMLDivElement>(null)
    const at = items.findIndex(i => i.id === item.id)
    const step = useCallback((by: number) => { const to = items[at + by]; if (to) onGo?.(to) }, [items, at, onGo])

    useEffect(() => { ref.current?.focus(); document.body.style.overflow = 'hidden'; return () => { document.body.style.overflow = '' } }, [])
    useEffect(() => {
        const keys = (e: globalThis.KeyboardEvent) => {
            if ((e.target as HTMLElement).closest('input, textarea, select, dialog, video, audio')) return
            if (e.key === 'Escape') { e.stopImmediatePropagation(); onClose() }
            else if (e.key === 'ArrowLeft') step(-1)
            else if (e.key === 'ArrowRight') step(1)
        }
        addEventListener('keydown', keys, true)
        return () => removeEventListener('keydown', keys, true)
    }, [step, onClose])

    return (
        <div ref={ref} className="preview" role={alone ? undefined : 'dialog'} aria-modal={alone ? undefined : true} aria-label={item.name} tabIndex={-1}>
            <header>
                <button className="icon-button" onClick={onClose} aria-label={t('Back')}><ArrowLeft /></button>
                <KindIcon item={item} /><h1>{item.name}</h1>
                <button className="icon-button" onClick={() => void copyLink(item)} aria-label={t('Copy link')} title={t('Copy link')}><Link2 /></button>
                <a className="icon-button" href={`/items/${item.id}/download`} aria-label={t('Download')} title={t('Download')}><Download /></a>
                {me && <button className="icon-button" onClick={() => setInfo(!info)} aria-pressed={info} aria-label={t('Details')} title={t('Details')}><Info /></button>}
                {me && <button className="button light" onClick={() => setSharing(true)}><UserPlus /><span>{t('Share')}</span></button>}
            </header>
            <div className="table">
                <Content key={`${item.id}${item.version}`} item={item} />
                {at > 0 && <button className="turn left" onClick={() => step(-1)} aria-label={t('The one before')}><ChevronLeft /></button>}
                {at < items.length - 1 && <button className="turn right" onClick={() => step(1)} aria-label={t('The next one')}><ChevronRight /></button>}
                {info && <DetailsPanel item={item} onClose={() => setInfo(false)} onShare={() => setSharing(true)} />}
            </div>
            {sharing && <ShareDialog item={item} onClose={() => setSharing(false)} />}
        </div>
    )
}

function Content({ item }: { item: Item }) {
    const kind = previewOf(item)
    const url = `/items/${item.id}/content?v=${item.version}`
    const [broken, setBroken] = useState(false)
    const fail = useCallback(() => setBroken(true), [])
    if (broken || !kind) return (
        <div className="no-preview"><KindIcon item={item} /><p>{broken ? t('This file cannot be shown.') : t('There is no preview for this kind of file.')}</p><a className="button light" href={`/items/${item.id}/download`}><Download />{t('Download')} ({size(item.size)})</a></div>
    )
    if (kind === 'image') return <Picture src={url} name={item.name} onError={fail} />
    if (kind === 'video') return <video src={url} controls autoPlay onError={fail} aria-label={item.name} />
    if (kind === 'audio') return <div className="sound"><KindIcon item={item} /><audio src={url} controls autoPlay onError={fail} aria-label={item.name} /></div>
    if (kind === 'pdf') return <Pdf url={url} onError={fail} />
    return <Written id={item.id} kind={kind} version={item.version} onError={fail} />
}

function Picture({ src, name, onError }: { src: string; name: string; onError: () => void }) {
    const [zoom, setZoom] = useState(1)
    const box = useRef<HTMLDivElement>(null)
    useEffect(() => {
        const wheel = (e: WheelEvent) => { if (e.ctrlKey || e.metaKey) { e.preventDefault(); setZoom(z => Math.max(1, Math.min(8, z * (e.deltaY < 0 ? 1.15 : 0.87)))) } }
        const node = box.current!
        node.addEventListener('wheel', wheel, { passive: false })
        return () => node.removeEventListener('wheel', wheel)
    }, [])
    return (
        <>
            <div className="picture" ref={box} onDoubleClick={() => setZoom(zoom > 1 ? 1 : 2.5)}><img src={src} alt={name} onError={onError} style={zoom > 1 ? { maxWidth: 'none', maxHeight: 'none', width: `${zoom * 90}%` } : undefined} /></div>
            <div className="zoom"><button className="icon-button" onClick={() => setZoom(Math.max(1, zoom / 1.5))} disabled={zoom <= 1} aria-label={t('Smaller')}><ZoomOut /></button><button className="icon-button" onClick={() => setZoom(Math.min(8, zoom * 1.5))} aria-label={t('Larger')}><ZoomIn /></button></div>
        </>
    )
}

function Pdf({ url, onError }: { url: string; onError: () => void }) {
    const box = useRef<HTMLDivElement>(null)
    const [pages, setPages] = useState(0)
    useEffect(() => {
        let stopped = false
        const observers: IntersectionObserver[] = []
        let task: { destroy: () => Promise<void> } | undefined
        void (async () => {
            try {
                const [pdfjs, worker] = await Promise.all([import('pdfjs-dist'), import('pdfjs-dist/build/pdf.worker.min.mjs?url')])
                pdfjs.GlobalWorkerOptions.workerSrc = worker.default
                const loading = pdfjs.getDocument({ url })
                task = loading
                const pdf = await loading.promise
                if (stopped) return
                setPages(pdf.numPages)
                const first = (await pdf.getPage(1)).getViewport({ scale: 1 })
                for (let i = 1; i <= pdf.numPages; i++) {
                    const sheet = document.createElement('div')
                    sheet.className = 'sheet'
                    sheet.style.aspectRatio = `${first.width} / ${first.height}`
                    box.current?.append(sheet)
                    // A page is drawn when it comes near the window, so that a book opens at once.
                    const observer = new IntersectionObserver(async ([entry]) => {
                        if (!entry.isIntersecting) return
                        observer.disconnect()
                        const page = await pdf.getPage(i)
                        const viewport = page.getViewport({ scale: sheet.clientWidth / page.getViewport({ scale: 1 }).width * devicePixelRatio })
                        const canvas = document.createElement('canvas')
                        canvas.width = viewport.width
                        canvas.height = viewport.height
                        sheet.style.aspectRatio = `${viewport.width} / ${viewport.height}`
                        sheet.append(canvas)
                        await page.render({ canvas, viewport }).promise.catch(() => undefined)
                        const words = (await page.getTextContent()).items.map(x => 'str' in x ? x.str : '').join(' ')
                        canvas.setAttribute('role', 'img')
                        canvas.setAttribute('aria-label', words)
                    }, { root: box.current, rootMargin: '800px' })
                    observer.observe(sheet)
                    observers.push(observer)
                }
            } catch { if (!stopped) onError() }
        })()
        return () => { stopped = true; observers.forEach(o => o.disconnect()); void task?.destroy() }
    }, [url, onError])
    return <div className="pdf" ref={box} tabIndex={0} aria-label={t('{n} pages', { n: pages })} />
}

function Written({ id, kind, version, onError }: { id: string; kind: 'csv' | 'markdown' | 'text'; version: string | null; onError: () => void }) {
    const [text, setText] = useState<string | null>(null)
    useEffect(() => { fetch(`/items/${id}/content?v=${version}`).then(r => r.ok ? r.text() : Promise.reject(new Error())).then(setText, onError) }, [id, version, onError])
    if (text === null) return <p className="loading">{t('Loading')}</p>
    if (kind === 'csv') {
        const [head, ...rows] = parseCsv(text)
        return <div className="paper wide" tabIndex={0}><table><thead><tr><th />{head?.map((c, i) => <th key={i}>{c}</th>)}</tr></thead><tbody>{rows.map((r, i) => <tr key={i}><th>{n(i + 1)}</th>{r.map((c, k) => <td key={k} className={/^-?[\d.,]+%?$/.test(c) ? 'number' : undefined}>{c}</td>)}</tr>)}</tbody></table></div>
    }
    if (kind === 'markdown') return <article className="paper prose" tabIndex={0}>{parseMarkdown(text).map((b, i) => {
        if (b.kind === 'heading') { const H = `h${Math.min(6, b.level + 1)}` as 'h2'; return <H key={i}><Line parts={b.content} /></H> }
        if (b.kind === 'code') return <pre key={i}>{b.text}</pre>
        if (b.kind === 'rule') return <hr key={i} />
        if (b.kind === 'list') { const L = b.ordered ? 'ol' : 'ul'; return <L key={i}>{b.items.map((x, k) => <li key={k}><Line parts={x} /></li>)}</L> }
        return b.kind === 'quote' ? <blockquote key={i}><Line parts={b.content} /></blockquote> : <p key={i}><Line parts={b.content} /></p>
    })}</article>
    return <pre className="paper code" tabIndex={0}>{text}</pre>
}

const Line = ({ parts }: { parts: Inline[] }) => <>{parts.map((p, i) => p.kind === 'link' ? <a key={i} href={p.href} target="_blank" rel="noreferrer noopener">{p.text}</a> : p.kind === 'bold' ? <strong key={i}>{p.text}</strong> : p.kind === 'italic' ? <em key={i}>{p.text}</em> : p.kind === 'code' ? <code key={i}>{p.text}</code> : p.text)}</>
