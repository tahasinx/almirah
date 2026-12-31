import { Head, Link, usePage } from '@inertiajs/react'
import { FileSpreadsheet, FileText, Folder, Image, Languages, Lock, Presentation } from 'lucide-react'
import { useEffect, useState } from 'react'
import { switchLanguage } from '@/components/Shell'
import { Mark } from '@/components/ui'
import { t } from '@/lib/i18n'
import type { Shared } from '@/lib/types'

const points: [string, string][] = [
    ['Share a folder, not a copy', 'Let people view, comment or edit. Send a link with a password and a last day.'],
    ['Every version stays for a while', 'Upload over a file and the older one waits behind it. What goes to the trash can come back for 30 days.'],
    ['Find it by what is inside', 'Search reads PDF, Word, Excel, PowerPoint and text files, not only their names.'],
    ['Big files arrive whole', 'Files travel in pieces. When the connection breaks, the upload goes on where it stopped.'],
    ['Your programs know it already', 'It answers the same calls as the Google Drive API, so backup tools and scripts need a new address and a key.'],
    ['It stands in your own room', 'You run it on your server. The same content is stored once, however many people keep it.'],
]

/** An almirah whose doors open when the page does. */
function Cupboard() {
    const [open, setOpen] = useState(false)
    useEffect(() => { const wait = setTimeout(() => setOpen(true), 350); return () => clearTimeout(wait) }, [])
    return (
        <button className="cupboard" data-open={open || undefined} onClick={() => setOpen(!open)} aria-label={open ? t('Close the doors') : t('Open the doors')}>
            <span className="inside">
                <span><i className="c-brass"><Folder /></i><i className="c-red"><Folder /></i><i className="c-teal"><Folder /></i></span>
                <span><i className="sheet"><FileText /></i><i className="sheet"><FileSpreadsheet /></i><i className="sheet"><Presentation /></i><i className="sheet"><FileText /></i></span>
                <span><i className="photo"><Image /></i><i className="sheet"><FileText /></i><i className="photo small"><Image /></i></span>
                <span><i className="box"><Lock /></i><i className="c-blue"><Folder /></i></span>
            </span>
            <span className="leaf left"><b /></span><span className="leaf right"><b /></span>
        </button>
    )
}

export default function Welcome({ demo }: { demo: boolean }) {
    const { app, locale } = usePage<Shared>().props
    return (
        <div className="welcome">
            <Head title={t('Files for a team, on your own server')} />
            <header><span className="brand"><Mark /><span>{app}</span></span>
                <button className="text-button" onClick={() => switchLanguage(locale)}><Languages />{locale === 'en' ? 'বাংলা' : 'English'}</button></header>
            <main>
                <div className="hero">
                    <div><h1>{t('A cupboard for everything your team keeps')}</h1>
                        <p>{t('Almirah keeps files and folders on your own server, shares them with the right people, and brings back what was lost.')}</p>
                        <Link href="/login" className="button primary large">{demo ? t('Try the demo') : t('Sign in')}</Link></div>
                    <Cupboard />
                </div>
                <dl className="points">{points.map(([title, text]) => <div key={title}><dt>{t(title)}</dt><dd>{t(text)}</dd></div>)}</dl>
            </main>
        </div>
    )
}
