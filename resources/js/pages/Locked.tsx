import { useForm } from '@inertiajs/react'
import { Gate } from '@/components/Gate'
import { Field } from '@/components/ui'
import { t } from '@/lib/i18n'

export default function Locked({ id }: { id: string }) {
    const form = useForm({ password: '' })
    return (
        <Gate title={t('This link has a password')} text={t('The person who sent you the link can tell you what it is.')}>
            <form className="stack" onSubmit={e => { e.preventDefault(); form.post(`/unlock/${id}`) }}>
                <Field label={t('Password')} type="password" autoComplete="off" required autoFocus value={form.data.password} onChange={e => form.setData('password', e.target.value)} error={form.errors.password} />
                <button className="button primary large" disabled={form.processing}>{t('Open')}</button>
            </form>
        </Gate>
    )
}
