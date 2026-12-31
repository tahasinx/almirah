import { Head, router, usePage } from '@inertiajs/react'
import { useState, type FormEvent } from 'react'
import { CopyBox } from '@/components/dialogs'
import { Shell } from '@/components/Shell'
import { Avatar, Dialog, Field, Meter, Switch } from '@/components/ui'
import { api, ApiError } from '@/lib/api'
import { count, n, size, t } from '@/lib/i18n'
import { toast } from '@/lib/toast'
import type { Shared } from '@/lib/types'

interface User { id: number; name: string; email: string; admin: boolean; disabled: boolean; twoFactor: boolean; quota: number | null; usage: number; since: string }
interface Props { users: User[]; settings: { members_can_invite: boolean; members_can_link: boolean }; stored: number; counted: number; files: number }
const GB = 1024 ** 3

export default function Admin({ users, settings, stored, counted, files }: Props) {
    const { me } = usePage<Shared>().props
    const [open, setOpen] = useState<User | 'invite' | null>(null)
    const set = (key: string, value: boolean) => router.put('/admin/settings', { [key]: value }, { preserveScroll: true })
    return (
        <Shell>
            <Head title={t('Administration')} />
            <div className="page wide">
                <h1>{t('Administration')}</h1>
                <p className="lead">{t('{files} files need {stored} on the disk. Without storing the same content once, they would need {counted}.', { files: n(files), stored: size(stored), counted: size(counted) })}</p>
                <div className="page-head"><h2>{count('{n} person', '{n} people', users.length)}</h2><button className="button primary" onClick={() => setOpen('invite')}>{t('Invite somebody')}</button></div>
                <ul className="members">
                    {users.map(u => (
                        <li key={u.id} data-off={u.disabled || undefined}>
                            <Avatar name={u.name} />
                            <span className="who"><strong>{u.name}</strong><small>{u.email}</small></span>
                            <span className="what">{[u.admin && t('Administrator'), u.disabled && t('Blocked'), u.twoFactor && t('Signs in with a code')].filter(Boolean).join(', ') || t('Member')}</span>
                            <span className="use">{u.quota !== null && <Meter value={u.usage} max={u.quota} />}<small>{u.quota === null ? t('{used}, no limit', { used: size(u.usage) }) : t('{used} of {all}', { used: size(u.usage), all: size(u.quota) })}</small></span>
                            <button className="button small" onClick={() => setOpen(u)}>{t('Change')}</button>
                        </li>
                    ))}
                </ul>
                <section>
                    <div><h2>{t('What members may do')}</h2><p>{t('Administrators may always do both.')}</p></div>
                    <div className="stack">
                        <Switch on={settings.members_can_link} onChange={on => set('members_can_link', on)} label={t('Share with everybody who has the link')} />
                        <Switch on={settings.members_can_invite} onChange={on => set('members_can_invite', on)} label={t('Invite people from outside')} hint={t('By sharing something with an address that has no account')} />
                    </div>
                </section>
            </div>
            {open === 'invite' && <Invite onClose={() => { setOpen(null); router.reload() }} />}
            {open && open !== 'invite' && <Change user={open} self={open.email === me!.email} onClose={() => setOpen(null)} />}
        </Shell>
    )
}

function Invite({ onClose }: { onClose: () => void }) {
    const [url, setUrl] = useState<string | null>(null)
    const [error, setError] = useState<string>()
    const send = async (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault()
        try { setUrl((await api<{ url: string }>('POST', '/admin/invitations', { email: new FormData(e.currentTarget).get('email') })).url) } catch (error) { setError((error as ApiError).message) }
    }
    return (
        <Dialog title={t('Invite somebody')} onClose={onClose}>
            {url ? <><p>{t('The invitation is on its way. You can also send this link yourself. It works for 30 days.')}</p><CopyBox text={url} /><footer><button className="button primary" onClick={onClose}>{t('Done')}</button></footer></>
                : <form className="stack" onSubmit={send}><Field label={t('Email')} name="email" type="email" required autoFocus error={error} /><footer><button type="button" className="button quiet" onClick={onClose}>{t('Cancel')}</button><button className="button primary">{t('Send the invitation')}</button></footer></form>}
        </Dialog>
    )
}

function Change({ user, self, onClose }: { user: User; self: boolean; onClose: () => void }) {
    const [limited, setLimited] = useState(user.quota !== null)
    const [gb, setGb] = useState(user.quota === null ? '15' : String(+(user.quota / GB).toFixed(2)))
    const [admin, setAdmin] = useState(user.admin)
    const [disabled, setDisabled] = useState(user.disabled)
    const save = (e: FormEvent) => {
        e.preventDefault()
        router.patch(`/admin/users/${user.id}`, { quota: limited ? Math.round(Number(gb) * GB) : null, admin, disabled }, { preserveScroll: true, onSuccess: onClose, onError: errors => toast(Object.values(errors)[0], { bad: true }) })
    }
    return (
        <Dialog title={user.name} onClose={onClose}>
            <form className="stack" onSubmit={save}>
                <Switch on={limited} onChange={setLimited} label={t('Limit the room')} />
                {limited && <Field label={t('Room in GB')} type="number" min={0} step="any" required value={gb} onChange={e => setGb(e.target.value)} />}
                {!self && <><Switch on={admin} onChange={setAdmin} label={t('Administrator')} hint={t('Looks after people and settings. Does not see their files.')} />
                    <Switch on={disabled} onChange={setDisabled} label={t('Blocked')} hint={t('Cannot sign in. Files and shares stay.')} /></>}
                <footer><button type="button" className="button quiet" onClick={onClose}>{t('Cancel')}</button><button className="button primary">{t('Save')}</button></footer>
            </form>
        </Dialog>
    )
}
