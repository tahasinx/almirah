import { Check, X, type LucideIcon } from 'lucide-react'
import { useEffect, useId, useLayoutEffect, useRef, useState, type InputHTMLAttributes, type KeyboardEvent, type ReactNode } from 'react'
import { t } from '@/lib/i18n'
import { icons, kindOf } from '@/lib/kinds'
import type { Item } from '@/lib/types'

export function Dialog({ title, onClose, children, wide }: { title: string; onClose: () => void; children: ReactNode; wide?: boolean }) {
    const ref = useRef<HTMLDialogElement>(null)
    const id = useId()
    useEffect(() => { if (!ref.current?.open) ref.current?.showModal() }, [])
    return (
        <dialog ref={ref} className={wide ? 'dialog wide' : 'dialog'} aria-labelledby={id} onCancel={e => { e.preventDefault(); onClose() }}
            onMouseDown={e => { if (e.target === ref.current) onClose() }} onKeyDown={e => e.stopPropagation()}>
            <div className="dialog-in">
                <header><h2 id={id}>{title}</h2><button className="icon-button" onClick={onClose} aria-label={t('Close')}><X /></button></header>
                {children}
            </div>
        </dialog>
    )
}

export interface MenuItem { label: string; icon?: LucideIcon; keys?: string; danger?: boolean; checked?: boolean; onClick?: () => void; href?: string; colors?: { value: string | null; onPick: (c: string | null) => void } }
export type MenuEntry = MenuItem | 'line'

export const COLORS = ['brass', 'red', 'orange', 'green', 'teal', 'blue', 'purple', 'pink', 'grey']

/** A menu at a point of the window, for right clicks and for buttons. */
export function Menu({ at, items, onClose }: { at: { x: number; y: number }; items: MenuEntry[]; onClose: () => void }) {
    const ref = useRef<HTMLDivElement>(null)
    const [place, setPlace] = useState(at)
    useLayoutEffect(() => {
        const box = ref.current!.getBoundingClientRect()
        setPlace({ x: Math.max(8, Math.min(at.x, innerWidth - box.width - 8)), y: Math.max(8, Math.min(at.y, innerHeight - box.height - 8)) })
        const before = document.activeElement as HTMLElement | null
        ref.current!.querySelector<HTMLElement>('button, a')?.focus()
        return () => before?.focus?.()
    }, [at])
    useEffect(() => {
        const away = (e: Event) => { if (!ref.current?.contains(e.target as Node)) onClose() }
        addEventListener('pointerdown', away, true); addEventListener('resize', onClose)
        return () => { removeEventListener('pointerdown', away, true); removeEventListener('resize', onClose) }
    }, [onClose])
    const keys = (e: KeyboardEvent) => {
        e.stopPropagation()
        const all = [...ref.current!.querySelectorAll<HTMLElement>('button, a')]
        const i = all.indexOf(document.activeElement as HTMLElement)
        if (e.key === 'ArrowDown') { e.preventDefault(); all[(i + 1) % all.length].focus() }
        else if (e.key === 'ArrowUp') { e.preventDefault(); all[(i - 1 + all.length) % all.length].focus() }
        else if (e.key === 'Escape' || e.key === 'Tab') { e.preventDefault(); onClose() }
    }
    return (
        <div ref={ref} className="menu" role="menu" style={{ left: place.x, top: place.y }} onKeyDown={keys} onContextMenu={e => e.preventDefault()}>
            {items.map((item, i) => {
                if (item === 'line') return <hr key={i} />
                if (item.colors) return (
                    <div key={i} className="swatches" role="group" aria-label={item.label}>
                        {COLORS.map(c => <button key={c} role="menuitemradio" aria-checked={(item.colors!.value ?? 'brass') === c} aria-label={t(`color ${c}`)} className={`swatch c-${c}`} onClick={() => { onClose(); item.colors!.onPick(c === 'brass' ? null : c) }}>{(item.colors!.value ?? 'brass') === c && <Check />}</button>)}
                    </div>
                )
                const Icon = item.icon
                const inside = <>{Icon ? <Icon /> : <span className="gap" />}<span>{item.label}</span>{item.keys && <kbd>{item.keys}</kbd>}{item.checked && <Check className="tick" />}</>
                return item.href
                    ? <a key={i} role="menuitem" href={item.href} onClick={onClose}>{inside}</a>
                    : <button key={i} role="menuitem" className={item.danger ? 'danger' : undefined} onClick={() => { onClose(); item.onClick?.() }}>{inside}</button>
            })}
        </div>
    )
}

export function Field({ label, error, hint, ...input }: { label: string; error?: string; hint?: ReactNode } & InputHTMLAttributes<HTMLInputElement>) {
    const id = useId()
    return (
        <div className="field">
            <label htmlFor={id}>{label}</label>
            <input id={id} aria-invalid={!!error} aria-describedby={error || hint ? `${id}-note` : undefined} {...input} />
            {(error || hint) && <p id={`${id}-note`} className={error ? 'error' : 'hint'}>{error ?? hint}</p>}
        </div>
    )
}

export function Avatar({ name, title }: { name: string | null; title?: string }) {
    const text = name?.trim() || '?'
    const tone = [...text].reduce((sum, c) => (sum * 31 + c.codePointAt(0)!) % 360, 7)
    return <span className="avatar" title={title} aria-hidden style={{ '--tone': tone } as React.CSSProperties}>{[...text][0].toUpperCase()}</span>
}

export function KindIcon({ item, className }: { item: Pick<Item, 'folder' | 'mime' | 'name' | 'color'>; className?: string }) {
    const kind = kindOf(item)
    const Icon = icons[kind]
    return <Icon aria-hidden className={`kind k-${kind}${kind === 'folder' ? ` c-${item.color ?? 'brass'}` : ''} ${className ?? ''}`} />
}

/** The mark of the app: an open almirah with three shelves. */
export function Mark() {
    return (
        <svg className="mark" viewBox="0 0 32 32" aria-hidden>
            <path className="m-body" d="M9 3h14a1 1 0 0 1 1 1v23H8V4a1 1 0 0 1 1-1Z" />
            <path className="m-shelf" d="M8 11h16M8 19h16" />
            <path className="m-door" d="M8 4 2.6 6.4A1 1 0 0 0 2 7.3V28l6-1Zm16 0 5.4 2.4a1 1 0 0 1 .6.9V28l-6-1Z" />
            <path className="m-knob" d="M6 14v3m20-3v3M10 27v2m12-2v2" />
        </svg>
    )
}

export function Meter({ value, max }: { value: number; max: number }) {
    const share = max > 0 ? Math.min(1, value / max) : 1
    return <div className={`meter${share > 0.9 ? ' full' : ''}`} role="meter" aria-valuenow={Math.round(share * 100)} aria-valuemin={0} aria-valuemax={100} aria-label={t('Room in use')}><i style={{ width: `${share * 100}%` }} /></div>
}

export function Switch({ on, onChange, label, hint }: { on: boolean; onChange: (on: boolean) => void; label: string; hint?: string }) {
    return (
        <label className="switch">
            <span>{label}{hint && <small>{hint}</small>}</span>
            <input type="checkbox" role="switch" checked={on} onChange={e => onChange(e.target.checked)} /><i />
        </label>
    )
}
