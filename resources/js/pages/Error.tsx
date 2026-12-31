import { Link } from '@inertiajs/react'
import { Gate } from '@/components/Gate'
import { t } from '@/lib/i18n'

const texts: Record<number, [string, string]> = {
    403: ['This door stays closed', 'Your account may not open this page.'],
    404: ['This page does not exist', 'The address may be wrong, or the page is gone.'],
    419: ['The page was open for too long', 'Go back, load the page again, and try once more.'],
    429: ['Too fast', 'Wait a minute, then try again.'],
    503: ['Back in a moment', 'The server is being looked after. Your files are safe.'],
}

export default function Error({ status }: { status: number }) {
    const [title, text] = texts[status] ?? ['Something went wrong', 'It is our fault, and it is written down. Try again in a moment.']
    return <Gate title={t(title)} text={t(text)}><Link href="/" className="button large">{t('Go to the start')}</Link></Gate>
}
