import type { Catalog, Facet, Filters, Labels, Track } from './types'

export const facets: Facet[] = ['role', 'family', 'region', 'province', 'city', 'hours_band', 'weekly_hours', 'experience', 'experience_years', 'age', 'age_years', 'education', 'study', 'seniority', 'sector', 'status', 'work_mode', 'telework_days', 'company_size', 'benefit']
export const grouping = facets.filter((key) => key !== 'benefit')

export function choices(catalog: Catalog, f: Filters, key: Facet): Labels {
    const { country, track } = f
    const pack = catalog.packs[country]
    const area = catalog.countries[country]
    switch (key) {
        case 'region': return without(without(area.regions, 'country_only'), 'national')
        case 'province': return Object.fromEntries(Object.entries(area.provinces || {}).filter(([code]) => !f.region || area.parents[code] === f.region))
        case 'city': return Object.fromEntries(Object.entries(area.cities).filter(([,v]) =>
            (!f.region || f.region === v.region) && (!f.province || f.province === v.province)).map(([key,v]) => [key,v.label]))
        case 'role': return Object.fromEntries(Object.entries(catalog.roles).filter(([role, v]) =>
            role !== 'other' && (!f.family || v.family === f.family)).map(([slug, v]) => [slug, v.label]))
        case 'family': return without(catalog.families, 'other')
        case 'education':
        case 'age': return without(catalog[key], 'withheld')
        case 'benefit': return Object.fromEntries(Object.entries(pack?.benefits || {})
            .filter(([, v]) => v.tracks.includes(track)).map(([k, v]) => [k, v.label]))
        case 'status': return track === 'employee' ? pack?.status || {} : {}
        case 'telework_days':
        case 'weekly_hours':
        case 'hours_band': return track === 'employee' ? catalog[key] : {}
        default: return catalog[key]
    }
}

export function facetText(catalog: Catalog, filters: Filters, key: Facet, t: {age: string, experience: string}) {
    const value = choices(catalog,filters,key)[filters[key] ?? '']
    if (key === 'age_years') return t.age + ' · ' + value
    if (key === 'experience_years') return t.experience + ' · ' + value
    return value
}

export function without<T extends object>(labels: T, key: string) {
    return Object.fromEntries(Object.entries(labels).filter(([k]) => k !== key))
}

export function updateFilters(filters: Filters, patch: Partial<Filters>, metrics: Record<Track, string[]>) {
    const next = { ...filters, ...patch }
    if (patch.country && filters.country !== patch.country) {
        delete next.status
        delete next.region
        delete next.city
        delete next.province
        delete next.benefit
    }
    if (patch.track && filters.track !== patch.track) {
        delete next.status
        delete next.hours_band
        delete next.weekly_hours
        delete next.telework_days
        delete next.benefit
        if (!metrics[patch.track].includes(next.metric)) next.metric = metrics[patch.track][0]
    }
    if ('region' in patch && patch.region !== filters.region) {
        delete next.city
        delete next.province
    }
    if ('province' in patch && patch.province !== filters.province) delete next.city
    if (patch.hours_band) delete next.weekly_hours
    if (patch.weekly_hours) delete next.hours_band
    if (patch.work_mode) delete next.telework_days
    if (patch.telework_days) delete next.work_mode
    if (patch.experience) delete next.experience_years
    if (patch.experience_years) delete next.experience
    if (patch.age) delete next.age_years
    if (patch.age_years) delete next.age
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
