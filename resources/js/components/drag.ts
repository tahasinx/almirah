import type { DragEvent } from 'react'
import type { Item } from '@/lib/types'

const TYPE = 'application/x-almirah'
let now: Item[] = []

export function drag(e: DragEvent, items: Item[]) {
    now = items
    e.dataTransfer.setData(TYPE, 'items')
    e.dataTransfer.effectAllowed = 'move'
    const ghost = document.createElement('div')
    ghost.className = 'ghost'
    ghost.textContent = items.length === 1 ? items[0].name : `${items[0].name} +${items.length - 1}`
    document.body.append(ghost)
    e.dataTransfer.setDragImage(ghost, 12, 12)
    setTimeout(() => ghost.remove())
}

export const hasItems = (e: DragEvent) => e.dataTransfer.types.includes(TYPE)
export const hasFiles = (e: DragEvent) => e.dataTransfer.types.includes('Files')
export const dragged = (e: DragEvent) => hasItems(e) ? now : []
