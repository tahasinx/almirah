import { Link } from '@inertiajs/react'
import { Gate } from '@/components/Gate'
import { t } from '@/lib/i18n'

export default function Closed() {
    return <Gate title={t('You need an invitation')} text={t('Ask somebody who has an account to share something with you, or to invite you. If you had an invitation, it may have run out.')}><Link href="/login" className="button large">{t('Sign in')}</Link></Gate>
}
