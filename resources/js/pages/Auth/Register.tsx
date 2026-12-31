import { useForm } from '@inertiajs/react'
import { Gate } from '@/components/Gate'
import { Field } from '@/components/ui'
import { t } from '@/lib/i18n'

export default function Register({ email, action }: { email: string | null; action: string }) {
    const form = useForm({ name: '', email: email ?? '', password: '', password_confirmation: '' })
    return (
        <Gate title={email ? t('Make your account') : t('The first account')} text={email ? t('You were invited as {email}.', { email }) : t('This server is new. Whoever signs up first looks after it and invites the others.')}>
            <form className="stack" onSubmit={e => { e.preventDefault(); form.post(action) }}>
                <Field label={t('Your name')} autoComplete="name" required autoFocus value={form.data.name} onChange={e => form.setData('name', e.target.value)} error={form.errors.name} />
                {!email && <Field label={t('Email')} type="email" autoComplete="username" required value={form.data.email} onChange={e => form.setData('email', e.target.value)} error={form.errors.email} />}
                <Field label={t('Password')} type="password" autoComplete="new-password" required minLength={8} hint={t('At least 8 characters')} value={form.data.password} onChange={e => form.setData('password', e.target.value)} error={form.errors.password} />
                <Field label={t('Password again')} type="password" autoComplete="new-password" required value={form.data.password_confirmation} onChange={e => form.setData('password_confirmation', e.target.value)} />
                <button className="button primary large" disabled={form.processing}>{t('Make the account')}</button>
            </form>
        </Gate>
    )
}
