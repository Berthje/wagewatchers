<script setup lang="ts">
import { ArrowRight, Check, CheckCircle2, KeyRound, LockKeyhole, MessageSquareText, Send, ShieldCheck } from '@lucide/vue'
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { feedback } from '@/copy/ownership'
import { api, describe, Problem } from '@/lib/api'
import { listenOwnerChanges, ownerProof } from '@/lib/ownerEdit'
import { useUI } from '@/lib/ui'
import PrismShell from '@/components/PrismShell.vue'
import SelectBox from '@/components/SelectBox.vue'
import GlassMark from '@/components/ownership/GlassMark.vue'
import SecretTools from '@/components/ownership/SecretTools.vue'
import ProofField from '@/components/ownership/ProofField.vue'

type Status = { status: 'received' | 'reviewing' | 'resolved' | 'closed', reply: string | null }
const { t, props, action, locale } = useUI(feedback)
const tab = ref<'write' | 'track'>('write')
const category = ref('')
const message = ref('')
const contact = ref('')
const consent = ref(false)
const website = ref('')
const ticket = ref('')
const proof = ref('')
const result = ref<Status | null>(null)
const busy = ref(false)
const failure = ref('')
const errors = ref<Record<string, string>>({})
const form = ref<HTMLFormElement>()
const receipt = ref<HTMLElement>()
const input = ref<InstanceType<typeof ProofField>>()
const topics = computed(() => Object.fromEntries(
    (['bug', 'idea', 'calculation', 'privacy', 'abuse', 'spam'] as const).map(key => [key, t.value[key]])
))
const messageLength = computed(() => Array.from(message.value.trim()).length)
let pending: AbortController | null = null
let stop: () => void

function changeTab(next: 'write' | 'track') {
    if (busy.value) return
    errors.value = {}
    failure.value = ''
    result.value = null
    proof.value = ''
    tab.value = next
}

function clear() {
    pending?.abort()
    pending = null
    busy.value = false
    category.value = message.value = contact.value = website.value = ticket.value = ''
    consent.value = false
    changeTab('write')
}

async function submit() {
    if (busy.value) return
    errors.value = {}
    failure.value = ''
    const values: Record<string, unknown> = {
        category: category.value, message: message.value.trim(), website: website.value,
    }
    const email = contact.value.trim()
    if (!category.value) errors.value.category = t.value.subject
    if (messageLength.value < 5 || messageLength.value > 2000 ||
        /(?:WW1|FB1)[\s-]*[a-f0-9]{8}|[^\s@]+@[^\s@]+\.[^\s@]+/i.test(message.value)) {
        errors.value.message = t.value.invalidMessage
    }
    if (email) {
        if (!form.value?.querySelector<HTMLInputElement>('#contact')?.validity.valid) errors.value.contact = t.value.emailInvalid
        else if (!consent.value) errors.value.consent = t.value.consentInvalid
        values.contact = email
        values.contact_consent = consent.value
    }
    if (Object.keys(errors.value).length) return focusError()

    busy.value = true
    const request = pending = new AbortController()
    try {
        const response = await api<{ status_key: string }>(locale.value, 'feedback', 'POST', values, true, request.signal)
        if (request.signal.aborted) return
        ticket.value = response.status_key
        category.value = message.value = contact.value = website.value = ''
        consent.value = false
        await nextTick()
        receipt.value?.focus()
    } catch (reason) {
        if (request.signal.aborted) return
        failure.value = describe(reason, locale.value)
        if (reason instanceof Problem && reason.status === 422) {
            const invalid = reason.fields()
            if (invalid.message) errors.value.message = t.value.invalidMessage
            if (invalid.category) errors.value.category = t.value.subject
            if (invalid.contact) errors.value.contact = t.value.emailInvalid
            if (invalid.contact_consent) errors.value.consent = t.value.consentInvalid
            await focusError()
        }
    } finally {
        if (!request.signal.aborted) busy.value = false
    }
}

async function focusError() {
    await nextTick()
    form.value?.querySelector<HTMLElement>('[aria-invalid=true], .bad button, .bad select')?.focus()
}

async function check(key?: string) {
    if (busy.value) return
    const value = ownerProof(key || proof.value, 'FB1')
    failure.value = ''
    result.value = null
    if (!value) {
        failure.value = t.value.invalid
        input.value?.focus()
        return
    }
    tab.value = 'track'
    busy.value = true
    const request = pending = new AbortController()
    try {
        const status = await api<Status>(locale.value, 'feedback/status', 'POST', { key: value }, true, request.signal)
        if (request.signal.aborted) return
        result.value = status
        proof.value = ''
    } catch (reason) {
        if (!request.signal.aborted) failure.value = describe(reason, locale.value)
    } finally {
        if (!request.signal.aborted) busy.value = false
    }
}

onMounted(() => {
    if (location.hash === '#privacy') {
        category.value = 'privacy'
        history.replaceState(history.state, '', location.pathname)
    }
    window.addEventListener('pagehide', clear)
    stop = listenOwnerChanges(change => { if (change === 'locked') clear() })
})
onBeforeUnmount(() => {
    clear()
    window.removeEventListener('pagehide', clear)
    stop?.()
})
</script>

<template>
    <PrismShell :title="t.title">
        <div class="feedback-hero">
            <div class="wrap feedback-width between">
                <div>
                    <h1>{{ t.title }}</h1>
                    <p>{{ t.intro }}</p>
                    <div v-if="!props.preview" class="segments">
                        <button type="button" :aria-pressed="tab === 'write'" :disabled="busy" @click="changeTab('write')">{{ t.write }}</button>
                        <button type="button" :aria-pressed="tab === 'track'" :disabled="busy" @click="changeTab('track')">{{ t.track }}</button>
                    </div>
                </div>
                <GlassMark mail />
            </div>
        </div>
        <div class="wrap feedback-width feedback-body">
            <div v-if="props.preview" class="stack">
                <p>{{ t.localNote }}</p><a class="btn primary" :href="action('feedback')">{{ t.local }} <ArrowRight :size="17" /></a>
            </div>
            <div v-else class="forms">
                <section v-if="tab === 'write' && ticket" class="stack">
                    <div class="row receipt"><CheckCircle2 :size="24" /><h2 ref="receipt" tabindex="-1">{{ t.sent }}</h2></div>
                    <p class="sub">{{ t.keep }}</p>
                    <SecretTools ticket :secret="ticket" />
                    <div class="between end">
                        <button type="button" class="text-action" @click="clear">{{ t.again }}</button>
                        <button type="button" class="btn primary" @click="check(ticket)">{{ t.track }}<ArrowRight :size="17" /></button>
                    </div>
                </section>
                <form v-else-if="tab === 'write'" ref="form" class="stack" autocomplete="off" novalidate @submit.prevent="submit">
                    <div class="field" :class="{ bad: errors.category }">
                        <span class="field-name">{{ t.category }}</span>
                        <SelectBox v-model="category" :disabled="busy" :label="t.category" :empty="t.subject" :options="topics" @update:model-value="delete errors.category" />
                        <p v-if="errors.category" role="alert" class="field-error">{{ errors.category }}</p>
                    </div>
                    <div class="field">
                        <label for="message" class="between">{{ t.message }} <small class="number">{{ messageLength.toLocaleString(locale) }} / {{ (2000).toLocaleString(locale) }}</small></label>
                        <textarea id="message" v-model="message" class="field-input" rows="6" required spellcheck="false"
                            :placeholder="category === 'privacy' ? t.privacyPrompt : t.prompt" :disabled="busy" maxlength="2000"
                            :aria-invalid="!!errors.message" aria-describedby="hint" @input="delete errors.message" />
                        <p v-if="errors.message" role="alert" class="field-error">{{ errors.message }}</p>
                        <p id="hint" class="sub">{{ t.noPersonal }}</p>
                    </div>
                    <div class="field">
                        <label for="contact">{{ t.contact }}</label>
                        <input id="contact" v-model="contact" class="field-input" type="email" inputmode="email" autocomplete="off" maxlength="254"
                            :aria-invalid="!!errors.contact" autocapitalize="off" spellcheck="false" :disabled="busy"
                            @input="delete errors.contact; consent = false" />
                        <p v-if="errors.contact" class="field-error" role="alert">{{ errors.contact }}</p>
                    </div>
                    <label v-if="contact.trim()" class="tick">
                        <input v-model="consent" type="checkbox" required :disabled="busy" :aria-invalid="!!errors.consent" @change="delete errors.consent" />
                        <span>{{ t.consent }}<span v-if="errors.consent" class="field-error block" role="alert">{{ errors.consent }}</span></span>
                    </label>
                    <label class="trap" aria-hidden="true">Website<input v-model="website" type="text" name="website" autocomplete="off" tabindex="-1" /></label>
                    <p v-if="failure" class="field-error" role="alert">{{ failure }}</p>
                    <div class="between end">
                        <span class="sub row"><LockKeyhole :size="15" />{{ t.anonymous }}</span>
                        <button type="submit" class="btn primary" :disabled="busy"><Send :size="17" />{{ busy ? t.busy : t.write }}</button>
                    </div>
                </form>
                <form v-else class="stack" autocomplete="off" @submit.prevent="check()">
                    <p class="sub">{{ t.statusHelp }}</p>
                    <ProofField ref="input" v-model="proof" :label="t.code" ticket :disabled="busy" :invalid="!!failure" @update:model-value="failure = ''; result = null" />
                    <p v-if="failure" class="field-error" role="alert">{{ failure }}</p>
                    <div class="between end">
                        <button type="button" class="text-action" @click="clear">{{ t.clear }}</button>
                        <button type="submit" class="btn primary" :disabled="busy">{{ busy ? t.busy : t.track }}<ArrowRight :size="17" /></button>
                    </div>
                    <div role="status" aria-live="polite">
                        <section v-if="result" class="reply">
                            <h2 class="row"><Check :size="21" /> {{ t[result.status] }}</h2>
                            <h3>{{ t.reply }}</h3>
                            <p>{{ result.reply || t.empty }}</p>
                        </section>
                    </div>
                </form>
            </div>
            <aside class="stack">
                <section>
                    <h2 class="row"><ShieldCheck :size="21" />{{ t.safe }}</h2>
                    <p class="sub">{{ t.verification }}</p>
                </section>
                <section>
                    <h2 class="row">
                        <MessageSquareText v-if="tab === 'write'" :size="20" /><KeyRound v-else :size="20" />{{ t.nextSteps }}
                    </h2>
                    <p class="sub">{{ t.nextNote }}</p>
                </section>
            </aside>
        </div>
    </PrismShell>
</template>

<style scoped>
.feedback-width { max-width: 1000px; }
.feedback-hero { background: var(--air); border-bottom: 1px solid var(--edge); }
.feedback-hero .wrap { padding-block: 39px 35px; }
.feedback-hero p { margin-block: 13px 22px; color: var(--copy); max-width: 57ch; line-height: 1.65; }
.feedback-hero svg { width: min(30%, 275px); margin-right: 3%; }
.feedback-hero .segments { max-width: 100%; }
.feedback-body { display: grid; grid-template-columns: minmax(0, 1fr) minmax(250px, 32%); gap: clamp(35px, 7vw, 90px); padding-block: 38px 75px; }
.forms, .forms > * { min-width: 0; }
.feedback-body aside { align-self: start; border-left: 1px solid var(--edge); padding-left: clamp(22px, 3vw, 38px); gap: 30px; }
aside h2 { font-size: 16px; }
aside h2 svg { color: var(--violet); }
aside .sub { margin-top: 9px; }
.field small { color: var(--muted); font-weight: 525; font-size: 12px; }
.field .sub { font-size: 13px; }
.bad :deep(.select-box) { border-color: var(--warning); }
.trap { position: absolute; width: 1px; height: 1px; margin: -1px; clip-path: inset(50%); overflow: hidden; pointer-events: none; }
.end { flex-wrap: wrap; }
.end .row { flex: 1 1 200px; gap: 7px; font-size: 13px; }
.receipt, .reply h2 { color: var(--green); }
.reply { padding: 21px; border-radius: 18px; background: var(--wash); overflow-wrap: anywhere; }
.reply h2, .reply h3 { font-size: 16px; }
.reply h3 { margin: 20px 0 6px; }
.reply p { white-space: pre-line; font-size: 15px; line-height: 1.65; }
@media (max-width: 750px) {
    .feedback-body { grid-template-columns: minmax(0,1fr); padding-block: 26px 52px; }
    .feedback-body aside { border: 0; border-top: 1px solid var(--edge); padding: 27px 0 0; }
    .feedback-hero .wrap { position: relative; display: block; padding-block: 29px; }
    .feedback-hero h1 { max-width: calc(100% - 93px); }
    .feedback-hero svg { position: absolute; top: 14px; right: 0; width: 88px; margin: 0; }
    .feedback-hero p { font-size: 15px; margin: 18px 0; }
    .end button { max-width: 100%; }
}
@media print { .feedback-body { display: none; } }
</style>
