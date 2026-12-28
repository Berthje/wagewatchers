import { describe, expect, it } from 'vitest'
import { changeMarket, comparisonFor, copy, decimal, initial, netReceipt, position, prepare, reopen, setHomeDays } from '@/lib/entry'
import { markdown } from '@/lib/markdown'
import type { Catalog, Entry, Filters, Input, Preview } from '@/lib/types'
const filters: Filters = { country: 'BE', track: 'employee', metric: 'gross_month', include_outliers: false }
const catalog = {
    countries: { BE: { label: 'Belgium', regions: { flanders: 'Flanders' } } },
    roles: { operator: { label: 'Operator' } }, experience: { junior: '0–2' },
    tracks: { employee: 'Employees' }, metrics: { gross_month:'Gross', net_month: 'Salary net' },
    packs: { BE: { benefits: { voucher: { label: 'Voucher', fields: { amount: { type:'money' } } } } } },
    age: { adult: '25–34' }, education: { graduate: 'Higher education' },
} as unknown as Catalog
const deposit: Input = {
    ...initial(filters, '2026-09', false), role: 'operator', region: 'flanders', experience: 'junior',
    gross: '4100', net_basis: 'deposit', net_amount: '3.100,00', included_expenses: '100', included_mobility: '300', included_other: '0',
    benefits: { voucher: { present: true, amount: '160,30' } },
}
describe('decimal intake', () => {
    it.each([
        ['€ 3.210,21','3210.21'], ['3,210.21 EUR','3210.21'], ['03,30','3.30'], ['2 400','2400'], ['3\u00a0850,5','3850.5'],
        ['0','0'],['',''],['3.800',null],['4,000',null],['0.001',null],['3,45,6',null],['-30',null],['4e3',null],
        ['9000000000000',null], ['999999999999.99','999999999999.99'],
    ])('normalizes %s only when unambiguous', (raw, expected) => expect(decimal(raw!)).toBe(expected))
    it('does not silently clean malformed benefits', () => {
        const input = copy(deposit)
        input.benefits.voucher.amount = '100.000'
        expect(prepare(input,catalog).errors).toEqual(['benefits.voucher.amount'])
    })
})
describe('net pay', () => {
    it('reconciles only bank extras, once and in cents', () => {
        expect(netReceipt(deposit)).toBe(2700)
        expect(netReceipt({...deposit, net_amount:'3100.01',included_expenses:'100.06'})).toBe(2699.95)
        const result = prepare(deposit,catalog)
        expect(result.data.benefits.voucher.amount).toBe('160.30')
        expect(netReceipt(result.data)).toBe(2700)
    })
    it('never infers zero and never subtracts from a clean salary', () => {
        expect(netReceipt({...deposit, included_other:''})).toBeNull()
        const data = prepare({...deposit, net_basis:'salary_only', net_amount:'2700'},catalog).data
        expect(netReceipt(data)).toBe(2700)
        expect(data).not.toHaveProperty('included_mobility')
        expect(data).not.toHaveProperty('included_expenses')
        expect(netReceipt({...deposit, net_basis:'salary_only',net_amount:'2700'})).toBe(2700)
    })
    it('discards an unresolved amount during a mode switch', () => {
        const data = prepare({...deposit, net_basis:'unknown'},catalog).data
        expect(data).not.toHaveProperty('net_amount')
        expect(data).not.toHaveProperty('included_other')
        expect(netReceipt(data)).toBeNull()
        expect(netReceipt({...deposit, net_amount: '100'})).toBeLessThan(0)
    })
})
it('clears incompatible fields on country or arrangement changes', () => {
    const business = changeMarket({...deposit, leave_days:'25', adv_days:'5', weekly_hours:'38'},'BE','freelance_sole_trader')
    expect(business.rate_unit).toBe('day')
    for(const key of ['gross','period','net_basis','net_amount','included_mobility','weekly_hours','leave_days','adv_days']) expect(business).not.toHaveProperty(key)
    const student = changeMarket({...business, rate:'600', turnover: '123456'}, 'NL','student')
    expect(student.basis).toBe('gross')
    for(const key of ['turnover','rate','rate_unit','region']) expect(student).not.toHaveProperty(key)
    expect(deposit.benefits.voucher.amount).toBe('160,30')
})
it('keeps the home schedule private until opted in and preserves an explicit zero', () => {
    const data = copy({...deposit, working_days:'4', remote_days:'2.25'})
    expect(prepare(data,catalog).data).not.toHaveProperty('telework_days')
    setHomeDays(data,'2,5',true)
    expect(prepare(data,catalog).data).toMatchObject({remote_days:'2.5',telework_days:'2.5'})
    setHomeDays(data,'0',false)
    expect(prepare(data,catalog).data).toMatchObject({working_days:'4',remote_days:'0'})
    expect(data).not.toHaveProperty('telework_days')
    delete data.working_days
    setHomeDays(data,'0',true)
    expect(prepare(data,catalog).data).toMatchObject({telework_days:'0'})
    expect(data).not.toHaveProperty('remote_days')
    expect(reopen(data,catalog).telework_days).toBe('0')
    expect(reopen(data,catalog,'2026-10')).not.toHaveProperty('telework_days')
    expect(changeMarket(data,'BE','student')).not.toHaveProperty('telework_days')
    expect(changeMarket(data,'NL','employee')).not.toHaveProperty('telework_days')
    setHomeDays(data,'',true)
    expect(prepare(data,catalog).data).not.toHaveProperty('telework_days')
})
it('keeps reference-only attributes out of the private form', () => {
    const target = { ...filters, role:'operator', region:'flanders', experience:'3_5', age:'25_34', education:'master',
        sector:'manufacturing', work_mode:'office', status:'white_collar', company_size:'large', benefit:'car' }
    const form = initial(target,'2026-03',true)
    expect(form).toMatchObject({role:'operator',region:'flanders',experience:'3_5', benefits:{}})
    for (const key of ['age','education','sector','work_mode','status','company_size','benefit']) {
        expect(form).not.toHaveProperty(key)
    }
})
it('shows only released ranks and keeps track-specific comparison metrics', () => {
    const grades = { p10:null, p25:2100, p50:3000, p75:3000, p90:null }
    expect(position(3000,grades)).toBe('P50 – P75')
    expect(position(2199,grades)).toBe('P25 – P50')
    expect(position(3100,grades)).toBe('> P75')
    expect(position(500,grades)).toBe('< P25')
    const preview: Preview = { input: {...deposit, weekly_hours:'32', full_time_hours:'40'}, metrics:{ gross_month:'4100' }, warnings:[], breakdown:{components:{}, excluded:[], unpriced:[]} }
    expect(comparisonFor(preview, null)).toMatchObject({role:'operator',hours_band:'part_time',metric:'gross_month'})
    expect(comparisonFor(preview, {...filters, track:'student',metric:'student_net_hour'}).metric).toBe('gross_month')
})
it('exports an opt-in, rounded and allowlisted Markdown summary', () => {
    const entry = {
        input: {...deposit, age:'adult',education:'graduate',city:'PrivateCity',company_name:'PrivateEmployer',notes:'PrivateNotes',
            agreement:'PrivateAgreement',raw_title:'PrivateTitle',pay_scale:'PrivateScale',director_gross_month:'8921',
            working_days:'5', remote_days:'2.75', telework_days:'2.75'},
        metrics: { gross_month:'4111', net_month:'2700' }, receipt:{basis:'deposit',deductions:{included_expenses:'100',included_mobility:'300'}},
        series_id:'PrivateId', recovery_key:'PrivateKey',
    } as unknown as Entry
    for(const locale of ['nl','en'] as const) {
        const body = markdown(entry, catalog, locale,false)
        expect(body).not.toMatch(/Private|4111|8921|25–34|Higher education|3[.,]?100|2[.,]75/)
        expect(markdown(entry, catalog, locale,true)).not.toMatch(/2[.,]75/)
        expect(body).toMatch(/2[.,]?700/)
        expect(body).toContain('Voucher')
        expect(markdown(entry, catalog, locale,true)).toContain('25–34')
    }
})
