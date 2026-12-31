import { bn } from './bn'

/** English sentences are the keys. The language is set once, before the first page is drawn. */
let locale: 'en' | 'bn' = 'en'

export const setLocale = (to: 'en' | 'bn') => { locale = to }
export const isBangla = () => locale === 'bn'

const digits = (text: string) => locale === 'bn' ? text.replace(/\d/g, d => '০১২৩৪৫৬৭৮৯'[+d]) : text

export function t(key: string, values: Record<string, string | number> = {}): string {
    const text = locale === 'bn' ? bn[key] ?? key : key
    return text.replace(/\{(\w+)\}/g, (_, name: string) => typeof values[name] === 'number' ? n(values[name]) : values[name] ?? '')
}

/** One or many. Bangla does not change the word. */
export const count = (one: string, many: string, value: number) => t(value === 1 ? one : many, { n: value })

export const n = (value: number, places = 0) =>
    digits(new Intl.NumberFormat(locale === 'bn' ? 'en-IN' : 'en-GB', { maximumFractionDigits: places }).format(value))

export function size(bytes: number): string {
    const units = ['B', 'KB', 'MB', 'GB', 'TB']
    let i = 0
    while (bytes >= 1024 && i < units.length - 1) { bytes /= 1024; i++ }
    return `${n(bytes, bytes < 10 && i > 0 ? 1 : 0)} ${units[i]}`
}

const intl = (options: Intl.DateTimeFormatOptions) => new Intl.DateTimeFormat(locale === 'bn' ? 'bn-BD' : 'en-GB', options)

/** The time for today, the day for this year, the full date before that. */
export function when(iso: string): string {
    const date = new Date(iso), now = new Date()
    if (date.toDateString() === now.toDateString()) return intl({ hour: 'numeric', minute: '2-digit' }).format(date)
    return intl({ day: 'numeric', month: 'short', ...(date.getFullYear() === now.getFullYear() ? {} : { year: 'numeric' }) }).format(date)
}

export const fullDate = (iso: string) => intl({ day: 'numeric', month: 'long', year: 'numeric', hour: 'numeric', minute: '2-digit' }).format(new Date(iso))
