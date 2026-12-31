import { Link, useForm } from '@inertiajs/react'
import { Gate } from '@/components/Gate'
import { Field } from '@/components/ui'
import { t } from '@/lib/i18n'

export default function Forgot() {
    const form = useForm({ email: '' })
    return (
        <Gate title={t('A new password')} text={t('We send you a link to choose a new one.')}>
            <form className="stack" onSubmit={e => { e.preventDefault(); form.post('/forgot-password') }}>
                <Field label={t('Email')} type="email" autoComplete="username" required autoFocus value={form.data.email} onChange={e => form.setData('email', e.target.value)} error={form.errors.email} />
                <button className="button primary large" disabled={form.processing}>{t('Send the link')}</button>
                <Link href="/login">{t('Back to sign in')}</Link>
            </form>
        </Gate>
    )
}
