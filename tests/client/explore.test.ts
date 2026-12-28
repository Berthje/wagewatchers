import { afterEach, describe, expect, it, vi } from 'vitest'
import { displayValue, eur, selectDisplay, type Fixing } from '@/lib/displayCurrency'
import { profile } from '@/lib/distribution'
import { updateFilters, unit } from '@/lib/filters'
import { titleFamilies, changeCountry, clearSelection, countryDefault, pairedChoices, pairedPatch, pairedValue, published, publishedFacet, trackChoices, trackPatch } from '@/lib/publishedFilters'
import { asQuery, formatMoney, localize, normalize } from '@/lib/ui'
import type { Catalog, Filters, Summary, Track } from '@/lib/types'
const f: Filters = { country:'BE', track:'employee', metric:'gross_month',include_outliers:false,
    region: 'flanders', hours_band:'full_time', benefit:'car', status:'white_collar',role:'process_operator' }
const metrics = {employee:['gross_month','gross_year','net_month'],freelance_sole_trader:['day_rate','annual_revenue'],
    regulated_fee:['retainer_month','fee_case'],student:['student_gross_hour']} as Record<Track,string[]>
describe('explorer scopes', () => {
    it('suggests a wider comparison only for an unambiguous full title in a published family', () => {
        const find = titleFamilies({
            a:{label:'Data-analist',aliases:['Data analyst','Analyst'],family:'technology'},
            b:{label:'Financial analyst',aliases:['Analyst'],family:'finance'},
        })
        const visible = {technology:'Technology'}
        expect(find('Data analist',visible)).toBe('technology')
        expect(find('Data analyst',visible)).toBe('technology')
        for (const title of ['Data','Financial analyst','Analyst','Unique personal title']) expect(find(title,visible)).toBeNull()
    })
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
describe('published filters', () => {
    afterEach(() => vi.unstubAllGlobals())
    const catalog = {
        countries: { BE: { regions: { flanders: 'Flanders', brussels: 'Brussels' } } },
        packs: { BE: { benefits: { car: { label: 'Car', tracks: ['employee'] }, phone: { label: 'Phone', tracks: ['employee'] } } } },
        roles: {
            nurse: { label: 'Nurse', family: 'health' }, doctor: { label: 'Doctor', family: 'health' },
            engineer: { label: 'Engineer', family: 'technology' },
        },
        hours_band: { full_time: 'Full-time', part_time: 'Part-time' },
        weekly_hours: { '38_39': '38–39 h/week', '40_plus': '40+ h/week' },
        work_mode: { hybrid:'Hybrid', remote:'Remote' },
        telework_days: { d0:'No days at home', d1_2:'Between 1 and 2 days at home', d4:'4 days at home' },
        tracks: { employee:'Employee', regulated_fee:'Professional fee', student:'Student job' },
        metrics: { gross_month:'Monthly gross', net_month:'Monthly net', fee_case:'Fee per case' },
        age_years: { y24: '24 years', y25: '25 years' },
    } as unknown as Catalog
    it('never promotes an absent list, another family or an unknown id into a selectable item', () => {
        expect(published({ net_month:'Net' })).toEqual({})
        expect(published({ gross_year:'Year', gross_month:'Month' }, ['net_month','gross_month'])).toEqual({ gross_month:'Month' })
        expect(publishedFacet(catalog, f, {}, 'role')).toEqual({})
        expect(publishedFacet(catalog, { ...f, family:'health' }, { role:['doctor','engineer'] }, 'role')).toEqual({ doctor:'Doctor' })
        expect(publishedFacet(catalog, f, { region:['flanders'] }, 'region')).toEqual({ flanders:'Flanders' })
        expect(publishedFacet(catalog, f, { benefit:['car'] }, 'benefit')).toEqual({ car:'Car' })
        expect(publishedFacet(catalog, f, { age_years:['y25'] }, 'age_years')).toEqual({ y25:'25 years' })
    })
    it('distinguishes weekly hours from employment status in the picker and URL', () => {
        expect(pairedChoices('hours_band',catalog,f,{ hours_band:['full_time'], weekly_hours:['38_39'] }))
            .toEqual({ full_time:'Full-time', 'week:38_39':'38–39 h/week' })
        expect(pairedChoices('hours_band',catalog,f,{ weekly_hours:['38_39'] })).toEqual({ 'week:38_39':'38–39 h/week' })
        const byWeek = updateFilters(f, pairedPatch('hours_band','week:38_39'), metrics)
        expect(pairedValue('hours_band',byWeek)).toBe('week:38_39')
        expect(asQuery(byWeek)).toContain('weekly_hours=38_39')
        expect(byWeek).not.toHaveProperty('hours_band')
        expect(updateFilters(byWeek, pairedPatch('hours_band','full_time'), metrics)).toEqual(f)
        expect(updateFilters(byWeek, pairedPatch('hours_band',''), metrics)).not.toHaveProperty('weekly_hours')
        expect(updateFilters(byWeek, {track:'student'}, metrics)).not.toHaveProperty('weekly_hours')
    })
    it('never infers working arrangements from fractional, zero or high telework days', () => {
        expect(pairedChoices('work_mode',catalog,f,{ work_mode:['hybrid'], telework_days:['d0','d1_2','d4'] }))
            .toEqual({ hybrid:'Hybrid', 'days:d0':'No days at home', 'days:d1_2':'Between 1 and 2 days at home', 'days:d4':'4 days at home' })
        for (const id of ['d0','d1_2','d4']) {
            const days = updateFilters({...f,work_mode:'hybrid'}, pairedPatch('work_mode','days:' + id), metrics)
            expect(days).not.toHaveProperty('work_mode')
            expect(pairedValue('work_mode',days)).toBe('days:' + id)
            expect(asQuery(days)).toContain('telework_days=' + id)
            expect(updateFilters(days, pairedPatch('work_mode','hybrid'), metrics)).toEqual({...f,work_mode:'hybrid'})
            expect(updateFilters(days, pairedPatch('work_mode',''), metrics)).toEqual(f)
            expect(updateFilters(days, {track:'student'}, metrics)).not.toHaveProperty('telework_days')
        }
    })
    it('offers approved non-default pay measures explicitly on empty country pages only', () => {
        const landing = countryDefault('BE')
        const report = { available:false, options:{}, track_metrics: { employee:'net_month', regulated_fee:'fee_case' } }
        expect(trackChoices(catalog,landing,report)).toEqual({ employee:'Employee · Monthly net', regulated_fee:'Professional fee · Fee per case' })
        expect(trackChoices(catalog,f,report)).toEqual({})
        expect(trackChoices(catalog,{ ...landing,metric:'gross_year' },report)).toEqual({})
        expect(trackChoices(catalog,landing,{ ...report, track_metrics:{} })).toEqual({})
        expect(updateFilters(landing,trackPatch('employee',report),metrics)).toEqual({ ...landing, metric:'net_month' })
        const target = updateFilters(f,trackPatch('regulated_fee',report),metrics)
        expect(target).toEqual({country:'BE', track:'regulated_fee', metric:'fee_case', include_outliers:false, region:'flanders', role:'process_operator'})
    })
    it('preserves a matching group across countries and announces any reset', async () => {
        const freelance = updateFilters(f, {track:'freelance_sole_trader'}, metrics)
        expect(clearSelection(freelance)).toEqual({country:'BE',track:'freelance_sole_trader',metric:'day_rate',include_outliers:false})
        const signal = new AbortController().signal
        const target = updateFilters(f, {country:'NL'}, metrics)
        const request = vi.fn()
            .mockResolvedValueOnce(Response.json({available:true, options:{role:['process_operator']}}))
            .mockResolvedValueOnce(Response.json({available:false, options:{}}))
            .mockResolvedValueOnce(new Response('',{status:503}))
        vi.stubGlobal('fetch',request)
        expect(await changeCountry(f,target,signal)).toMatchObject({filters:target, notice:'marketLocal'})
        expect(request).toHaveBeenCalledWith('/api/explore/options'+asQuery(target), expect.objectContaining({signal,credentials:'omit'}))
        expect(await changeCountry(f,target,signal)).toMatchObject({filters:countryDefault('NL'), notice:'marketReset'})
        await expect(changeCountry(f,target,signal)).rejects.toThrow()
        expect(await changeCountry(countryDefault('BE'),countryDefault('GB'),signal)).toMatchObject({filters:countryDefault('GB'), notice:null})
        expect(request).toHaveBeenCalledTimes(3)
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
