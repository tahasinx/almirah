import { Head, router, usePage } from '@inertiajs/react'
import { Preview } from '@/components/Preview'
import { Toasts } from '@/components/Shell'
import type { Item, Shared } from '@/lib/types'

export default function File({ item }: { item: Item }) {
    const { me } = usePage<Shared>().props
    const back = () => { if (history.length > 1 && document.referrer.startsWith(location.origin)) history.back(); else router.visit(item.parent ? `/folders/${item.parent}` : me ? (item.owner.me ? '/drive' : '/shared') : '/') }
    return <><Head title={item.name} /><Preview item={item} onClose={back} alone /><Toasts /></>
}
