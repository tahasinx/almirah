import { useForm } from '@inertiajs/react'
import { Gate } from '@/components/Gate'
import { Field } from '@/components/ui'
import { t } from '@/lib/i18n'

export default function TwoFactor() {
    const form = useForm({ code: '' })
    return (
        <Gate title={t('Your code')} text={t('Type the six digits from the app on your phone, or one of your recovery codes.')}>
            <form className="stack" onSubmit={e => { e.preventDefault(); form.post('/two-factor', { onError: () => form.reset() }) }}>
                <Field label={t('Code')} autoComplete="one-time-code" inputMode="text" required autoFocus value={form.data.code} onChange={e => form.setData('code', e.target.value)} error={form.errors.code} />
                <button className="button primary large" disabled={form.processing}>{t('Sign in')}</button>
            </form>
        </Gate>
    )
}
