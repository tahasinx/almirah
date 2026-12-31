import { Check, ChevronDown, CircleAlert, Loader2, RotateCw, X } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { count, n, t } from '@/lib/i18n'
import { answer, cancel, clear, onUploaded, retry, useUploads } from '@/lib/uploads'
import { refresh } from './actions'
import { Dialog, KindIcon } from './ui'

export function UploadTray() {
    const jobs = useUploads()
    const [small, setSmall] = useState(false)
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined)
    // The list is loaded again when things calm down, not for each of a hundred files. The same event
    // fires once more when a background job hands back a file's preview, so that lands too.
    useEffect(() => onUploaded(() => { clearTimeout(timer.current); timer.current = setTimeout(refresh, 400) }), [])
    const busy = jobs.some(j => j.state === 'sending' || j.state === 'waiting' || j.state === 'asking')
    useEffect(() => {
        if (!busy) return
        const stay = (e: BeforeUnloadEvent) => e.preventDefault()
        addEventListener('beforeunload', stay)
        return () => removeEventListener('beforeunload', stay)
    }, [busy])

    const asking = jobs.find(j => j.state === 'asking')
    const more = jobs.filter(j => j.state === 'asking').length > 1 || jobs.some(j => j.state === 'waiting')
    if (!jobs.length) return null
    const done = jobs.filter(j => j.state === 'done').length
    const all = jobs.reduce((sum, j) => sum + j.size, 0), sent = jobs.reduce((sum, j) => sum + j.sent, 0)

    return (
        <>
            <section className="tray" aria-label={t('Uploads')} data-small={small || undefined}>
                <header>
                    <strong role="status">{busy ? t('Uploading {done} of {all}', { done, all: jobs.length }) : count('{n} file uploaded', '{n} files uploaded', done)}</strong>
                    {busy && all > 0 && <span className="share">{n(Math.floor(sent / all * 100))}%</span>}
                    <button className="icon-button" onClick={() => setSmall(!small)} aria-label={small ? t('Show') : t('Hide')} aria-expanded={!small}><ChevronDown /></button>
                    {!busy && <button className="icon-button" onClick={clear} aria-label={t('Close')}><X /></button>}
                </header>
                {!small && (
                    <ul>
                        {jobs.map(j => (
                            <li key={j.key} data-state={j.state}>
                                <KindIcon item={{ folder: false, mime: j.item?.mime ?? j.file.type, name: j.name, color: null }} />
                                <span className="name">{j.name}{j.error && <small>{j.error}</small>}{j.state === 'done' && j.processing && <small className="muted">{t('Making a preview\u2026')}</small>}</span>
                                {j.state === 'done' ? (j.processing ? <Loader2 className="spin" aria-label={t('Making a preview')} /> : <Check className="ok" aria-label={t('Done')} />)
                                    : j.state === 'failed' ? <><CircleAlert className="bad" /><button className="icon-button" onClick={() => retry(j.key)} aria-label={t('Try again')}><RotateCw /></button></>
                                    : <><span className="share">{j.size ? n(Math.floor(j.sent / j.size * 100)) : 0}%</span><button className="icon-button" onClick={() => cancel(j.key)} aria-label={t('Cancel {name}', { name: j.name })}><X /></button></>}
                                {j.state === 'sending' && <i className="bar" style={{ width: `${j.size ? j.sent / j.size * 100 : 0}%` }} />}
                            </li>
                        ))}
                    </ul>
                )}
            </section>
            {asking && <Taken key={asking.key} name={asking.name} more={more} onAnswer={(how, forAll) => answer(asking.key, how, forAll)} />}
        </>
    )
}

function Taken({ name, more, onAnswer }: { name: string; more: boolean; onAnswer: (how: 'version' | 'both' | 'skip', forAll: boolean) => void }) {
    const [forAll, setForAll] = useState(false)
    return (
        <Dialog title={t('This name is taken')} onClose={() => onAnswer('skip', false)}>
            <p>{t('"{name}" is in this folder already.', { name })}</p>
            {more && <label className="check"><input type="checkbox" checked={forAll} onChange={e => setForAll(e.target.checked)} /> {t('Do the same for the other files')}</label>}
            <footer>
                <button className="button quiet" onClick={() => onAnswer('skip', forAll)}>{t('Skip')}</button>
                <button className="button" onClick={() => onAnswer('both', forAll)}>{t('Keep both')}</button>
                <button className="button primary" onClick={() => onAnswer('version', forAll)}>{t('Save as a new version')}</button>
            </footer>
        </Dialog>
    )
}
