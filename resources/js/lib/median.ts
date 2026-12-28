import type { Summary } from './types'

type Median = Pick<Summary, 'p50' | 'median_band'>
type Money = (amount: number, digits: number, currency?: string, edge?: 'lower'|'upper') => string

export function medianText(summary: Median, money: Money, digits = 0) {
    const band = summary.median_band
    if (band) return money(band[0],digits,undefined,'lower') + ' – ' + money(band[1],digits,undefined,'upper')
    return summary.p50 === null ? '—' : money(summary.p50,digits)
}

export function comparePay(a: Summary, b: Summary, field: 'p50'|'p25', descending: boolean) {
    const value = (s: Summary) => field === 'p50' ? s.median_band?.[0] ?? s.p50 : s.p25
    const first = value(a), second = value(b)
    if (first === null || second === null) return Number(first === null) - Number(second === null)
    return descending ? second - first : first - second
}

export function medianDifference(a: Median, b: Median) {
    if (a.median_band || b.median_band || a.p50 === null || b.p50 === null) return null
    return Math.abs(a.p50 - b.p50)
}

export function compareToBand(amount: number, [lower, upper]: [number, number]) {
    return amount < lower ? 'belowMedianRange' : amount > upper ? 'aboveMedianRange' : 'withinMedianRange'
}
