import { router } from '@inertiajs/react'
import { api } from '@/lib/api'
import { count, t } from '@/lib/i18n'
import { failed, toast } from '@/lib/toast'
import type { Item } from '@/lib/types'

/** Loads the lists again, and the room in use. */
export const refresh = () => router.reload({ preserveUrl: true })

const ids = (items: Item[]) => items.map(i => i.id)
const named = (items: Item[], one: string, many: string) => items.length === 1 ? t(one, { name: items[0].name }) : t(many, { n: items.length })

async function run(work: () => Promise<unknown>) {
    try { await work(); refresh() } catch (error) { failed(error); refresh() }
}

export const star = (items: Item[], on: boolean) => run(() => api('POST', '/items/star', { ids: ids(items), on }))

export const trash = (items: Item[]) => run(async () => {
    await api('POST', '/items/trash', { ids: ids(items) })
    toast(named(items, '"{name}" is in the trash', '{n} items are in the trash'), { undo: () => void run(() => api('POST', '/items/restore', { ids: ids(items) })) })
})

export const restore = (items: Item[]) => run(async () => {
    await api('POST', '/items/restore', { ids: ids(items) })
    toast(named(items, '"{name}" is back', '{n} items are back'))
})

export const deleteForever = (items: Item[]) => run(async () => {
    await api('POST', '/items/delete', { ids: ids(items) })
    toast(count('{n} item deleted for good', '{n} items deleted for good', items.length))
})

export const move = (items: Item[], to: { id: string | null; name: string }) => run(async () => {
    const { from } = await api<{ from: Record<string, string | null> }>('POST', '/items/move', { ids: ids(items), to: to.id })
    toast(t(items.length === 1 ? '"{name}" moved to "{to}"' : '{n} items moved to "{to}"', { name: items[0].name, n: items.length, to: to.name }), {
        undo: () => void run(() => Promise.all(Object.entries(from).map(([id, parent]) => api('POST', '/items/move', { ids: [id], to: parent })))),
    })
})

export const copy = (items: Item[], to?: string | null) => run(async () => {
    await api('POST', '/items/copy', { ids: ids(items), ...(to === undefined ? {} : { to }) })
    toast(count('{n} copy made', '{n} copies made', items.length))
})

export const leave = (items: Item[]) => run(async () => {
    await api('POST', '/items/leave', { ids: ids(items) })
    toast(named(items, '"{name}" is off your list', '{n} items are off your list'))
})

export const recolor = (items: Item[], color: string | null) => run(() => Promise.all(items.filter(i => i.folder).map(i => api('PATCH', `/items/${i.id}`, { color }))))

export const download = (items: Item[]) => {
    location.assign(items.length === 1 ? `/items/${items[0].id}/download` : `/download?${items.map(i => `ids[]=${i.id}`).join('&')}`)
}

export const linkTo = (id: string) => `${location.origin}/open/${id}`

export async function copyLink(item: Item) {
    try {
        await navigator.clipboard.writeText(linkTo(item.id))
        toast(t('Link copied'))
    } catch { toast(linkTo(item.id)) }
}
