export type Role = 'reader' | 'commenter' | 'writer' | 'owner'

export interface Item {
    id: string
    name: string
    folder: boolean
    mime: string
    size: number
    color: string | null
    parent: string | null
    modified: string
    created: string
    trashed: string | null
    owner: { name: string; email: string | null; me: boolean }
    editor: string | null
    starred: boolean
    shared: boolean
    role: Role | null
    thumbnail: string | null
    width: number | null
    height: number | null
    version: string | null
}

export interface Person { id: number; name: string | null; email: string | null; role: Role; me: boolean; from: { id: string; name: string } | null }
export interface LinkAccess { id: number; role: Role; password: boolean; expires: string | null; from: { id: string; name: string } | null }
export interface Version { id: number; size: number; by: string | null; at: string; keep: boolean }
export interface Event { id: number; by: string | null; action: string; data: Record<string, string>; at: string }
export interface Details {
    item: Item
    description: string | null
    writersCanShare: boolean
    content: { files: number; size: number } | null
    place: { id: string; name: string } | null
    canShare: boolean
    owner: { name: string; email: string }
    people: Person[]
    links: LinkAccess[]
    versions: Version[]
    activity: Event[]
}
export interface Remark { id: number; by: string; mine: boolean; body: string; at: string; resolved?: boolean; replies?: Remark[] }

export interface Me {
    name: string
    email: string
    admin: boolean
    quota: number | null
    usage: number
    twoFactor: boolean
    canLink: boolean
    canInvite: boolean
}

export interface Shared { app: string; locale: 'en' | 'bn'; me: Me | null; notice: string | null; [key: string]: unknown }

export type View = 'drive' | 'folder' | 'recent' | 'starred' | 'shared' | 'trash' | 'storage' | 'search'
export type SortKey = 'name' | 'modified' | 'size'

declare module '@inertiajs/core' {
    export interface InertiaConfig { sharedPageProps: Shared }
}
