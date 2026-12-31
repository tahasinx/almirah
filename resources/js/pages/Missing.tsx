import { Link, usePage } from '@inertiajs/react'
import { Gate } from '@/components/Gate'
import { t } from '@/lib/i18n'
import type { Shared } from '@/lib/types'

export default function Missing() {
    const { me } = usePage<Shared>().props
    return (
        <Gate title={t('Nothing to see here')} text={me ? t('It may be deleted, or it is not shared with {email}. Ask its owner.', { email: me.email }) : t('It may be deleted, or you have to sign in to see it.')}>
            {me ? <Link href="/drive" className="button primary large">{t('Go to My Drive')}</Link> : <Link href="/login" className="button primary large">{t('Sign in')}</Link>}
        </Gate>
    )
}
