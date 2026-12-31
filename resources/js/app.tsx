import { createInertiaApp } from '@inertiajs/react'
import { createRoot } from 'react-dom/client'
import '@fontsource-variable/onest'
import '@fontsource-variable/anek-bangla'
import { setLocale } from './lib/i18n'
import type { Shared } from './lib/types'
import './styles.css'

const pages = import.meta.glob<{ default: React.ComponentType }>('./pages/**/*.tsx')

void createInertiaApp({
    title: title => title ? `${title} · Almirah` : 'Almirah',
    resolve: async name => (await pages[`./pages/${name}.tsx`]()).default,
    setup({ el, App, props }) {
        setLocale((props.initialPage.props as unknown as Shared).locale)
        createRoot(el!).render(<App {...props} />)
    },
    progress: { color: '#c48a1b', delay: 200 },
})
