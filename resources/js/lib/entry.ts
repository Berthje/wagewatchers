import type { BenefitAnswer, Catalog, Filters, Input, Preview, Track } from './types'
import { facets, unit } from './filters'

export const deductions = ['included_expenses', 'included_mobility', 'included_other'] as const
const quantities = [
    'gross','weekly_hours','full_time_hours','net_amount', ...deductions, 'rate','turnover','hours_per_day',
    'billable_days','award','leave_days','adv_days','commute_km','commute_minutes',
    'working_days','remote_days','director_gross_month','work_life',
]
const trackSpecific = ['rate','rate_unit','basis','award','hours_per_day','billable_days','turnover','legal_form',
    'gross','period','weekly_hours','full_time_hours','net_amount','net_basis',...deductions,'package_complete','status',
    'agreement','pay_scale','director_gross_month']

/** A single thousands separator can mean a decimal. Never guess which unit someone intended. */
export function decimal(raw?: string | number): string | null {
    if (raw === undefined || raw === null) return ''
    let text = String(raw).trim().replace(/^\s*(€|EUR)\s*|\s*(€|EUR)\s*$/gi,'')
    if (!text) return ''
    if (/^\d{1,3}(?:[ \u00a0\u202f]\d{3})+(?:[.,]\d{1,2})?$/.test(text)) text = text.replace(/\s/g,'')
    if (/^\d{1,3}(?:\.\d{3})+,\d{1,2}$/.test(text)) text = text.replace(/\./g,'')
    if (/^\d{1,3}(?:,\d{3})+\.\d{1,2}$/.test(text)) text = text.replace(/,/g,'')
    text = text.replace(',','.')
    if (!/^\d{1,12}(?:\.\d{1,2})?$/.test(text)) return null
    return text.replace(/^0+(?=\d)/,'')
}
export function netReceipt(input: Input) {
    if (!input.net_basis || input.net_basis === 'unknown') return null
    const values = [input.net_amount, ...(input.net_basis === 'deposit' ? deductions.map(k => input[k]) : [])]
    const cents: number[] = []
    for (const raw of values) {
        const d = decimal(raw)
        if (!d) return null
        const [whole, fraction = ''] = d.split('.')
        cents.push(Number(whole) * 100 + Number(fraction.padEnd(2,'0')))
    }
    const [start, ...extras] = cents
    return (start - extras.reduce((acc,v) => acc + v, 0)) / 100
}

export function initial(filters: Filters, currentMonth: string, comparison: boolean): Input {
    const { country, track } = filters
    const data: Input = { country, track, effective_month: currentMonth, benefits: {} }
    applyBasis(data)
    if (comparison) {
        // The reference group can be more specific than the contributor's answers.
        // Only carry visible, easily checked fields into the first step.
        for (const key of ['role', 'region', 'experience'] as const) {
            if (filters[key]) data[key] = filters[key]
        }
        if (filters.track.startsWith('freelance') && filters.metric === 'hour_rate') data.rate_unit = 'hour'
        if (filters.track === 'regulated_fee') data.rate_unit = unit(filters.metric)
        if (filters.track === 'student') data.basis = filters.metric === 'student_net_hour' ? 'net' : 'gross'
        if (filters.track === 'stipend_fellowship') data.basis = filters.metric === 'award_month' ? 'net' : filters.metric === 'award_paid_month' ? 'paid' : 'gross'
    }
    return data
}

function applyBasis(data: Input) {
    if (data.track === 'employee') data.period = 'month'
    if (data.track.startsWith('freelance')) data.rate_unit = 'day'
    if (data.track === 'regulated_fee') data.rate_unit = 'month'
    if (data.track === 'student') data.basis = 'gross'
    if (data.track === 'stipend_fellowship') data.basis = 'net'
}

export function changeMarket(old: Input, country: string, track: Track): Input {
    const data = copy(old)
    if (data.country !== country) {
        for (const k of ['region','city','status','legal_form','package_complete','adv_days','agreement','pay_scale']) delete data[k]
        data.benefits = {}
        data.country = country
    }
    if (data.track !== track) {
        for (const k of trackSpecific) delete data[k]
        if (!['employee','student'].includes(track)) {
            delete data.leave_days
            delete data.adv_days
        }
        data.benefits = {}
        data.track = track
        applyBasis(data)
    }
    return data
}

export function copy(data: Input): Input {
    const result = JSON.parse(JSON.stringify(data)) as Input
    result.benefits = { ...(result.benefits || {}) }
    for (const k of quantities) if (typeof result[k] === 'number') result[k] = String(result[k])
    return result
}

/** Remove detached fields before preview, drafts and writes. Unknown is never equivalent to zero. */
export function prepare(input: Input, catalog: Catalog) {
    const data = copy(input)
    if (data.net_basis !== 'deposit') for (const k of deductions) delete data[k]
    if (!data.net_basis || data.net_basis === 'unknown') delete data.net_amount
    if (!data.gross) delete data.period
    if (data.track.startsWith('freelance') && !data.rate) delete data.rate_unit
    if (data.role !== 'other' && !data.raw_title) delete data.raw_title
    const errors: string[] = []
    for (const [k,v] of Object.entries(data)) {
        if (v === '' || v === null || v === undefined) delete data[k]
        else if (quantities.includes(k)) {
            const amount = decimal(String(v))
            if (amount === null) errors.push(k)
            else data[k] = amount
        }
    }
    const defs = catalog.packs[input.country].benefits
    for (const [k,line] of Object.entries(data.benefits)) {
        const cleaned: BenefitAnswer = { present: line.present }
        for (const [name,value] of Object.entries(line)) {
            if (!line.present || name === 'present' || value === '' || value === null || value === undefined) continue
            const type = defs[k]?.fields[name]?.type
            if (type === 'money' || type === 'integer' || type === 'decimal') {
                const amount = decimal(String(value))
                if (amount === null) errors.push('benefits.'+k+'.'+name)
                else cleaned[name] = amount
            } else cleaned[name] = value
        }
        data.benefits[k] = cleaned
    }
    return { data, errors }
}

export function comparisonFor(preview: Preview, base: Filters | null): Filters {
    const { input, metrics } = preview
    const sameTrack = base && base.country === input.country && base.track === input.track
    const f: Filters = {
        country: input.country, track: input.track,
        metric: sameTrack && metrics[base.metric] ? base.metric : Object.keys(metrics)[0], include_outliers: Boolean(sameTrack && base.include_outliers),
    }
    if (sameTrack) {
        for (const k of facets) if (base[k]) f[k] = base[k]
    } else {
        if (input.role !== 'other') f.role = input.role
        if (input.region !== 'country_only') f.region = input.region
        if (input.experience) f.experience = input.experience
        if (input.track === 'employee') f.hours_band = Number(input.weekly_hours) >= Number(input.full_time_hours) ? 'full_time' : 'part_time'
    }
    return f
}

export function position(amount: number, grades: { p10: number | null, p25: number | null, p50: number | null, p75: number | null, p90: number | null }) {
    const known = (['p10','p25','p50','p75','p90'] as const).flatMap(key => grades[key] === null ? [] : [{ p: Number(key.slice(1)), v: grades[key] }])
    const upper = known.find(k => k.v > amount)
    const lower = known.slice().reverse().find(k => k.v < amount)
    const ties = known.filter(k => k.v === amount)
    if (ties.length) return ties.map(k => 'P' + k.p).join(' – ')
    if (lower && upper) return 'P' + lower.p + ' – P' + upper.p
    if (lower) return '> P' + lower.p
    if (upper) return '< P' + upper.p
    return ''
}
