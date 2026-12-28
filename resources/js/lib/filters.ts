import type { Catalog, Facet, Filters, Labels, Track } from './types'

export const facets: Facet[] = ['role', 'family', 'region', 'hours_band', 'experience', 'age', 'education', 'seniority', 'sector', 'status', 'work_mode', 'company_size', 'benefit']
export const grouping = facets.filter((key) => key !== 'benefit')

export function choices(catalog: Catalog, f: Filters, key: Facet): Labels {
    const { country, track } = f
    const pack = catalog.packs[country]
    switch (key) {
        case 'region': return without(catalog.countries[country].regions, 'country_only')
        case 'role': return Object.fromEntries(Object.entries(catalog.roles).filter(([role, v]) =>
            role !== 'other' && (!f.family || v.family === f.family)).map(([slug, v]) => [slug, v.label]))
        case 'family': return without(catalog.families, 'other')
        case 'education':
        case 'age': return without(catalog[key], 'withheld')
        case 'benefit': return Object.fromEntries(Object.entries(pack.benefits)
            .filter(([, v]) => v.tracks.includes(track)).map(([k, v]) => [k, v.label]))
        case 'status': return track === 'employee' ? pack.status : {}
        case 'hours_band': return track === 'employee' ? catalog.hours_band : {}
        default: return catalog[key]
    }
}

export function without<T extends object>(labels: T, key: string) {
    return Object.fromEntries(Object.entries(labels).filter(([k]) => k !== key))
}

export function updateFilters(filters: Filters, patch: Partial<Filters>, metrics: Record<Track, string[]>) {
    const next = { ...filters, ...patch }
    if (patch.country && filters.country !== patch.country) {
        delete next.status
        delete next.region
        delete next.benefit
    }
    if (patch.track && filters.track !== patch.track) {
        delete next.status
        delete next.hours_band
        delete next.benefit
        if (!metrics[patch.track].includes(next.metric)) next.metric = metrics[patch.track][0]
    }
    if ('role' in patch && patch.role) delete next.family
    if ('family' in patch && patch.family) delete next.role
    for (const key of facets) if (!next[key]) delete next[key]
    return next
}

export function unit(metric: string) {
    if (metric === 'annual_revenue' || metric.endsWith('_year')) return 'year'
    if (metric === 'hour_rate' || metric.endsWith('_hour')) return 'hour'
    if (metric === 'fee_case') return 'case'
    if (metric === 'day_rate') return 'day'
    return 'month'
}
