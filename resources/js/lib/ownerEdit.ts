import type { Entry } from './types'

export type EditIntent = { mode: 'correct' | 'append', entry: Entry }
export type OwnerFragment = { kind: 'key' | 'pair', value: string }
export type OwnerChange = 'locked' | 'changed'

let edit: EditIntent | null = null
let fragment: OwnerFragment | null = null
let timeout: ReturnType<typeof setTimeout> | undefined

/** Transfer exactly one edit between mounted pages. Never put the entry in router data or history. */
export function stageEdit(intent: EditIntent) {
    if (typeof window === 'undefined') return
    clearEdit()
    edit = intent
    timeout = setTimeout(clearEdit, 60_000)
    window.addEventListener('pagehide', clearEdit, { once: true })
}

export function clearEdit() {
    edit = null
    if (timeout) clearTimeout(timeout)
    timeout = undefined
    if (typeof window !== 'undefined') window.removeEventListener('pagehide', clearEdit)
}

export function consumeEdit(): EditIntent | null {
    if (typeof window === 'undefined') return null
    const saved = edit
    clearEdit()
    return saved
}

export function ownerProof(value: string, purpose: 'WW1' | 'FB1'): string | null {
    if (value.length > 160) return null
    const code = value.replace(/[\s-]/g, '').toUpperCase()
    if (!code.startsWith(purpose) || !/^[0-9A-F]{96}$/.test(code.slice(3))) return null
    return purpose + '-' + code.slice(3).match(/.{8}/g)!.join('-')
}

export function pairingCode(value: string): string | null {
    const code = value.replace(/[\s-]/g, '').toUpperCase()
    return /^[A-HJ-NP-Z2-9]{10}$/.test(code) ? code.slice(0, 5) + '-' + code.slice(5) : null
}

export function parseOwnerFragment(hash: string): OwnerFragment | null {
    if (hash.length > 480) return null
    const values = new URLSearchParams(hash.slice(1))
    if (values.size !== 1) return null
    const key = ownerProof(values.get('key') ?? '', 'WW1')
    if (key) return { kind: 'key', value: key }
    const pair = pairingCode(values.get('pair') ?? '')
    return pair ? { kind: 'pair', value: pair } : null
}

/** Called synchronously in the browser entry point, before Inertia reads the location. */
export function captureOwnerFragment() {
    if (typeof window === 'undefined' || !/^\/(?:(?:en|nl|fr|de)\/)?manage\/?$/.test(location.pathname)) return
    const hash = location.hash
    if (!hash || hash === '#content') return
    try {
        history.replaceState(history.state, '', location.pathname)
    } catch {
        location.replace(location.pathname)
        return
    }
    fragment = parseOwnerFragment(hash)
    window.addEventListener('pagehide', () => { fragment = null }, { once: true })
}

export function consumeOwnerFragment(): OwnerFragment | null {
    if (typeof window === 'undefined') return null
    captureOwnerFragment()
    const saved = fragment
    fragment = null
    return saved
}

export function pastedProof(value: string, kind: 'key' | 'pair', origin: string) {
    const code = kind === 'key' ? ownerProof(value, 'WW1') : pairingCode(value)
    if (code) return code
    try {
        const url = new URL(value.trim())
        if (url.origin !== origin || url.pathname !== '/manage' || url.search || url.username || url.password) return null
        const part = parseOwnerFragment(url.hash)
        return part?.kind === kind ? part.value : null
    } catch {
        return null
    }
}

// Send only the invalidation signal. The other tab must check its own grants.
const channelName = 'wagewatchers.owner'
let changes: BroadcastChannel | null = null
let listeners = 0
export function notifyOwnerChange(change: OwnerChange = 'changed') {
    if (typeof window === 'undefined') return
    if (change === 'locked') clearEdit()
    try {
        const channel = changes ?? new BroadcastChannel(channelName)
        channel.postMessage(change)
        if (!changes) channel.close()
    } catch { /* The receiving page also revalidates after a visibility change. */ }
}

export function listenOwnerChanges(receive: (change: OwnerChange) => void): () => void {
    if (typeof window === 'undefined') return () => {}
    try {
        const channel = changes ??= new BroadcastChannel(channelName)
        const listener = ({ data }: MessageEvent) => {
            if (data === 'locked' || data === 'changed') {
                clearEdit()
                receive(data)
            }
        }
        channel.addEventListener('message', listener)
        listeners++
        let listening = true
        return () => {
            if (!listening) return
            listening = false
            channel.removeEventListener('message', listener)
            if (--listeners === 0) {
                channel.close()
                changes = null
            }
        }
    } catch {
        return () => {}
    }
}
