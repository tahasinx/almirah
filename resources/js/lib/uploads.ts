import { useSyncExternalStore } from 'react'
import { api, ApiError } from './api'
import { t } from './i18n'
import { kindOf } from './kinds'
import type { Details, Item } from './types'

/** Sends files in pieces, three at a time, and goes on where it stopped after a broken connection. */
const PIECE = 4 * 1024 * 1024
const AT_ONCE = 3
/** Kinds whose preview picture is made by a background job after the bytes are in. */
const GETS_THUMBNAIL = new Set(['image', 'video', 'pdf'])

export interface Job {
    key: number
    name: string
    size: number
    sent: number
    state: 'waiting' | 'sending' | 'asking' | 'done' | 'failed'
    error?: string
    file: File
    path: string[]
    parent: string | null
    replaces?: string
    same: 'ask' | 'version' | 'both'
    id?: string
    item?: Item
    /** The file is in, but a queued job is still making its preview. */
    processing?: boolean
    abort?: AbortController
}

let jobs: Job[] = []
let next = 1
/** The answer to "this name is taken", if it was given for all. */
let forAll: 'version' | 'both' | null = null
const listeners = new Set<() => void>()
const finished = new Set<(job: Job) => void>()

const change = (key: number, with_: Partial<Job>) => { jobs = jobs.map(j => j.key === key ? { ...j, ...with_ } : j); listeners.forEach(l => l()) }
const get = (key: number) => jobs.find(j => j.key === key)

export const useUploads = () => useSyncExternalStore(l => { listeners.add(l); return () => { listeners.delete(l) } }, () => jobs)
export const onUploaded = (l: (job: Job) => void) => { finished.add(l); return () => { finished.delete(l) } }

export interface Picked { file: File; path: string[] }

export function upload(files: Picked[], parent: string | null, replaces?: string) {
    if (!jobs.some(j => j.state === 'sending' || j.state === 'waiting' || j.state === 'asking')) forAll = null
    jobs = [...jobs, ...files.map(({ file, path }) => ({ key: next++, name: file.name, size: file.size, sent: 0, state: 'waiting' as const, file, path, parent, replaces, same: replaces ? 'both' as const : 'ask' as const }))]
    listeners.forEach(l => l())
    go()
}

export function answer(key: number, how: 'version' | 'both' | 'skip', all: boolean) {
    if (all && how !== 'skip') forAll = how
    for (const job of jobs.filter(j => j.state === 'asking' && (all || j.key === key))) {
        if (how === 'skip') cancel(job.key)
        else change(job.key, { state: 'waiting', same: how })
    }
    go()
}

export function cancel(key: number) {
    const job = get(key)
    job?.abort?.abort()
    if (job?.id && job.state !== 'done') void api('DELETE', `/uploads/${job.id}`).catch(() => undefined)
    jobs = jobs.filter(j => j.key !== key)
    listeners.forEach(l => l())
    go()
}

export const retry = (key: number) => { change(key, { state: 'waiting', error: undefined }); go() }
export const clear = () => { jobs = jobs.filter(j => j.state !== 'done' && j.state !== 'failed'); listeners.forEach(l => l()) }

function go() {
    for (const job of jobs) {
        if (jobs.filter(j => j.state === 'sending').length >= AT_ONCE) return
        if (job.state === 'waiting') void send(job.key)
    }
}

/** Polls a finished upload until its background job has made a preview, or gives up. */
async function watchProcessing(key: number, id: string) {
    for (let tries = 0; tries < 15; tries++) {
        await new Promise(r => setTimeout(r, 1500))
        const job = get(key)
        if (!job || !job.processing) return
        try {
            const { item } = await api<Details>('GET', `/items/${id}`)
            if (item.thumbnail) {
                change(key, { item, processing: false })
                return finished.forEach(l => l(get(key)!))
            }
        } catch { /* it will show as done either way */ }
    }
    change(key, { processing: false })
}

async function send(key: number) {
    const abort = new AbortController()
    change(key, { state: 'sending', abort })
    try {
        const job = get(key)!
        let { id, sent } = job
        let item: Item | null = null
        if (!id) {
            const begun = await api<{ id: string; item: Item | null }>('POST', '/uploads', {
                name: job.name, size: job.size, mime: job.file.type || null, parent: job.parent, path: job.path, replaces: job.replaces, same: job.same === 'ask' && forAll ? forAll : job.same,
            }, { signal: abort.signal })
            id = begun.id
            item = begun.item
            change(key, { id })
        } else sent = (await api<{ received: number }>('GET', `/uploads/${id}`, undefined, { signal: abort.signal })).received

        for (let failures = 0; !item;) {
            try {
                const answer = await api<{ received: number; item: Item | null }>('PUT', `/uploads/${id}`, job.file.slice(sent, sent + PIECE), { signal: abort.signal, headers: { 'Upload-Offset': String(sent) } })
                sent = answer.received
                item = answer.item
                failures = 0
                change(key, { sent })
            } catch (error) {
                if (!(error instanceof ApiError)) throw error
                if (error.status === 409 && typeof error.data.received === 'number') { sent = error.data.received; if (++failures > 5) throw error; continue }
                if ((error.status !== 0 && error.status < 500) || ++failures > 5) throw error
                await new Promise(r => setTimeout(r, 500 * 2 ** failures))
            }
        }
        const waitsOnJob = item !== null && GETS_THUMBNAIL.has(kindOf(item)) && !item.thumbnail
        change(key, { state: 'done', sent: job.size, item, processing: waitsOnJob })
        finished.forEach(l => l(get(key)!))
        if (waitsOnJob) void watchProcessing(key, item!.id)
    } catch (error) {
        if ((error as Error).name === 'AbortError' || !get(key)) return
        if (error instanceof ApiError && error.status === 409 && error.data.taken) change(key, { state: 'asking' })
        else change(key, { state: 'failed', error: error instanceof ApiError ? error.message : t('This file could not be read.') })
    }
    go()
}

/** The files behind a drop, with the folders they lie in. */
export async function fromDrop(data: DataTransfer): Promise<Picked[]> {
    const entries = [...data.items].map(i => i.webkitGetAsEntry?.()).filter(e => e !== null && e !== undefined)
    if (!entries.length) return [...data.files].map(file => ({ file, path: [] }))
    const picked: Picked[] = []
    const walk = async (entry: FileSystemEntry, path: string[]): Promise<void> => {
        if (entry.isFile) {
            const file = await new Promise<File>((ok, no) => (entry as FileSystemFileEntry).file(ok, no))
            if (file.name !== '.DS_Store' && file.name !== 'Thumbs.db') picked.push({ file, path })
        } else {
            const reader = (entry as FileSystemDirectoryEntry).createReader()
            // A reader gives at most 100 entries at a time.
            for (let some; (some = await new Promise<FileSystemEntry[]>((ok, no) => reader.readEntries(ok, no))).length;)
                for (const one of some) await walk(one, [...path, entry.name])
        }
    }
    for (const entry of entries) await walk(entry, [])
    return picked
}

export const fromInput = (files: FileList): Picked[] => [...files].map(file => ({ file, path: file.webkitRelativePath ? file.webkitRelativePath.split('/').slice(0, -1) : [] }))
