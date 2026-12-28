<script setup lang="ts">
import { ArrowRight, Check, CheckCircle2, Clock3, MonitorSmartphone, ShieldCheck } from '@lucide/vue'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { pairing } from '@/copy/ownership'
import { api, describe, Problem } from '@/lib/api'
import { pastedProof } from '@/lib/ownerEdit'
import { countdown, role } from '@/lib/ownerData'
import { useUI } from '@/lib/ui'
import type { Entry } from '@/lib/types'
import SelectBox from '@/components/SelectBox.vue'

type Mode = Entry['access']['mode']
type Invitation = { code: string, phrase: string, expires_at: string }
type Match = Omit<Invitation, 'code'> & { mode: Mode }
type Progress = { status: 'waiting' } | { status: 'approved', mode: Mode }
const p = defineProps<{
    receive: boolean, choices: Entry[], selected?: string, initialCode?: string,
}>()
const emit = defineEmits<{ connected: [entry: Entry], close: [] }>()
const { t, locale, catalog, month } = useUI(pairing)
const invited = ref(p.initialCode || '')
const index = ref(String(Math.max(0, p.choices.findIndex(entry => entry.series_id === p.selected))))
const options = computed(() => Object.fromEntries(p.choices.map((entry, i) => [
    String(i), (i + 1) + '. ' + role(entry, catalog.value) + ' · ' + month(entry.input.effective_month) + ' · ' + entry.input.country,
])))
const selected = computed(() => p.choices[Number(index.value)])
const mode = ref<Mode | null>(null)
const phase = ref<'code' | 'starting' | 'waiting' | 'compare' | 'done' | 'expired'>(p.receive ? 'starting' : 'code')
const invitation = ref<Invitation | null>(null)
const agreed = ref(false)
const error = ref('')
const busy = ref(false)
const now = ref(0)
const qr = ref('')
const expiry = computed(() => invitation.value?.expires_at)
let clock: ReturnType<typeof setInterval>
let timer: ReturnType<typeof setTimeout>
const controller = new AbortController()

function updateTime() {
    now.value = Date.now()
    if (!expiry.value || now.value < Date.parse(expiry.value)) return
    clearTimeout(timer)
    invitation.value = null
    phase.value = 'expired'
    qr.value = ''
    error.value = ''
}

async function start() {
    if (busy.value) return
    phase.value = 'starting'
    error.value = ''
    busy.value = true
    try {
        const value = await api<Invitation>(locale.value, 'pairings', 'POST')
        if (controller.signal.aborted) {
            void api(locale.value, 'pairings', 'DELETE').catch(() => {})
            return
        }
        invitation.value = value
        phase.value = 'waiting'
        agreed.value = false
        updateTime()
        timer = setTimeout(poll, 3000)
        // The QR contains only a short-lived invitation locator. Generation is entirely local.
        const url = location.origin + '/manage#pair=' + value.code
        void import('qrcode').then(module => module.default.toDataURL(url, {
            width: 400, margin: 4, errorCorrectionLevel: 'M', color: { dark: '#171732', light: '#ffffff' },
        })).then(src => {
            if (!controller.signal.aborted && invitation.value?.code === value.code) qr.value = src
        }).catch(() => { /* The same invitation is available as a manual code. */ })
    } catch (reason) {
        error.value = describe(reason, locale.value)
    } finally {
        busy.value = false
    }
}

async function poll() {
    if (phase.value !== 'waiting' || controller.signal.aborted) return
    try {
        const status = await api<Progress>(locale.value, 'pairings/status', 'POST', {}, true, controller.signal)
        if (controller.signal.aborted || phase.value !== 'waiting') return
        if (status.status === 'approved') {
            phase.value = 'compare'
            mode.value = status.mode
            error.value = ''
        } else {
            timer = setTimeout(poll, 3000)
        }
    } catch (reason) {
        if (controller.signal.aborted) return
        if (reason instanceof Problem && reason.status === 404) {
            phase.value = 'expired'
            invitation.value = null
            qr.value = ''
        } else {
            error.value = describe(reason, locale.value)
        }
    }
}

function retry() {
    error.value = ''
    if (!p.receive) {
        phase.value = 'code'
        invited.value = ''
        agreed.value = false
        mode.value = null
    } else if (phase.value === 'waiting') {
        void poll()
    } else {
        void start()
    }
}

async function compare() {
    if (busy.value || !selected.value) return
    const code = pastedProof(invited.value, 'pair', location.origin)
    if (!code) {
        error.value = t.value.codeInvalid
        return
    }
    busy.value = true
    error.value = ''
    try {
        const match = await api<Match>(locale.value, 'pairings/match', 'POST',
            { code, series_id: selected.value.series_id }, true, controller.signal)
        if (controller.signal.aborted) return
        invitation.value = { ...match, code }
        mode.value = match.mode
        phase.value = 'compare'
        updateTime()
    } catch (reason) {
        if (!controller.signal.aborted) error.value = describe(reason, locale.value)
    } finally {
        busy.value = false
    }
}

async function confirm() {
    if (busy.value || !agreed.value || !invitation.value || phase.value !== 'compare') return
    const { phrase, code } = invitation.value
    const data = { phrase, confirm: true }
    busy.value = true
    error.value = ''
    try {
        if (p.receive) {
            const response = await api<{ entries: Entry[] }>(locale.value, 'pairings/redeem', 'POST', data, true, controller.signal)
            if (controller.signal.aborted) return
            invitation.value = null
            emit('connected', response.entries[0])
        } else {
            const response = await api<{ mode: Mode }>(locale.value, 'pairings/approve', 'POST',
                { ...data, code, series_id: selected.value.series_id }, true, controller.signal)
            if (controller.signal.aborted) return
            mode.value = response.mode
            phase.value = 'done'
        }
    } catch (reason) {
        if (controller.signal.aborted) return
        if (reason instanceof Problem && reason.status === 404) {
            phase.value = 'expired'
            invitation.value = null
        } else {
            error.value = describe(reason, locale.value)
        }
    } finally {
        busy.value = false
    }
}

onMounted(() => {
    updateTime()
    clock = setInterval(updateTime, 1000)
    if (p.receive) void start()
})
onBeforeUnmount(() => {
    controller.abort()
    clearInterval(clock)
    clearTimeout(timer)
    if (p.receive && invitation.value) void api(locale.value, 'pairings', 'DELETE').catch(() => {})
    invitation.value = null
    qr.value = invited.value = ''
})
</script>

<template>
    <div class="stack pair">
        <form v-if="phase === 'code'" @submit.prevent="compare" class="stack" autocomplete="off">
            <p class="sub">{{ t.prompt }}</p>
            <div class="field">
                <span class="field-name">{{ t.history }}</span>
                <SelectBox v-if="choices.length > 1" v-model="index" :options :label="t.history" :disabled="busy" />
                <strong v-else>{{ options[index] }}</strong>
            </div>
            <label class="field">
                <span class="field-name">{{ t.code }}</span>
                <input v-model="invited" class="field-input invitation" dir="ltr" placeholder="XXXXX-XXXXX" required
                    spellcheck="false" maxlength="160" autocapitalize="characters" autocomplete="off" :disabled="busy" />
            </label>
            <button type="submit" class="btn primary" :disabled="busy">{{ busy ? t.busy : t.compare }}<ArrowRight :size="17" /></button>
        </form>
        <div v-if="phase === 'starting' && !error" role="status" class="sub">{{ t.busy }}</div>
        <div v-if="phase === 'expired' || (error && ['waiting','starting'].includes(phase))" class="stack">
            <p v-if="!error" role="status">{{ t.expired }}</p>
            <button class="btn outline" type="button" @click="retry">{{ t.retry }}</button>
        </div>
        <p v-if="error" role="alert" class="field-error">{{ error }}</p>
        <template v-if="invitation">
            <div v-if="phase === 'waiting'" class="stack waiting">
                <p class="sub">{{ t.instructions }}</p>
                <div class="invitation-grid">
                    <img v-if="qr" :src="qr" :alt="t.scan" width="160" height="160" />
                    <div>
                        <span class="field-name">{{ t.code }}</span>
                        <div class="invitation" dir="ltr" translate="no">{{ invitation.code }}</div>
                    </div>
                </div>
            </div>
            <p v-if="phase === 'done'" role="status" class="row complete"><CheckCircle2 :size="22" />{{ t.complete }}</p>
            <div class="matched">
                <div class="between">
                    <span v-if="phase === 'waiting'" role="status" class="row"><i />{{ t.waiting }}</span>
                    <span v-else-if="receive" role="status" class="row"><Check :size="18" />{{ t.approved }}</span>
                    <span v-else class="row"><MonitorSmartphone :size="18" />{{ t.phrase }}</span>
                    <span role="timer" class="row number" :aria-label="t.remaining">
                        <Clock3 :size="16" />{{ countdown(invitation.expires_at, now) }}
                    </span>
                </div>
                <p v-if="receive" class="sub">{{ t.phrase }}</p>
                <strong translate="no" dir="ltr">{{ invitation.phrase }}</strong>
            </div>
            <p v-if="!receive">{{ options[index] }}</p>
            <div v-if="mode" class="sub">
                <strong v-if="mode === 'temporary'">{{ t.temporary }} · </strong>{{ mode === 'temporary' ? t.short : t.owner }}
            </div>
            <template v-if="phase === 'compare'">
                <label class="tick"><input v-model="agreed" type="checkbox" :disabled="busy" />{{ t.matches }}</label>
                <button class="btn primary" type="button" :disabled="!agreed || busy" @click="confirm">
                    <Check :size="17" />{{ busy ? t.busy : receive ? t.finish : t.approve }}
                </button>
            </template>
        </template>
        <p v-if="phase !== 'done'" class="sub row caution"><ShieldCheck :size="18" />{{ t.caution }}</p>
        <button type="button" class="text-action" :disabled="busy" @click="emit('close')">{{ phase === 'done' ? t.close : t.cancel }}</button>
    </div>
</template>

<style scoped>
.pair { min-width: 0; gap: 18px; }
.pair > * { min-width: 0; }
.invitation-grid { display: flex; align-items: center; justify-content: center; gap: 12px 22px; flex-wrap: wrap; }
.invitation-grid img { border-radius: 17px; border: 1px solid var(--line); }
.invitation-grid > div { text-align: center; }
.invitation { font-family: ui-monospace, monospace; color: var(--ink); font-size: 19px; letter-spacing: .065em; font-weight: 680; }
div.invitation { margin-top: 6px; user-select: all; }
.matched { background: var(--air); border: 1px solid var(--handle); padding: 18px; border-radius: 18px; }
.matched .between { color: var(--violet); font-size: 13px; font-weight: 690; flex-wrap: wrap; gap: 7px; }
.matched .row { gap: 6px; }
.matched i { border-radius: 50%; display: block; height: 7px; width: 7px; background: var(--active); }
.matched .sub { margin-top: 15px; }
.matched strong { display: block; margin-top: 5px; font-size: clamp(20px, 5vw, 25px); letter-spacing: -.035em; font-weight: 740; user-select: none; }
.caution { align-items: flex-start; font-size: 13px; }
.caution svg { margin-top: 2px; color: var(--violet); }
.complete { color: var(--green); font-weight: 700; }
</style>
