import type { Labels, Locale } from './types'

type Failure = { code?: string, errors?: Record<string, string[]>, warnings?: string[] }
export class Problem extends Error {
    constructor(public status: number, public payload: Failure = {}, public retryAfter?: number) {
        super('Request failed (' + status + ')')
    }
    fields(): Labels {
        return Object.fromEntries(Object.entries(this.payload.errors || {}).map(([k, messages]) => [k, messages[0] || '']))
    }
}

// Only ever used on the client. Never persist proof material or package data in history.
let token = ''
let activeSession: Promise<unknown> | null = null

export async function api<T = Record<string, never>>(
    locale: Locale, path: string, method: 'GET' | 'POST' | 'PATCH' | 'PUT' | 'DELETE' = 'GET',
    body: unknown = {}, retry = true, signal?: AbortSignal,
): Promise<T> {
    if (typeof window === 'undefined') throw new Error('Private API requires a browser session')
    if (method !== 'GET' && !token) {
        activeSession ||= api(locale, 'session').finally(() => { activeSession = null })
        await activeSession
    }
    const response = await fetch('/api/' + path, {
        method, signal, mode: 'same-origin', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
        // The global no-referrer policy can turn a same-origin POST's Origin into
        // "null" in WebKit and Firefox. Send only the site root on our own writes.
        ...(method === 'GET' ? {} : {referrerPolicy:'same-origin' as const, referrer:location.origin + '/'}),
        headers: {
            'Accept': 'application/json', 'X-Locale': locale, 'X-Requested-With': 'XMLHttpRequest',
            ...(method === 'GET' ? {} : { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token }),
        },
        body: method !== 'GET' ? JSON.stringify(body) : undefined,
    })

    const json = await response.json().catch(() => null)
    if (response.status === 419 && retry && method !== 'GET') {
        token = ''
        return api<T>(locale, path, method, body, false, signal)
    }
    if (!response.ok || !json) {
        throw new Problem(response.status, json || {}, Number(response.headers.get('Retry-After')) || undefined)
    }
    if (json.csrf_token) token = json.csrf_token
    return json as T
}

export function describe(error: unknown, locale: Locale) {
    const messages = {
        network: ['Check your connection and try again.', 'Controleer je verbinding en probeer opnieuw.', 'Vérifiez votre connexion et réessayez.', 'Verbindung prüfen und erneut versuchen.'],
        wait: ['Too many attempts. Please wait a moment.', 'Te veel pogingen. Wacht even.', 'Trop de tentatives. Patientez un instant.', 'Zu viele Versuche. Bitte warte kurz.'],
        fresh: ['Enter your recovery key again to continue.', 'Voer je herstelsleutel opnieuw in.', 'Saisissez à nouveau votre clé de récupération.', 'Gib deinen Wiederherstellungsschlüssel erneut ein.'],
        missing: ['Access expired or code not recognised.', 'Toegang verlopen of code niet herkend.', 'Accès expiré ou code non reconnu.', 'Zugriff abgelaufen oder Code nicht erkannt.'],
        conflict: ['This changed elsewhere. Reload to review the latest version.', 'Er is iets gewijzigd. Herlaad voor de laatste versie.', 'Modification depuis un autre appareil. Rechargez la page.', 'Geändert auf einem anderen Gerät. Bitte lade die Seite neu.'],
        invalid: ['Check the highlighted answers.', 'Controleer de gemarkeerde antwoorden.', 'Vérifiez les réponses indiquées.', 'Prüfe die markierten Antworten.'],
        permission: ['This action needs full access.', 'Volledige toegang vereist.', 'Accès complet requis.', 'Vollzugriff erforderlich.'],
        failed: ['We couldn’t complete that. Please try again.', 'Dit is niet gelukt. Probeer opnieuw.', 'Échec de la demande. Veuillez réessayer.', 'Das hat nicht geklappt. Bitte erneut versuchen.'],
    }
    const i = { en: 0, nl: 1, fr: 2, de: 3 }[locale]
    if (!(error instanceof Problem)) return messages.network[i]
    if (error.payload.code === 'fresh_proof_required') return messages.fresh[i]
    return ({ 404: messages.missing, 403: messages.permission, 409: messages.conflict, 422: messages.invalid,
        429: messages.wait } as Record<number, string[]>)[error.status]?.[i] || messages.failed[i]
}
