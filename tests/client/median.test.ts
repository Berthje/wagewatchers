import { describe, expect, it } from 'vitest'
import { benefitRates } from '@/lib/groupBenefits'
import { explore } from '@/copy/explore'
import { displayValue } from '@/lib/displayCurrency'
import { profile } from '@/lib/distribution'
import { comparePay, compareToBand, medianDifference, medianText } from '@/lib/median'
import type { Summary } from '@/lib/types'
import { formatMoney, localize } from '@/lib/ui'

const band: Summary = {
    sample: '50+', median_band: [4000,4400], p10: null, p25: null, p50: null,
    p75: null, p90: null, benefits: {}, benefit_samples: {},
}
const ordinary: Summary = { ...band, median_band: undefined, p25: 3700, p50: 4100, p75: 4900 }

describe('published median ranges', () => {
    it('shows a single honest benefit rate per field, without deriving a midpoint for a protected share', () => {
        const rows = benefitRates({...ordinary,benefits:{pension:80,bonus:50},
            benefit_ranges:{meal_vouchers:[75,100],bonus:[50,75],eco_vouchers:[50,75]}})
        expect(rows.map(row => row.rate)).toEqual(['80%', '75–100%', '50%', '50–75%'])
        expect(rows.filter(row => row.protected).map(row => row.key)).toEqual(['meal_vouchers','eco_vouchers'])
        expect(benefitRates(band)).toEqual([])
    })
    it('uses the two bounds and never draws a distribution or derives a point median', () => {
        const money = (amount: number, precision: number) => formatMoney(amount,'en',precision)
        expect(medianText(band,money)).toBe('€4,000 – €4,400')
        expect(medianText(ordinary,money)).toBe('€4,100')
        expect(medianText({p50:null},money)).toBe('—')
        expect(profile(band)).toBeNull()
        expect(medianDifference(ordinary,band)).toBeNull()
        expect(medianDifference(band,band)).toBeNull()
        expect(medianDifference(ordinary,{p50:4000})).toBe(100)
        for (const locale of ['en','nl','fr','de']) {
            const text = localize(explore,locale)
            expect(text.medianRange).not.toEqual(text.middle)
            expect(text.medianRangeHelp).toMatch(/nine|negen|neuf|neun/)
        }
    })
    it('rounds converted lower and upper limits outwards without changing point estimates', () => {
        const money = (amount: number, precision: number, _currency?: string, edge?: 'lower'|'upper') =>
            formatMoney(displayValue(amount,'1',precision,'7',edge),'en',precision,'GBP')
        expect(medianText(band,money)).toBe('£571 – £629')
        expect(medianText(band,money,2)).toBe('£571.42 – £628.58')
        expect(medianText(ordinary,money)).toBe('£586')
        expect(displayValue(10,'1',0,'2','upper')).toBe(5)
        expect(displayValue(10,'1',0,'2','lower')).toBe(5)
    })
    it('sorts a range by its lower limit and leaves missing quartiles last in either direction', () => {
        expect(comparePay(band,ordinary,'p50',false)).toBeLessThan(0)
        expect(comparePay(band,ordinary,'p50',true)).toBeGreaterThan(0)
        expect(comparePay(band,ordinary,'p25',true)).toBeGreaterThan(0)
        expect(comparePay(band,ordinary,'p25',false)).toBeGreaterThan(0)
        expect(comparePay(band,band,'p25',false)).toBe(0)
    })
    it('only gives a direction when the private figure is strictly outside the published range', () => {
        for (const value of [4000,4000.01,4190,4399.99,4400]) expect(compareToBand(value,[4000,4400])).toBe('withinMedianRange')
        expect(compareToBand(3999.99,[4000,4400])).toBe('belowMedianRange')
        expect(compareToBand(4400.01,[4000,4400])).toBe('aboveMedianRange')
    })
})
