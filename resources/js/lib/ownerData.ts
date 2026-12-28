import type { Catalog, Entry, Locale } from './types'

export type PayHistory = { id: string, latest: Entry, periods: Entry[] }
export type AccessAction = 'remember' | 'revoke' | 'rotate' | 'deletePeriod' | 'deleteHistory'

/** Entries belong together only when their explicit private series matches. */
export function histories(entries: Entry[]): PayHistory[] {
    const groups = new Map<string, Entry[]>()
    for (const entry of entries) {
        const periods = groups.get(entry.series_id) ?? []
        periods.push(entry)
        groups.set(entry.series_id, periods)
    }
    const newest = (a: Entry, b: Entry) => b.input.effective_month.localeCompare(a.input.effective_month)
    return Array.from(groups, ([id, periods]) => {
        periods.sort(newest)
        return { id, latest: periods[0], periods }
    }).sort((a, b) => newest(a.latest, b.latest))
}

export function unchanged(group: PayHistory, entries: Entry[]) {
    const relevant = entries.filter(row => row.series_id === group.id)
    return relevant.length === group.periods.length &&
        group.periods.every(before => relevant.some(after =>
            before.observation_id === after.observation_id && before.revision === after.revision))
}

export function role(entry: Entry, catalog: Catalog) {
    return entry.input.raw_title?.trim() || (entry.input.role === 'other' ? '' : catalog.roles[entry.input.role || '']?.label) || catalog.tracks[entry.input.track]
}

export function place(entry: Entry, catalog: Catalog) {
    const country = catalog.countries[entry.input.country]
    const region = entry.input.region
    const name = region && region !== 'country_only' ? country.regions[region] : null
    return [name, country.label].filter(Boolean).join(' · ')
}

export function accessTime(value: string, locale: Locale, withDate = false) {
    return new Intl.DateTimeFormat(locale, withDate
        ? { day: 'numeric', month: 'short', year: 'numeric' }
        : { hour: '2-digit', minute: '2-digit' }).format(new Date(value))
}

export function isFresh(entry: Entry, now: number) {
    return entry.access.mode === 'owner' && !!entry.access.fresh_until && Date.parse(entry.access.fresh_until) > now
}

export function countdown(expiry: string, now: number) {
    const seconds = Math.max(0, Math.ceil((Date.parse(expiry) - now) / 1000))
    return Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0')
}
