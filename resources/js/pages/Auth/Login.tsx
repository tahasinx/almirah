import { Link, useForm } from '@inertiajs/react'
import { Gate } from '@/components/Gate'
import { Field } from '@/components/ui'
import { t } from '@/lib/i18n'

export default function Login({ demo }: { demo: boolean }) {
    const form = useForm({ email: demo ? 'rina@almirah.test' : '', password: demo ? 'password' : '', remember: false })
    return (
        <Gate title={t('Sign in')} text={demo ? t('This is a demo. Rina works at an invented company; the fields are filled in for you.') : undefined}>
            <form className="stack" onSubmit={e => { e.preventDefault(); form.post('/login', { onError: () => form.reset('password') }) }}>
                <Field label={t('Email')} type="email" autoComplete="username" required autoFocus value={form.data.email} onChange={e => form.setData('email', e.target.value)} error={form.errors.email} />
                <Field label={t('Password')} type="password" autoComplete="current-password" required value={form.data.password} onChange={e => form.setData('password', e.target.value)} error={form.errors.password} />
                <div className="split"><label className="check"><input type="checkbox" checked={form.data.remember} onChange={e => form.setData('remember', e.target.checked)} /> {t('Keep me signed in')}</label><Link href="/forgot-password">{t('Forgot the password?')}</Link></div>
                <button className="button primary large" disabled={form.processing}>{t('Sign in')}</button>
            </form>
        </Gate>
    )
}
