import { afterEach, describe, expect, it, vi } from 'vitest'
import { visibleEdition, watchExpiry } from '../../resources/js/lib/wrapped/season'

const end = Date.parse('2027-01-09T23:00:00Z')
const live = {edition: 2026, editionEndsAt: end, preview: false}

afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
})

describe('Wrapped retirement in open tabs', () => {
    it('never invents a year or keeps an expired edition from a restored page', () => {
        expect(visibleEdition(live, end - 1)).toBe(2026)
        expect(visibleEdition(live, end)).toBeNull()
        expect(visibleEdition({...live, edition: null}, end - 1)).toBeNull()
        expect(visibleEdition({...live, editionEndsAt: null}, end - 1)).toBeNull()
        expect(visibleEdition({...live, preview: true, editionEndsAt: null}, end + 1)).toBe(2026)
    })

    it('removes a live link at the exact end of a full three-week timer', () => {
        const length = 21 * 24 * 60 * 60 * 1000
        vi.useFakeTimers()
        vi.setSystemTime(end - length)
        vi.stubGlobal('window', new EventTarget())
        vi.stubGlobal('document', new EventTarget())
        const expire = vi.fn()
        watchExpiry(end, expire)
        vi.advanceTimersByTime(length - 1)
        expect(expire).not.toHaveBeenCalled()
        vi.advanceTimersByTime(1)
        expect(expire).toHaveBeenCalledTimes(1)
        window.dispatchEvent(new Event('focus'))
        expect(expire).toHaveBeenCalledTimes(1)
        expect(vi.getTimerCount()).toBe(0)
    })

    it.each(['focus', 'pageshow', 'visibilitychange'])('detects an overdue suspended tab on %s', event => {
        vi.useFakeTimers()
        vi.setSystemTime(end - 500)
        vi.stubGlobal('window', new EventTarget())
        vi.stubGlobal('document', new EventTarget())
        const expire = vi.fn()
        const previous = watchExpiry(end, expire)
        previous()
        watchExpiry(end, expire)
        vi.setSystemTime(end + 1)
        const target = event === 'visibilitychange' ? document : window
        target.dispatchEvent(new Event(event))
        expect(expire).toHaveBeenCalledTimes(1)
        expect(vi.getTimerCount()).toBe(0)
    })
})
