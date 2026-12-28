import { describe, expect, it } from 'vitest'
import { displayValue, nativeDisplay, rateLabel, type Fixing } from '@/lib/displayCurrency'
import { decimal, prepare, reopen } from '@/lib/entry'
import type { Catalog, Input } from '@/lib/types'
const catalog = { packs:{GB:{period:'year',currency:'GBP',benefits:{
    equity:{fields:{annual_amount:{type:'money'}}}, expenses:{fields:{monthly_amount:{type:'money'}}},
    future_equity:{fields:{grant:{type:'money'}}}, budget:{fields:{annual_budget:{type:'money'}}},
}}}} as unknown as Catalog
const base:Input = { country:'GB',track:'employee',benefits:{},effective_month:'2025-12' }
describe('Pay edits',()=>{
    it('restores a unit for a missing pay field without making it part of the stored data',()=>{
        const employee = reopen({...base,net_basis:'salary_only',net_amount:'3500'},catalog)
        expect(employee.period).toBe('year')
        expect(prepare(employee,catalog).data.period).toBeUndefined()
        const sole = reopen({...base,track:'freelance_sole_trader',turnover:'99000'},catalog)
        expect(sole.rate_unit).toBe('day')
        expect(prepare(sole,catalog).data.rate_unit).toBeUndefined()
        expect(reopen({...base,gross:'3700',period:'month'},catalog).period).toBe('month')
    })
    it('copies recurring expenses, but requires fresh annual values and renewed confirmation',()=>{
        const prior = {...base,package_complete:true,benefits:{
            equity:{present:true,annual_amount:'2000',units:'25'},budget:{present:true,annual_budget:'10000'},
            future_equity:{present:true,grant:'8000'},expenses:{present:true,monthly_amount:'55'},
        }}
        const next = reopen(prior,catalog,'2026-01')
        expect(next.effective_month).toBe('2026-01')
        expect(next.benefits).toEqual({expenses:prior.benefits.expenses})
        expect(next.package_complete).toBeUndefined()
        expect(prior.benefits.equity.units).toBe('25')
        expect(reopen(prior,catalog).benefits).toEqual(prior.benefits)
        expect(reopen({...prior,effective_month:'2025-01'},catalog,'2025-03').benefits).toEqual(prior.benefits)
    })
})
describe('Native money',()=>{
    const fx: Fixing = {date:'2026-12-24',source:'ECB',rates:{EUR:'1',GBP:'0.875',HUF:'405.1234'}}
    it('converts from the local unit with both quotations from the same day',()=>{
        const selected = nativeDisplay(fx,'GBP','HUF')
        expect(rateLabel(selected,'GBP','en')).toBe('1 EUR = 0.875 GBP = 405.1234 HUF')
        expect(displayValue(875,selected.rate,2,selected.divisor)).toBe(405123.40)
        expect(rateLabel(nativeDisplay(fx,'GBP','EUR'),'GBP','nl')).toBe('1 EUR = 0,875 GBP')
        expect(rateLabel(nativeDisplay(fx,'EUR','GBP'),'EUR','en')).toBe('1 EUR = 0.875 GBP')
        expect(rateLabel(nativeDisplay(fx,'GBP','GBP'),'GBP','en')).toBe('')
    })
    it('never relabels local money for missing or stale pairs',()=>{
        for (const [native,requested] of [['AMD','EUR'],['GBP','UAH']]) {
            expect(nativeDisplay(fx,native,requested)).toEqual({code:native,rate:'1'})
        }
        expect(nativeDisplay({...fx,date:null},'GBP','EUR')).toEqual({code:'GBP',rate:'1'})
        expect(decimal('£77,000.00','GBP')).toBe('77000.00')
        expect(decimal('77 000,00 zł','PLN')).toBe('77000.00')
        expect(decimal('₴1 234,56','UAH')).toBe('1234.56')
        expect(decimal('£77,000.00','EUR')).toBeNull()
    })
})
