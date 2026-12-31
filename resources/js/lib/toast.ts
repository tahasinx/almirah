import { useSyncExternalStore } from 'react'
import { ApiError } from './api'
import { t } from './i18n'

export interface Toast { id: number; text: string; bad?: boolean; undo?: () => void }

let toasts: Toast[] = []
let next = 1
const listeners = new Set<() => void>()
const set = (to: Toast[]) => { toasts = to; listeners.forEach(l => l()) }

export const useToasts = () => useSyncExternalStore(l => { listeners.add(l); return () => { listeners.delete(l) } }, () => toasts)
export const dismiss = (id: number) => set(toasts.filter(x => x.id !== id))
export function toast(text: string, options: Omit<Toast, 'id' | 'text'> = {}) {
    const id = next++
    set([...toasts.slice(-2), { id, text, ...options }])
    setTimeout(() => dismiss(id), options.undo ? 9000 : 5000)
}
export const failed = (error: unknown) => toast(error instanceof ApiError ? error.message : t('Something went wrong.'), { bad: true })
