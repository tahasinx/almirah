import { t } from './i18n'

export class ApiError extends Error {
    constructor(message: string, public status: number, public data: Record<string, unknown> = {}) { super(message) }
}

const token = () => decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '')

export async function api<T = unknown>(method: string, url: string, body?: unknown, options: { headers?: Record<string, string>; signal?: AbortSignal } = {}): Promise<T> {
    const raw = body instanceof Blob
    let response: Response
    try {
        response = await fetch(url, {
            method, signal: options.signal, credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': token(), ...(raw ? { 'Content-Type': 'application/octet-stream' } : body ? { 'Content-Type': 'application/json' } : {}), ...options.headers },
            body: raw ? body : body ? JSON.stringify(body) : undefined,
        })
    } catch (error) {
        if ((error as Error).name === 'AbortError') throw error
        throw new ApiError(t('No connection to the server.'), 0)
    }
    const data = await response.json().catch(() => ({})) as Record<string, unknown>
    if (response.status === 401) location.assign('/login')
    if (response.status === 419) throw new ApiError(t('The page was open for too long. Load it again.'), 419)
    if (!response.ok) {
        const first = Object.values((data.errors ?? {}) as Record<string, string[]>)[0]?.[0]
        throw new ApiError(first ?? (data.message as string) ?? t('Something went wrong.'), response.status, data)
    }
    return data as T
}
