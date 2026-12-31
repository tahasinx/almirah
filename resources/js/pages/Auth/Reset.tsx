import { useForm } from '@inertiajs/react'
import { Gate } from '@/components/Gate'
import { Field } from '@/components/ui'
import { t } from '@/lib/i18n'

export default function Reset({ token, email }: { token: string; email: string | null }) {
    const form = useForm({ token, email: email ?? '', password: '', password_confirmation: '' })
    return (
        <Gate title={t('A new password')}>
            <form className="stack" onSubmit={e => { e.preventDefault(); form.post('/reset-password') }}>
                <Field label={t('Email')} type="email" autoComplete="username" required value={form.data.email} onChange={e => form.setData('email', e.target.value)} error={form.errors.email} />
                <Field label={t('New password')} type="password" autoComplete="new-password" required minLength={8} autoFocus hint={t('At least 8 characters')} value={form.data.password} onChange={e => form.setData('password', e.target.value)} error={form.errors.password} />
                <Field label={t('Password again')} type="password" autoComplete="new-password" required value={form.data.password_confirmation} onChange={e => form.setData('password_confirmation', e.target.value)} />
                <button className="button primary large" disabled={form.processing}>{t('Change the password')}</button>
            </form>
        </Gate>
    )
}
