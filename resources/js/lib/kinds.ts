import { Archive, AudioLines, Clapperboard, Code2, File, FileSpreadsheet, FileText, Folder, Image, Presentation, type LucideIcon } from 'lucide-react'
import type { Item } from './types'

export type Kind = 'folder' | 'image' | 'video' | 'audio' | 'pdf' | 'document' | 'spreadsheet' | 'presentation' | 'archive' | 'code' | 'other'

export function kindOf({ folder, mime, name }: Pick<Item, 'folder' | 'mime' | 'name'>): Kind {
    if (folder) return 'folder'
    if (mime.startsWith('image/')) return 'image'
    if (mime.startsWith('video/')) return 'video'
    if (mime.startsWith('audio/')) return 'audio'
    if (mime === 'application/pdf') return 'pdf'
    if (/spreadsheet|ms-excel|text\/csv/.test(mime)) return 'spreadsheet'
    if (/presentation|powerpoint/.test(mime)) return 'presentation'
    if (/zip|x-tar|rar|7z|gzip/.test(mime)) return 'archive'
    if (/wordprocessing|msword|opendocument\.text|rtf|text\/plain|markdown/.test(mime)) return 'document'
    if (isText(mime) || /\.(sql|sh|toml)$/.test(name)) return 'code'
    return 'other'
}

export const icons: Record<Kind, LucideIcon> = {
    folder: Folder, image: Image, video: Clapperboard, audio: AudioLines, pdf: FileText, document: FileText, spreadsheet: FileSpreadsheet,
    presentation: Presentation, archive: Archive, code: Code2, other: File,
}

export const kindNames: Record<Kind, string> = {
    folder: 'Folder', image: 'Picture', video: 'Video', audio: 'Sound', pdf: 'PDF', document: 'Document', spreadsheet: 'Spreadsheet',
    presentation: 'Presentation', archive: 'Archive', code: 'Code', other: 'File',
}

export const isText = (mime: string) => mime.startsWith('text/') || /json|xml|javascript|yaml|toml|\/sql|x-sh|httpd-php/.test(mime) && !/openxml|opendocument/.test(mime)

/** What the app can show without downloading. */
export function previewOf(item: Item): 'image' | 'video' | 'audio' | 'pdf' | 'csv' | 'markdown' | 'text' | null {
    if (/^image\/(png|jpeg|gif|webp|avif|bmp|svg\+xml|x-icon)$/.test(item.mime)) return 'image'
    if (item.mime.startsWith('video/')) return 'video'
    if (item.mime.startsWith('audio/')) return 'audio'
    if (item.mime === 'application/pdf') return 'pdf'
    if (item.size > 2_000_000) return null
    if (item.mime === 'text/csv') return 'csv'
    if (item.mime === 'text/markdown') return 'markdown'
    return isText(item.mime) ? 'text' : null
}

export const canWrite = (item: Pick<Item, 'role'>) => item.role === 'owner' || item.role === 'writer'
