import type { Catalog, Entry, Filters, Track } from './types'

// Only this deliberately small public projection can reach a post card.
export type SalaryPost = {
    slug: string | null, country: string, track: Track, currency: string,
    family: string | null, role: string | null, sector: string | null, experience: string | null, hours_band: string | null,
    metrics: Record<string, string>, benefits: string[], benefit_values: Record<string,string>,
}
export type PublicPost = SalaryPost & { slug: string }
export type PostStatus = {
    eligible: boolean, observation_id: string | null, revision: number | null, slug: string | null,
}
export type PostPreview = { post: SalaryPost, preview_token: string }
export const postFacets = ['country','track','family','role','sector','experience','hours_band','benefit'] as const
export type PostFilters = Partial<Pick<SalaryPost, Exclude<typeof postFacets[number],'benefit'>>> & {benefit?:string}
export type PostOptions = Partial<Record<Exclude<typeof postFacets[number],'country'>, string[]>>

// Build links from a fixed set of broad public filters, never a private entry or its URL.
export function postQuery(filters: PostFilters = {}, cursor?: string | null) {
    const query = new URLSearchParams()
    for (const key of postFacets) {
        const code = filters[key]
        if (key === 'benefit' && !filters.country) continue
        if (code && code !== 'other' && code !== 'withheld') query.set(key,code)
    }
    if (cursor && publicSlug(cursor)) query.set('cursor', cursor)
    // Match the canonical order used for Inertia URLs and return links.
    query.sort()
    return query.size ? '?' + query.toString() : ''
}

// The table and an open row share this handoff. Only the broad fields shown
// on an opt-in post are eligible, including benefits for the active market.
export function postsForGroup(filters: Filters, benefits: readonly string[] = []) {
    const {country,track,family,role,experience,hours_band,sector,benefit} = filters
    return postQuery({country,track,family,experience,sector,
        role:role && !role.startsWith('esco_') ? role : undefined,
        hours_band:track === 'employee' ? hours_band : undefined,
        benefit:benefit && benefits.includes(benefit) ? benefit : undefined,
    })
}

export function matchesEntry(status: PostStatus, entry: Pick<Entry,'observation_id' | 'revision'>) {
    return status.observation_id === entry.observation_id && status.revision === entry.revision
}

export function publicSlug(slug: string | null): slug is string {
    return !!slug && /^[0-9a-f]{32}$/.test(slug)
}

// A single short-lived public list hint, never a private source URL or session proof.
const returnKey = 'ww_public_list'
export function rememberPosts(slug: string, filters: PostFilters, cursor?: string | null) {
    if (!publicSlug(slug)) return
    try {
        const query = postQuery(filters, cursor && publicSlug(cursor) ? cursor : null)
        sessionStorage.setItem(returnKey,JSON.stringify({slug,query,at:Date.now()}))
    } catch { /* The unfiltered list remains available without browser storage. */ }
}

export function returnQuery(slug: string, hint: string, now: number) {
    try {
        const value = JSON.parse(hint)
        if (value.slug !== slug || !publicSlug(slug) || !Number.isFinite(value.at) || value.at > now || now - value.at > 900000) return ''
        if (typeof value.query !== 'string' || !value.query.startsWith('?')) return ''
        const fields = new URLSearchParams(value.query)
        for (const [key,code] of fields) {
            if (key === 'cursor' ? !publicSlug(code) : !/^[a-z0-9_-]{1,80}$/i.test(code)) return ''
        }
        return postQuery(Object.fromEntries(fields),fields.get('cursor'))
    } catch { return '' }
}

export function previousPosts(slug: string) {
    try { return returnQuery(slug,sessionStorage.getItem(returnKey) || '',Date.now()) }
    catch { return '' }
}

export function benefitRange(value: string, money: (amount: number) => string) {
    const range = /^(\d+)(?:-(\d+)|\+)$/.exec(value)
    if (!range) return null
    const low = Number(range[1])
    if (!Number.isSafeInteger(low)) return null
    if (!range[2]) return money(low) + '+'
    const high = Number(range[2])
    return Number.isSafeInteger(high) && high > low ? money(low) + ' – ' + money(high) : null
}

/** Fail closed if a new projection contains anything the owner cannot review. */
export function canReview(post: SalaryPost, catalog: Catalog) {
    const fields = ['slug','currency','metrics','benefits','benefit_values',...postFacets.filter(key => key !== 'benefit')]
    return post.slug === null && Object.keys(post).every(key => fields.includes(key))
        && !!catalog.countries[post.country]?.label && catalog.countries[post.country].currency === post.currency
        && !!catalog.tracks[post.track] && (!post.family || !!catalog.families[post.family])
        && (!post.role || (post.role !== 'other' && !!catalog.roles[post.role]?.label))
        && (!post.sector || !!catalog.sector[post.sector]) && (!post.experience || !!catalog.experience[post.experience])
        && (!post.hours_band || !!catalog.hours_band[post.hours_band])
        && !!Object.keys(post.metrics).length && Object.entries(post.metrics).every(([key, amount]) =>
            !!catalog.metrics[key] && Number.isFinite(Number(amount)) && Number(amount) > 0)
        && post.benefits.every(key => !!catalog.packs[post.country]?.benefits[key]?.label)
        && Object.entries(post.benefit_values).every(([key,range]) => post.benefits.includes(key) && benefitRange(range,String) != null)
}
