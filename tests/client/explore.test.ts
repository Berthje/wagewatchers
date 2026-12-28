import { describe, expect, it } from 'vitest'
import { displayValue, eur, selectDisplay, type Fixing } from '@/lib/displayCurrency'
import { profile } from '@/lib/distribution'
import { updateFilters, unit } from '@/lib/filters'
import { asQuery, formatMoney, localize, normalize } from '@/lib/ui'
import type { Filters, Summary, Track } from '@/lib/types'
const f: Filters = { country:'BE', track:'employee', metric:'gross_month',include_outliers:false,
    region: 'flanders', hours_band:'full_time', benefit:'car', status:'white_collar',role:'process_operator' }
const metrics = {employee:['gross_month','gross_year'],freelance_sole_trader:['day_rate','annual_revenue'],student:['student_gross_hour']} as Record<Track,string[]>
describe('explorer scopes', () => {
    it('never sends cross-market attributes or incompatible pay units', () => {
        const nl = updateFilters(f,{country:'NL'},metrics)
        for(const k of ['region','benefit','status']) expect(nl).not.toHaveProperty(k)
        const freelance = updateFilters(f,{track:'freelance_sole_trader'},metrics)
        expect(freelance.metric).toEqual('day_rate')
        for(const k of ['hours_band','benefit','status']) expect(freelance).not.toHaveProperty(k)
        expect(unit(updateFilters(f,{track:'student'},metrics).metric)).toBe('hour')
        expect(updateFilters(f,{family:'manual'},metrics)).not.toHaveProperty('role')
        expect(asQuery(f)).not.toContain('include_outliers')
        expect(asQuery({...f, include_outliers:true})).toContain('include_outliers=1')
    })
    it('normalizes search without altering labels and falls back to English', () => {
        expect(normalize('  BRUXÉLLES  ')).toBe('bruxelles')
        expect(localize({heading:['Salary','Loon','Salaire','Gehalt']},'it')).toEqual({heading:'Salary'})
        expect(localize({heading:['Salary','','Salaire','Gehalt']},'nl')).toEqual({heading:'Salary'})
        expect(formatMoney(null,'en')).toBe('—')
    })
})
describe('published curves', () => {
    const base: Summary = {sample:'50–99',p10:2500,p25:3200,p50:3750,p75:4400,p90:5200,benefits:{},benefit_samples:{}}
    it('has a finite profile through an ordered set of public values only', () => {
        const graph = profile(base)!
        expect(graph.bars).toHaveLength(72)
        expect(graph.ticks.map(t => t.amount)).toEqual([2500,3200,3750,4400,5200])
        expect(graph.bars.every(b => b.h > 0 && b.h <= 200)).toBe(true)
        for (const tick of graph.ticks) {
            expect(tick.amount).toBe(base[tick.key])
            expect(graph.peak(tick.amount)).toBeGreaterThan(0)
            expect(graph.peak(tick.amount)).toBeLessThanOrEqual(1)
            expect(tick.x).toBeCloseTo((tick.amount - graph.low) / (graph.high - graph.low))
        }
        const inner = profile({...base,p10:null,p90:null})!
        expect(inner.ticks.map(t => t.key)).toEqual(['p25','p50','p75'])
    })
    it('does not make up a curve for missing or tied quartiles', () => {
        expect(profile({...base,p25:null,p75:null})).toBeNull()
        expect(profile({...base,p50:3200})).toBeNull()
        expect(profile({...base,p50:4400})).toBeNull()
    })
})
describe('display currency', () => {
    const fx: Fixing = { source:'ECB', date:'2026-03-19', rates:{EUR:'1', PLN:'4.12', CZK:'24.5'} }
    it('performs one exact rounding step from euro values', () => {
        expect(displayValue(31.5,'4.12',2)).toBe(129.78)
        expect(displayValue(11,'1.005',2)).toBe(11.06)
        expect(displayValue(12345,'0.123456789012',0)).toBe(1524)
        expect(displayValue(100,'0.00499',0)).toBe(0)
        expect(displayValue(-1,'24.5',0)).toBe(-25)
        expect(displayValue('x','1',0)).toBeNaN()
    })
    it('requires a valid dated rate and never invents a fallback quote', () => {
        expect(selectDisplay(fx,'PLN')).toEqual({code:'PLN',rate:'4.12'})
        expect(selectDisplay(fx,'JPY')).toEqual(eur)
        expect(selectDisplay({...fx,date:null},'CZK')).toEqual(eur)
        expect(selectDisplay({...fx,rates:{PLN:'0'}},'PLN')).toEqual(eur)
    })
})
