import { Head, router, useForm, usePage } from '@inertiajs/react'
import { KeyRound, Trash2 } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { CopyBox } from '@/components/dialogs'
import { Shell, switchLanguage } from '@/components/Shell'
import { Dialog, Field } from '@/components/ui'
import { api, ApiError } from '@/lib/api'
import { count, t, when } from '@/lib/i18n'
import type { Shared } from '@/lib/types'

interface Token { id: number; name: string; readOnly: boolean; used: string | null; expires: string | null }

export default function Settings({ tokens, recoveryLeft, address }: { tokens: Token[]; recoveryLeft: number; address: string }) {
    const { me, locale } = usePage<Shared>().props
    const profile = useForm({ name: me!.name })
    const password = useForm({ current: '', password: '', password_confirmation: '' })
    const [open, setOpen] = useState<'on' | 'off' | 'key' | null>(null)
    return (
        <Shell>
            <Head title={t('Settings')} />
            <div className="page">
                <h1>{t('Settings')}</h1>
                <section>
                    <div><h2>{t('You')}</h2><p>{t('Others see this name on what you share.')}</p></div>
                    <form className="stack" onSubmit={e => { e.preventDefault(); profile.put('/settings/profile', { preserveScroll: true }) }}>
                        <Field label={t('Name')} value={profile.data.name} onChange={e => profile.setData('name', e.target.value)} error={profile.errors.name} required maxLength={100} />
                        <Field label={t('Email')} value={me!.email} readOnly />
                        <button className="button" disabled={profile.processing || profile.data.name === me!.name}>{t('Save')}</button>
                    </form>
                </section>
                <section>
                    <div><h2>{t('Language')}</h2><p>{t('For pages and for mails.')}</p></div>
                    <div className="choice" role="group" aria-label={t('Language')}>
                        {([['en', 'English'], ['bn', 'বাংলা']] as const).map(([code, name]) => <button key={code} aria-pressed={locale === code} onClick={() => { if (locale !== code) switchLanguage(locale) }}>{name}</button>)}
                    </div>
                </section>
                <section>
                    <div><h2>{t('Password')}</h2><p>{t('A new password signs out your other browsers.')}</p></div>
                    <form className="stack" onSubmit={e => { e.preventDefault(); password.put('/settings/password', { preserveScroll: true, onSuccess: () => password.reset(), onError: () => password.reset('current') }) }}>
                        <input type="text" autoComplete="username" value={me!.email} readOnly hidden />
                        <Field label={t('Password now')} type="password" autoComplete="current-password" required value={password.data.current} onChange={e => password.setData('current', e.target.value)} error={password.errors.current} />
                        <Field label={t('New password')} type="password" autoComplete="new-password" required minLength={8} hint={t('At least 8 characters')} value={password.data.password} onChange={e => password.setData('password', e.target.value)} error={password.errors.password} />
                        <Field label={t('Password again')} type="password" autoComplete="new-password" required value={password.data.password_confirmation} onChange={e => password.setData('password_confirmation', e.target.value)} />
                        <button className="button" disabled={password.processing}>{t('Change the password')}</button>
                    </form>
                </section>
                <section>
                    <div><h2>{t('Sign-in with a code')}</h2><p>{t('Your phone shows a new code every half minute. A stolen password alone opens nothing.')}</p></div>
                    <div className="stack">
                        {me!.twoFactor ? <><p>{t('It is on.')} {count('{n} recovery code is left.', '{n} recovery codes are left.', recoveryLeft)}</p><button className="button" onClick={() => setOpen('off')}>{t('Turn off')}</button></>
                            : <><p>{t('It is off.')}</p><button className="button" onClick={() => setOpen('on')}>{t('Turn on')}</button></>}
                    </div>
                </section>
                <section>
                    <div><h2>{t('Keys for programs')}</h2><p>{t('Programs written for Google Drive work here too: give them this address and a key.')}</p></div>
                    <div className="stack">
                        <CopyBox text={address} />
                        {tokens.length > 0 && <ul className="keys-list">{tokens.map(k => (
                            <li key={k.id}><KeyRound /><span><strong>{k.name}</strong><small>{k.readOnly ? t('Can only read') : t('Can read and write')} · {k.used ? t('used {when}', { when: when(k.used) }) : t('never used')}{k.expires && ` · ${t('until {when}', { when: when(k.expires) })}`}</small></span>
                                <button className="icon-button" aria-label={t('Delete the key "{name}"', { name: k.name })} onClick={() => router.delete(`/settings/tokens/${k.id}`, { preserveScroll: true })}><Trash2 /></button></li>
                        ))}</ul>}
                        <button className="button" onClick={() => setOpen('key')}>{t('Make a key')}</button>
                    </div>
                </section>
            </div>
            {open === 'on' && <CodeOn onClose={() => { setOpen(null); router.reload() }} />}
            {open === 'off' && <CodeOff onClose={() => setOpen(null)} />}
            {open === 'key' && <MakeKey onClose={() => { setOpen(null); router.reload() }} />}
        </Shell>
    )
}

function CodeOn({ onClose }: { onClose: () => void }) {
    const [text, setText] = useState('')
    const [secret, setSecret] = useState<{ secret: string; qr: string } | null>(null)
    const [codes, setCodes] = useState<string[] | null>(null)
    const [error, setError] = useState<string>()
    const go = async (e: FormEvent) => {
        e.preventDefault()
        setError(undefined)
        try {
            if (!secret) setSecret(await api('POST', '/settings/two-factor', { password: text }))
            else setCodes((await api<{ codes: string[] }>('PUT', '/settings/two-factor', { code: text })).codes)
            setText('')
        } catch (error) { setError((error as ApiError).message) }
    }
    if (codes) return (
        <Dialog title={t('Keep these codes')} onClose={onClose}>
            <p>{t('Each one opens your account once, if the phone is lost. They are not shown again.')}</p>
            <ul className="codes">{codes.map(c => <li key={c}>{c}</li>)}</ul>
            <CopyBox text={codes.join(' ')} />
            <footer><button className="button primary" onClick={onClose}>{t('I have kept them')}</button></footer>
        </Dialog>
    )
    return (
        <Dialog title={t('Sign-in with a code')} onClose={onClose}>
            <form className="stack" onSubmit={go}>
                {secret ? <>
                    <p>{t('Scan this picture with an authenticator app, then type the code that it shows.')}</p>
                    <img className="qr" src={secret.qr} alt={t('Picture to scan')} width={200} height={200} />
                    <CopyBox text={secret.secret} />
                    <Field key="code" label={t('Code')} inputMode="numeric" autoComplete="one-time-code" required autoFocus value={text} onChange={e => setText(e.target.value)} error={error} />
                </> : <Field key="password" label={t('Your password')} type="password" autoComplete="current-password" required autoFocus value={text} onChange={e => setText(e.target.value)} error={error} />}
                <footer><button type="button" className="button quiet" onClick={onClose}>{t('Cancel')}</button><button className="button primary">{secret ? t('Turn on') : t('Go on')}</button></footer>
            </form>
        </Dialog>
    )
}

function CodeOff({ onClose }: { onClose: () => void }) {
    const form = useForm({ password: '' })
    return (
        <Dialog title={t('Turn off the code?')} onClose={onClose}>
            <form className="stack" onSubmit={e => { e.preventDefault(); form.delete('/settings/two-factor', { preserveScroll: true, onSuccess: onClose }) }}>
                <p>{t('After that, the password alone opens your account.')}</p>
                <Field label={t('Your password')} type="password" autoComplete="current-password" required autoFocus value={form.data.password} onChange={e => form.setData('password', e.target.value)} error={form.errors.password} />
                <footer><button type="button" className="button quiet" onClick={onClose}>{t('Cancel')}</button><button className="button danger">{t('Turn off')}</button></footer>
            </form>
        </Dialog>
    )
}

function MakeKey({ onClose }: { onClose: () => void }) {
    const [made, setMade] = useState<string | null>(null)
    const [error, setError] = useState<string>()
    if (made) return (
        <Dialog title={t('Your new key')} onClose={onClose}><p>{t('Copy it now. It is not shown again.')}</p><CopyBox text={made} /><footer><button className="button primary" onClick={onClose}>{t('Done')}</button></footer></Dialog>
    )
    const make = async (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault()
        const data = new FormData(e.currentTarget)
        try { setMade((await api<{ token: string }>('POST', '/settings/tokens', { name: data.get('name'), readOnly: data.has('readOnly'), days: data.get('days') ? Number(data.get('days')) : null })).token) } catch (error) { setError((error as ApiError).message) }
    }
    return (
        <Dialog title={t('Make a key')} onClose={onClose}>
            <form className="stack" onSubmit={make}>
                <Field label={t('What is it for?')} name="name" placeholder={t('Backup of the office computer')} required maxLength={100} autoFocus error={error} />
                <div className="field"><label htmlFor="key-days">{t('Works for')}</label><select id="key-days" name="days" defaultValue="90"><option value="30">{t('30 days')}</option><option value="90">{t('90 days')}</option><option value="365">{t('One year')}</option><option value="">{t('Always')}</option></select></div>
                <label className="check"><input type="checkbox" name="readOnly" /> {t('Can only read')}</label>
                <footer><button type="button" className="button quiet" onClick={onClose}>{t('Cancel')}</button><button className="button primary">{t('Make the key')}</button></footer>
            </form>
        </Dialog>
    )
}
