import type { Catalog, Filters, Report, Summary, Track } from '../types'
import { centres } from './centres'
import { camera, clamp, EUROPE, globeBox, project, sphere, type Size, type View } from './projection'

export type Place = {
    country: string, kind: 'region' | 'city', code: string, sample: string, p50: number,
}
export type Edition = Report & {
    year: number, previous: Pick<Summary, 'sample' | 'p50' | 'benefits' | 'benefit_samples'> | null, change_percent: number | null,
    by_age: Record<string, Summary>, by_education: Record<string, Summary>, by_work_mode: Record<string, Summary>,
    countries: Record<string, Summary>, submission_band: string | null, map_submission_band: string | null,
    locations: Place[], tracks: Partial<Record<Track, Summary & {metric: string, previous: Pick<Summary, 'sample' | 'p50'> | null, change_percent: number | null}>>,
    work_pairs: { family: string, hours_band: string, experience: string, onsite: Summary, remote: Summary }[],
}
export type Hub = Place & {
    id: string, name: string, countryName: string, coords: readonly [number, number], lower: number, aliases: string[],
}
export type Mode = 'volume' | 'pay'
export type Mark = Hub & { x: number, foot: number, y: number, height: number, top: number, opacity: number }
export type Frame = { size: Size, view: View, marks: Mark[], selected: string }

const bandFloor: Record<string, number> = {
    '10–19': 10, '20–49': 20, '50–99': 50, '100–249': 100, '250–499': 250, '500–999': 500,
    '1,000–2,499': 1000, '2,500–4,999': 2500, '5,000+': 5000,
}
export function localHubs(rows: Place[], catalog: Catalog): Hub[] {
    return rows.flatMap(row => {
        const area = catalog.countries[row.country]
        const id = [row.country, row.kind, row.code].join('.')
        const city = area?.cities[row.code]
        const coords = city?.centre || area?.centres?.[row.code] || centres[id]
        const name = row.kind === 'city' ? city?.label : area?.regions[row.code]
        const lower = bandFloor[row.sample]
        if (!name || !coords || !lower || !Number.isFinite(row.p50)) return []
        return [{...row, id, coords, name, countryName: area.label, aliases: row.kind === 'city' ? city?.aliases || [] : [], lower}]
    })
}
export function defaultHub(hubs: Hub[], iso: string): Hub | undefined {
    const capital = iso === 'BE' ? 'brussels' : iso === 'NL' ? 'amsterdam' : ''
    return hubs.find(h => h.country === iso && h.code === capital) || hubs.find(h => h.country === iso)
}

export function detailArea(country?: string) {
    return country === 'BE' || country === 'NL' || country === 'LU' ? 'benelux' : null
}

export function hubView(hub: Hub, zoom: number): View {
    return {lat: hub.coords[0] - 5.7 / zoom, lon: hub.coords[1] + 1.9 / zoom, zoom}
}

export function overviewView(hub: Hub | undefined, size: Size): View {
    if (!hub) return EUROPE
    // Keep the overview when possible. The default horizon clips southern
    // and eastern markets, especially when the viewport is narrow.
    const [mark] = visibleMarks([hub], EUROPE, size, {[hub.id]: 1})
    if (mark && mark.top >= 12 && mark.y < size.height - 65 && mark.x >= 16 && mark.x < size.width - 16) return EUROPE
    return hubView(hub, EUROPE.zoom)
}

export function mapScope(report: Pick<Edition, 'countries' | 'map_submission_band' | 'submission_band'>,
    catalog: Catalog, hubs: Hub[], country: string, mode: Mode) {
    const currency = catalog.countries[country].currency
    const included = (iso: string) => mode === 'volume' || catalog.countries[iso]?.currency === currency
    const markets = Object.keys(report.countries)
    const countries = markets.filter(included).length
    // A Europe-wide band cannot be split by currency or reconstructed from country bands.
    const countryOnly = countries !== markets.length || !report.map_submission_band
    return {
        currency, countries, countryOnly,
        hubs: mode === 'volume' ? hubs : hubs.filter(h => included(h.country)),
        submissions: countryOnly ? (report.countries[country] ? report.submission_band : null) : report.map_submission_band,
    }
}

export function maximum(rows: Hub[], mode: Mode) {
    const largest = Math.max(0, ...rows.map(h => mode === 'volume' ? h.lower : h.p50))
    if (mode === 'volume' || !largest) return largest
    const unit = Math.pow(10, Math.floor(Math.log10(largest)) - 1)
    return Math.ceil(largest / (5 * unit)) * 5 * unit
}

export function markHeight(hub: Hub, mode: Mode, domain: number) {
    if (domain <= 0) return 0
    return mode === 'volume' ? Math.sqrt(hub.lower / domain) : hub.p50 / domain
}

export function visibleMarks(hubs: Hub[], view: View, size: Size, heights: Record<string, number>): Mark[] {
    const transform = camera(view)
    const box = globeBox(size)
    const cap = size.height * (size.width < 760 ? .151 : .175)
    // Browser and Node trigonometry can differ beyond the 12th decimal.
    // Quantise SVG coordinates to avoid hydration mismatches.
    const px = (value: number) => Math.round(value * 100) / 100
    return hubs.flatMap(h => {
        const surface = project(sphere(...h.coords), transform)
        const x = px(box.x + box.radius * surface.x), y = px(box.y + box.radius * surface.y)
        if (surface.facing <= .03 || x < -5 || x > size.width + 5 || y < 0 || y > size.height) return []
        const height = px(cap * (heights[h.id] || 0))
        return [{...h, x, foot: x, y, height, top: px(y - height), opacity: px(clamp((surface.facing - .03) * 6, 0, 1))}]
    })
}

// Choose individual published places. Never sum count bands, infer a regional
// value, or move the base of a stem away from its geographic coordinates.
export function featuredMarks(marks: Mark[], zoom: number, width: number, selected: string) {
    const overview = zoom < 1.65
    const order = (m: Mark) => m.id === selected ? 0 : ['amsterdam','brussels'].includes(m.code) ? 1 : 2
    const candidates = [...marks].sort((a,b) => order(a)-order(b) || b.lower-a.lower || (a.id < b.id ? -1 : 1))
    const kept: Mark[] = []
    const gutter = clamp(35 - zoom * 4.5, 13, 25)
    const budget = width < 760 ? [3,5,8] : [5,8,12]
    for (const mark of candidates) {
        if (overview && kept.some(other => other.country === mark.country)) continue
        if (mark.top < 6 && mark.id !== selected) continue
        if (kept.some(m => {
            const dx = Math.abs(m.foot - mark.foot)
            const dy = Math.max(0, Math.max(m.top,mark.top) - Math.min(m.y,mark.y))
            if (overview && Math.hypot(dx, m.y - mark.y) >= 13) return false
            return Math.hypot(dx,dy) < gutter
        })) continue
        kept.push(mark)
        if (kept.length >= budget[overview ? 0 : zoom < 4 ? 1 : 2]) break
    }
    if (!overview || kept.length < 2) return kept
    // At continental scale neighboring city tips can touch. Fan them away
    // from one another while preserving each vertical height and scale.
    return kept.map(mark => {
        const close = kept.find(m => m.id !== mark.id && Math.abs(m.foot - mark.foot) < 40 && Math.abs(m.y-mark.y) < 125)
        if (!close) return mark
        const direction = mark.foot === close.foot ? (mark.y > close.y ? -1 : 1) : Math.sign(mark.foot - close.foot)
        const lean = direction * Math.min(mark.height * .28, (40 - Math.abs(mark.foot - close.foot)) / 2)
        return {...mark, x: Math.round((mark.foot + lean) * 100) / 100}
    })
}

export function nearest(marks: Mark[], x: number, y: number, threshold = 16) {
    let candidate: Mark | undefined
    let best = threshold
    for (const mark of marks) {
        const lineX = mark.foot + (mark.x - mark.foot) * clamp((mark.y-y)/Math.max(mark.height,.01),0,1)
        const distance = Math.min(
            Math.hypot(x - mark.x, y - mark.top), Math.hypot(x - mark.foot, y - mark.y),
            4 + Math.hypot(x - lineX, y - clamp(y, mark.top, mark.y)),
        )
        if (distance < best) {
            candidate = mark
            best = distance
        }
    }
    return candidate
}

type Box = { left: number, top: number, width: number, height: number }
function overlaps(a: Box, b: Box, padding: number) {
    return a.left < b.left + b.width + padding && a.left + a.width + padding > b.left
        && a.top < b.top + b.height + padding && a.top + a.height + padding > b.top
}

export function annotations(marks: Mark[], selected: string, size: Size) {
    const focus = marks.find(m => m.id === selected)
    const used: Box[] = []
    const mobile = size.width < 760
    const width = 244, height = 160
    let card: (Box & { path: string }) | undefined
    if (focus && !mobile && focus.top > 2 && focus.top < size.height - 24) {
        const pair = marks.length === 2 ? marks.find(m => m.id !== focus.id) : undefined
        const preferred = pair ? (focus.x < pair.x ? -1 : 1) : focus.x < size.width * .55 ? 1 : -1
        const side = focus.x < width+54 ? 1 : focus.x > size.width-width-54 ? -1 : preferred
        const reach = Math.min(196, size.width * .16, (side === -1 ? focus.x : size.width-focus.x) - width - 18)
        const left = clamp(focus.x + side * reach - (side === -1 ? width : 0), 10, size.width - width - 10)
        const top = clamp(focus.top - 26, 18, size.height - height - 66)
        const edge = side === 1 ? left : left + width
        const path = `M${focus.x} ${focus.top} L${focus.x + side * 33} ${top + 31} H${edge}`
        card = {left, top, width, height, path}
        used.push(card)
    }

    const labels: (Box & {mark: Mark, path: string})[] = []
    const priority = ['amsterdam', 'brussels', 'antwerp', 'rotterdam', 'groningen', 'ghent', 'liege']
    const rank = (m: Mark) => (priority.includes(m.code) ? priority.indexOf(m.code) : 100)
    for (const mark of marks.slice().sort((a, b) => rank(a) - rank(b))) {
        if (mark.id === selected && !mobile) continue
        if (mark.top < 10 || mark.top > size.height - 60) continue
        const leftSide = marks.length === 2 ? mark.x < (marks.find(m => m.id !== mark.id)?.x || 0) : mark.x < size.width * .5
        const w = Math.min(155, mark.name.length * 7.4 + 30)
        const gap = Math.min(97, size.width * .095, Math.max(13, (leftSide ? mark.x : size.width - mark.x) - w - 10))
        let placed = false
        for (const side of leftSide ? [-1, 1] : [1, -1]) {
            for (const shift of [-12, 31, -51, 74]) {
                const box = {left: mark.x + side * gap - (side === -1 ? w : 0), top: mark.top + shift - 13, width: w, height: 27}
                if (box.left < 8 || box.left + w > size.width - 8 || box.top < 15 || box.top > size.height - 75) continue
                if (used.some(other => overlaps(box, other, 11))) continue
                if (marks.some(m => overlaps(box, {left: m.x - 4, top: m.top, height: m.height, width: 8}, 8))) continue
                const edge = side === 1 ? box.left : box.left + box.width
                labels.push({...box, mark, path: `M${mark.x} ${mark.top} L${mark.x + side * gap * .57} ${box.top + 13.5} H${edge}`})
                used.push(box)
                placed = true
                break
            }
            if (placed) break
        }
        if (labels.length >= (mobile ? 2 : 3)) break
    }
    return {card, labels}
}

/** An edition link never inherits a query string, private path or fragment. */
export function editionLink(site: string, locale: string, year: number) {
    return new URL('/' + locale + '/wrapped/' + year, site).href
}

export function cleanScope(filters: Filters): Filters {
    const {country, metric, track, include_outliers} = filters
    return {country, metric, track, include_outliers}
}

export function formatBand(band: string | null, locale: string) {
    if (!band) return '—'
    const format = new Intl.NumberFormat(locale, {useGrouping: true})
    return band.replace(/[0-9,]+/g, n => format.format(Number(n.replaceAll(',', ''))))
}

/** A common scale requires published medians in the selected country's own
 * currency. Keep that country first and never substitute a different market. */
export function countryComparison(countries: Edition['countries'], catalog: Catalog, selected: string) {
    const currency = catalog.countries[selected]?.currency
    if (!currency) return []
    const rows = Object.entries(countries).flatMap(([iso, data]) => {
        const country = catalog.countries[iso]
        if (country?.currency !== currency || data.p50 == null || !Number.isFinite(data.p50) || !data.sample) return []
        return [{iso, name: country.label, median: data.p50, sample: data.sample}]
    })
    if (rows.length < 2 || !rows.some(row => row.iso === selected)) return []
    const top = Math.max(1, ...rows.map(row => row.median))
    return rows.sort((a, b) => Number(b.iso === selected) - Number(a.iso === selected))
        .map(row => ({...row, width: 100 * row.median / top}))
}

export function formatChange(value: number, locale: string, percent = true) {
    return new Intl.NumberFormat(locale, {
        signDisplay: 'exceptZero', style: percent ? 'percent' : 'decimal', maximumFractionDigits: 1,
    }).format(percent ? value / 100 : value)
}

export function change(current?: number | null, prior?: number | null) {
    return current != null && prior != null && prior > 0 ? 100 * (current / prior - 1) : null
}

/** Details of the same benefit within one country only. Suppressed/unknown answers have no implied value. */
export function pointChanges(now: Summary, then: Edition['previous']) {
    if (!then) return []
    return Object.entries(now.benefits).flatMap(([code, value]) => {
        const previous = then.benefits[code]
        if (!Object.hasOwn(then.benefits, code) || !now.benefit_samples[code] || !then.benefit_samples[code]) return []
        return [{code, value, previous, points: value - previous, sample: now.benefit_samples[code], priorSample: then.benefit_samples[code]}]
    })
}
