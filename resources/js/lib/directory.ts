import { shallowReactive } from 'vue'
import type { Catalog, Input, Locale, Labels } from './types'

type Dictionary = Partial<Pick<Catalog,'countries' | 'packs' | 'roles'>>
const local = shallowReactive(new Map<string,Dictionary>())
const supplemental = shallowReactive(new Map<string,Labels>())

export function termsFor(locale: Locale, country: string) {
    return supplemental.get(locale + '/terms-' + country)
}

const pending = new Map<string, Promise<void>>()

/** This cache holds public dictionaries only. No draft, search term or identifier is a cache key. */
export function expanded(base: Catalog, locale: Locale): Catalog {
    const extension = local.get(locale)
    if (!extension) return base
    return {
        ...base,
        countries: { ...base.countries, ...extension.countries },
        packs: { ...base.packs, ...extension.packs },
        roles: extension.roles || base.roles,
    }
}

export function ready(locale: Locale, code: string) {
    if (code.startsWith('terms-')) return supplemental.has(locale + '/' + code)
    const current = local.get(locale)
    return Boolean(code === 'jobs' ? current?.roles : current?.countries?.[code])
}

export function loadDirectory(locale: Locale, code: string) {
    if (typeof window === 'undefined' || ready(locale, code)) return Promise.resolve()
    if (!/^(?:jobs|(?:terms-)?[A-Z]{2})$/.test(code)) return Promise.reject(new Error('Invalid directory'))
    const key = locale + '/' + code
    const inFlight = pending.get(key)
    if (inFlight) return inFlight
    const controller = new AbortController()
    const timer = setTimeout(() => controller.abort(), 16000)
    const request = fetch('/api/vocabulary/' + key, {
        credentials: 'omit', mode: 'same-origin', referrerPolicy: 'no-referrer', redirect: 'error',
        signal: controller.signal, headers: {Accept:'application/json'},
    }).then(async response => {
        if (!response.ok) throw new Error('Unavailable directory')
        const data = await response.json() as Dictionary & {terms?: Labels}
        const current = local.get(locale)
        if (code.startsWith('terms-') && data.terms && Object.keys(data.terms).length) {
            // Keep a small working set on phones even if someone changes countries frequently.
            if (supplemental.size >= 3) supplemental.delete(supplemental.keys().next().value!)
            supplemental.set(key,data.terms)
        } else if (code === 'jobs' && data.roles?.software_engineer) {
            local.set(locale,{ ...current, roles: data.roles })
        } else if (data.countries?.[code]?.cities && data.packs?.[code]?.benefits) {
            local.set(locale, { ...current, countries: { ...current?.countries, ...data.countries },
                packs: { ...current?.packs, ...data.packs } })
        } else throw new Error('Invalid directory')
    }).finally(() => { clearTimeout(timer); pending.delete(key) })
    pending.set(key,request)
    return request
}

export function loadProfiles(locale: Locale, items: Input[], initial?: Catalog['roles']) {
    const codes = new Set(items.map(item => item.country))
    if (items.some(item => item.role && !initial?.[item.role])) codes.add('jobs')
    return Promise.all(Array.from(codes, code => loadDirectory(locale, code)))
}
