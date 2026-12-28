import { afterEach, describe, expect, it, vi } from 'vitest'
import type { Entry } from '../../resources/js/lib/types'
import {
    captureOwnerFragment, clearEdit, consumeEdit, consumeOwnerFragment, listenOwnerChanges, notifyOwnerChange,
    ownerProof, pairingCode, parseOwnerFragment, pastedProof, stageEdit,
} from '../../resources/js/lib/ownerEdit'

const key = 'WW1' + '-AB12CD34'.repeat(12)
const prompt = '#key=' + key
const origin = 'https://test.invalid'
const code = 'ABCXY-6789Z'
const entry = { series_id: 'sample', observation_id: 'period', revision: 1 } as Entry

afterEach(() => {
    clearEdit()
    vi.useRealTimers()
    vi.unstubAllGlobals()
})

describe('private proof and invitation routing', () => {
    it('keeps recovery and status secrets separate and normalises only presentation', () => {
        expect(ownerProof(key.toLowerCase().replaceAll('-', ' '), 'WW1')).toBe(key)
        expect(ownerProof(key, 'FB1')).toBeNull()
        expect(ownerProof(key + '1', 'WW1')).toBeNull()
        expect(ownerProof('WW1-' + 'A'.repeat(95), 'WW1')).toBeNull()
        expect(pairingCode('abcxy 6789z')).toBe(code)
        expect(pairingCode('01OIL-6789Z')).toBeNull()
    })

    it('accepts a pasted proof only on the expected origin and neutral path', () => {
        expect(pastedProof(origin + '/manage' + prompt, 'key', origin)).toBe(key)
        expect(pastedProof(origin + '/manage#pair=' + code, 'pair', origin)).toBe(code)
        expect(pastedProof('https://other.invalid/manage' + prompt, 'key', origin)).toBeNull()
        expect(pastedProof(origin + '/share' + prompt, 'key', origin)).toBeNull()
        expect(pastedProof(origin + '/manage?test=1' + prompt, 'key', origin)).toBeNull()
        expect(pastedProof(origin + '/manage' + prompt, 'pair', origin)).toBeNull()
        expect(parseOwnerFragment(prompt + '&pair=' + code)).toBeNull()
        expect(parseOwnerFragment(prompt + '&key=' + key)).toBeNull()
        expect(parseOwnerFragment('#status=' + key)).toBeNull()
    })

    it('strips fragments before any network exchange and hands proof to the screen once', () => {
        const location = { pathname: '/manage', hash: prompt }
        const replaceState = vi.fn(() => { location.hash = '' })
        const fetch = vi.fn()
        vi.stubGlobal('window', new EventTarget())
        vi.stubGlobal('location', location)
        vi.stubGlobal('history', { state: null, replaceState })
        vi.stubGlobal('fetch', fetch)
        captureOwnerFragment()
        expect(replaceState).toHaveBeenCalledWith(null, '', '/manage')
        expect(fetch).not.toHaveBeenCalled()
        expect(consumeOwnerFragment()).toEqual({ kind: 'key', value: key })
        expect(consumeOwnerFragment()).toBeNull()
        location.hash = '#pair=' + code
        captureOwnerFragment()
        window.dispatchEvent(new Event('pagehide'))
        expect(consumeOwnerFragment()).toBeNull()
    })
})

describe('in-memory owner handoff', () => {
    it('prevents a server-side request from leaving an edit for a later visitor', () => {
        stageEdit({ mode: 'correct', entry })
        vi.stubGlobal('window', new EventTarget())
        expect(consumeEdit()).toBeNull()
    })

    it('consumes once, expires abandoned visits and drops state on navigation', () => {
        vi.useFakeTimers()
        vi.stubGlobal('window', new EventTarget())
        stageEdit({ mode: 'correct', entry })
        expect(consumeEdit()).toEqual({ mode: 'correct', entry })
        expect(consumeEdit()).toBeNull()
        stageEdit({ mode: 'append', entry })
        vi.advanceTimersByTime(60_001)
        expect(consumeEdit()).toBeNull()
        stageEdit({ mode: 'append', entry })
        window.dispatchEvent(new Event('pagehide'))
        expect(consumeEdit()).toBeNull()
    })

    it('broadcasts only the invalidation signal and clears in-flight edits on another tab’s lock', () => {
        vi.stubGlobal('window', new EventTarget())
        const postMessage = vi.fn()
        const channel = new EventTarget()
        vi.stubGlobal('BroadcastChannel', class extends EventTarget {
            postMessage = postMessage
            addEventListener = channel.addEventListener.bind(channel)
            removeEventListener = channel.removeEventListener.bind(channel)
            close = vi.fn()
        })
        const receive = vi.fn()
        const stop = listenOwnerChanges(receive)
        stageEdit({ mode: 'correct', entry })
        notifyOwnerChange()
        expect(postMessage).toHaveBeenCalledWith('changed')
        channel.dispatchEvent(new MessageEvent('message', { data: 'locked' }))
        expect(receive).toHaveBeenCalledWith('locked')
        expect(consumeEdit()).toBeNull()
        stop()
        channel.dispatchEvent(new MessageEvent('message', { data: 'changed' }))
        expect(receive).toHaveBeenCalledTimes(1)
    })
})
