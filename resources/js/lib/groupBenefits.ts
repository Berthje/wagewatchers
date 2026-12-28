import type { Summary } from './types'

export type BenefitRate = { key: string, rate: string, low: number, protected: boolean }

// A range represents the share of respondents who said yes. It has no point estimate.
export function benefitRates(summary: Summary): BenefitRate[] {
    const exact = Object.entries(summary.benefits).map(([key, low]) => ({ key, low, rate: low+'%', protected:false }))
    const bands = Object.entries(summary.benefit_ranges || {}).filter(([key]) => summary.benefits[key] == null)
        .map(([key, [low, high]]) => ({ key, low, rate: low+'–'+high+'%', protected:true }))
    return [...exact,...bands].sort((a,b) => b.low - a.low || (a.key < b.key ? -1 : a.key > b.key ? 1 : 0))
}
