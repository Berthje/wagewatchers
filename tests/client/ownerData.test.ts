import { describe, expect, it } from 'vitest'
import type { Entry } from '../../resources/js/lib/types'
import { countdown, histories, isFresh, unchanged } from '../../resources/js/lib/ownerData'
import { feedback, ownership, pairing, recovery } from '../../resources/js/copy/ownership'

const first = {
    series_id: 'one', observation_id: 'first', revision: 1,
    input: { gross: '4000.00', effective_month: '2026-03' },
    access: { mode: 'owner', fresh_until: '2026-11-11T12:05:00Z' },
} as Entry
const later = { ...first, observation_id: 'later', input: { ...first.input, effective_month: '2026-06' } }
const second = { ...first, series_id: 'two', observation_id: 'other' }

describe('pay history controls', () => {
    it('groups only by explicit series and leaves equal pay in other histories separate', () => {
        const entries = [first, second, later]
        const grouped = histories(entries)
        expect(grouped.map(item => item.id)).toEqual(['one', 'two'])
        expect(grouped[0].periods).toEqual([later, first])
        expect(grouped[0].latest).toBe(later)
        expect(entries).toEqual([first, second, later])
    })

    it('rejects stale periods, additions or corrections before destructive actions', () => {
        const snapshot = histories([first, later])[0]
        expect(unchanged(snapshot, [later, first, second])).toBe(true)
        expect(unchanged(snapshot, [first])).toBe(false)
        expect(unchanged(snapshot, [first, { ...later, revision: 2 }])).toBe(false)
        expect(unchanged(snapshot, [first, later, { ...later, observation_id: 'next' }])).toBe(false)
    })

    it('requires owner mode and an unexpired time for privileged actions', () => {
        const now = Date.parse('2026-11-11T12:03:00Z')
        expect(isFresh(first, now)).toBe(true)
        expect(isFresh(first, now + 120_000)).toBe(false)
        expect(isFresh({ ...first, access: { ...first.access, mode: 'temporary' } }, now)).toBe(false)
        expect(countdown(first.access.fresh_until!, now)).toBe('2:00')
        expect(countdown(first.access.fresh_until!, now + 119_001)).toBe('0:01')
        expect(countdown(first.access.fresh_until!, now + 120_001)).toBe('0:00')
    })

    it('provides complete text for every supported language', () => {
        for (const copy of [feedback, ownership, pairing, recovery]) {
            for (const translations of Object.values(copy)) {
                expect(translations).toHaveLength(4)
                expect(translations.every((text: string) => text.trim().length > 0)).toBe(true)
            }
        }
    })
})
