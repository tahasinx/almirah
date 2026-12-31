import { Head, Link, usePage } from '@inertiajs/react'
import { Languages } from 'lucide-react'
import { useEffect, type ReactNode } from 'react'
import { toast } from '@/lib/toast'
import type { Shared } from '@/lib/types'
import { switchLanguage, Toasts } from './Shell'
import { Mark } from './ui'

/** The pages in front of the door: sign-in, first account, passwords. */
export function Gate({ title, text, children }: { title: string; text?: ReactNode; children?: ReactNode }) {
    const { app, locale, notice } = usePage<Shared>().props
    useEffect(() => { if (notice) toast(notice) }, [notice])
    return (
        <div className="gate">
            <Head title={title} />
            <header><Link href="/" className="brand"><Mark /><span>{app}</span></Link>
                <button className="text-button" onClick={() => switchLanguage(locale)}><Languages />{locale === 'en' ? 'বাংলা' : 'English'}</button></header>
            <main><h1>{title}</h1>{text && <p className="lead">{text}</p>}{children}</main>
            <Toasts />
        </div>
    )
}
