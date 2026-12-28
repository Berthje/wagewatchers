import { choices, facets } from './filters'
import { asQuery, normalize } from './ui'
import type { Catalog, Facet, Filters, Labels, Report, Track } from './types'

export type PublishedSelection = Pick<Report, 'available' | 'options' | 'track_metrics'>
export type MarketNotice = 'marketReset' | 'marketLocal' | null

// Only a complete, unambiguous title can suggest its wider published family.
// The query and the title index stay on the visitor's device.
export function titleFamilies(roles: Catalog['roles']) {
    const families = new Map<string, string | null>()
    for (const [id, role] of Object.entries(roles)) {
        if (id === 'other') continue
        for (const raw of [role.label, ...role.aliases || []]) {
            const key = normalize(raw).replace(/[\s–-]+/g,' ')
            const existing = families.get(key)
            families.set(key, existing === undefined || existing === role.family ? role.family : null)
        }
    }
    return (raw: string, published: Labels) => {
        const name = normalize(raw).replace(/[\s–-]+/g,' ')
        const family = families.get(name)
        return family && published[family] ? family : null
    }
}

// Keep the catalogue's display order. A missing list means no published choices.
export function published(labels: Labels, ids?: (string | boolean)[]): Labels {
    if (!ids?.length) return {}
    const allowed = new Set(ids)
    return Object.fromEntries(Object.entries(labels).filter(([id]) => allowed.has(id)))
}

export function publishedFacet(catalog: Catalog, f: Filters, options: Report['options'], key: Facet) {
    if (!options[key]?.length) return {}
    return published(choices(catalog, f, key), options[key])
}

// The country landing page may have published groups but no employee gross
// headline. Show explicit alternatives there, never substitute a saved group.
export function trackChoices(catalog: Catalog, f: Filters, selection: PublishedSelection, employees?: string): Labels {
    if (!selection.available && !isCountryDefault(f)) return {}
    const targets = selection.track_metrics
    const tracks = employees ? { ...catalog.tracks, employee: employees } : catalog.tracks
    if (!targets) return selection.available ? published(tracks, selection.options.track) : {}
    return Object.fromEntries(Object.entries(tracks).flatMap(([key, text]) => {
        const metric = targets[key as Track]
        if (!metric || !catalog.metrics[metric]) return []
        return [[key, selection.available ? text : text + ' · ' + catalog.metrics[metric]]]
    }))
}

export function trackPatch(track: Track, selection: PublishedSelection): Partial<Filters> {
    const metric = selection.track_metrics?.[track]
    return metric ? { track, metric } : { track }
}

// Neither a contractual week nor a day at home determines a work arrangement.
// Each picker offers two independent comparisons without inferring one from the other.
const pairs = {
    hours_band: { other: 'weekly_hours', prefix: 'week:' },
    work_mode: { other: 'telework_days', prefix: 'days:' },
} as const
type PairedField = keyof typeof pairs

export function pairedChoices(key: PairedField, catalog: Catalog, f: Filters, options: Report['options']) {
    const { other, prefix } = pairs[key]
    const values = publishedFacet(catalog, f, options, other)
    return {
        ...publishedFacet(catalog, f, options, key),
        ...Object.fromEntries(Object.entries(values).map(([id, label]) => [prefix + id, label])),
    }
}

export function pairedValue(key: PairedField, f: Filters) {
    const { other, prefix } = pairs[key]
    return f[other] ? prefix + f[other] : f[key]
}

export function pairedPatch(key: PairedField, value?: string): Partial<Filters> {
    const { other, prefix } = pairs[key]
    if (!value) return { [key]: undefined, [other]: undefined }
    return value.startsWith(prefix) ? { [other]: value.slice(prefix.length) } : { [key]: value }
}

export function countryDefault(country: string): Filters {
    return { country, track: 'employee', metric: 'gross_month', include_outliers: false }
}

export function isCountryDefault(f: Filters) {
    return f.track === 'employee' && f.metric === 'gross_month' && !f.include_outliers && !facets.some(k => f[k])
}

export function hasFilters(f: Filters) {
    return f.include_outliers || facets.some(key => f[key])
}

export function clearSelection(f: Filters): Filters {
    if (!hasFilters(f)) return countryDefault(f.country)
    return { country: f.country, track: f.track, metric: f.metric, include_outliers: false }
}

export async function publishedSelection(f: Filters, signal: AbortSignal): Promise<PublishedSelection> {
    const response = await fetch('/api/explore/options' + asQuery(f), {
        signal, credentials: 'omit', mode: 'same-origin', referrerPolicy: 'no-referrer', redirect: 'error',
        headers: { Accept: 'application/json' },
    })
    if (!response.ok) throw new Error('Comparison unavailable')
    const result = await response.json() as PublishedSelection
    if (typeof result.available !== 'boolean' || !result.options) throw new Error('Invalid comparison options')
    return result
}

// The country menu is deliberately unrestricted. Preserve the requested group
// whenever possible and tell the visitor when changing markets resets filters.
export async function changeCountry(previous: Filters, next: Filters, signal: AbortSignal) {
    let notice: MarketNotice = facets.some(key => previous[key] && !next[key]) ? 'marketLocal' : null
    if (!isCountryDefault(next)) {
        const selection = await publishedSelection(next, signal)
        if (selection.available) return { filters: next, selection, notice }
        notice = 'marketReset'
    }
    return { filters: countryDefault(next.country), selection: null, notice }
}
