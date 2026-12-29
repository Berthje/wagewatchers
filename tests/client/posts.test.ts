import { describe, expect, it } from 'vitest'
import { benefitRange, canReview, matchesEntry, postsForGroup, postQuery, publicSlug, returnQuery, type SalaryPost } from '../../resources/js/lib/posts'
import type { Catalog } from '../../resources/js/lib/types'
import { postOwnerCopy, postsCopy } from '../../resources/js/copy/posts'

const catalog = {
    countries:{GB:{label:'United Kingdom',currency:'GBP'}}, tracks:{employee:'Employee'},
    families:{tech:'Technology'}, roles:{developer:{label:'Developer'}}, sector:{it:'IT'}, experience:{'3_5':'3–5 years'}, hours_band:{full_time:'Full time'},
    metrics:{gross_month:'Gross per month'}, packs:{GB:{benefits:{pension:{label:'Pension'}}}},
} as unknown as Catalog
const post: SalaryPost = {
    slug:null,country:'GB',currency:'GBP',track:'employee',family:'tech',sector:'it',
    role:'developer',experience:'3_5',hours_band:'full_time',metrics:{gross_month:'4200'},benefits:['pension'],benefit_values:{pension:'500-1000'},
}

describe('public salary posts', () => {
    it('never puts ownership, exact profile fields or a post body in a filter URL', () => {
        const row = {...post,series_id:'private',observation_id:'private',age_years:28,raw_title:'exact',notes:'private',preview_token:'secret'}
        expect(postQuery(row)).toBe('?country=GB&experience=3_5&family=tech&hours_band=full_time&role=developer&sector=it&track=employee')
        expect(postQuery({role:'other',benefit:'pension'})).toBe('')
        expect(postQuery({family:null,sector:null})).toBe('')
        const cursor = 'a'.repeat(32)
        expect(postQuery({country:'GB'},cursor)).toBe('?country=GB&cursor=' + cursor)
        expect(postQuery({country:'GB'},'private')).toBe('?country=GB')
        expect(publicSlug(cursor)).toBe(true)
        for (const value of [null, 'private', cursor + '/admin', 'ab'.repeat(32)]) expect(publicSlug(value)).toBe(false)
    })
    it('carries only shared group dimensions and current market benefits to individual posts', () => {
        const f = {country:'BE',track:'employee',metric:'gross_month',include_outliers:false,sector:'technology',
            role:'software_engineer',age_years:'y35',province:'brussels',experience_years:'y14',benefit:'eco_vouchers'} as const
        const base = '?country=BE&role=software_engineer&sector=technology&track=employee'
        expect(postsForGroup(f,['pension'])).toBe(base)
        expect(postsForGroup(f,['eco_vouchers'])).toBe('?benefit=eco_vouchers&' + base.slice(1))
        expect(postsForGroup({...f,role:'esco_specialist',experience:'3_5'})).toBe('?country=BE&experience=3_5&sector=technology&track=employee')
    })
    it('requires an exact owner period and revision before preview', () => {
        const state = {eligible:true,observation_id:'current',revision:4,slug:null}
        expect(matchesEntry(state,{observation_id:'current',revision:4})).toBe(true)
        expect(matchesEntry(state,{observation_id:'current',revision:3})).toBe(false)
        expect(matchesEntry(state,{observation_id:'earlier',revision:4})).toBe(false)
    })
    it('will not offer publication of hidden, unknown or mismatched preview details', () => {
        expect(canReview(post,catalog)).toBe(true)
        expect(canReview({...post,role:null,family:null,sector:null,benefits:[],benefit_values:{}},catalog)).toBe(true)
        expect(canReview({...post,benefit_values:{}},catalog)).toBe(true)
        for (const change of [
            {currency:'EUR'}, {country:'BE'}, {family:'unknown'}, {benefits:['unlabelled']}, {notes:'private'},
            {role:'other'}, {role:'unlabelled'}, {benefit_values:{private:'10000+'}}, {benefit_values:{pension:'-123'}},
            {metrics:{}}, {metrics:{gross_month:'bad'}}, {metrics:{gross_year:'35000'}}, {slug:'a'.repeat(32)},
        ]) expect(canReview({...post,...change} as SalaryPost,catalog)).toBe(false)
    })
    it('shows native annual ranges without assigning amounts to unpriced benefits', () => {
        const native = (n:number) => '£' + n
        expect(benefitRange('0-500',native)).toBe('£0 – £500')
        expect(benefitRange('10000+',native)).toBe('£10000+')
        expect(benefitRange('500-200',native)).toBeNull()
        expect(benefitRange('',native)).toBeNull()
    })
    it('restores only a recent matching public filter query and never a destination URL', () => {
        const slug = 'a'.repeat(32)
        const hint = (query:string) => JSON.stringify({slug,query,at:1})
        const query = '?benefit=pension&country=GB&role=developer'
        expect(returnQuery(slug,hint(query),2)).toBe(query)
        expect(returnQuery(slug,hint(query),999999)).toBe('')
        expect(returnQuery('b'.repeat(32),hint(query),2)).toBe('')
        expect(returnQuery(slug,hint('https://other.invalid/posts'),2)).toBe('')
        expect(returnQuery(slug,hint('?country=GB&key=secret'),2)).toBe('?country=GB')
    })
    it('provides all four languages for public and private surfaces', () => {
        for (const row of Object.values({...postsCopy,...postOwnerCopy})) expect(row.filter(Boolean)).toHaveLength(4)
    })
})
