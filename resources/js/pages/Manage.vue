<script setup lang="ts">
import { router } from '@inertiajs/vue3'
import { ArrowRight, CalendarPlus, Check, ChevronRight, CircleHelp, Clock3, KeyRound, LockKeyhole, MonitorSmartphone, Pencil, ShieldCheck, Trash2 } from '@lucide/vue'
import { computed, defineAsyncComponent, nextTick, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue'
import { ownership } from '@/copy/ownership'
import { loadProfiles } from '@/lib/directory'
import { api, describe, Problem } from '@/lib/api'
import { accessTime, histories, isFresh, place, role, unchanged, type AccessAction, type PayHistory } from '@/lib/ownerData'
import { clearEdit, consumeOwnerFragment, listenOwnerChanges, notifyOwnerChange, stageEdit } from '@/lib/ownerEdit'
import type { Entry, Locale } from '@/lib/types'
import { useUI } from '@/lib/ui'
import PrismShell from '@/components/PrismShell.vue'
import Sheet from '@/components/Sheet.vue'
import SelectBox from '@/components/SelectBox.vue'
import EntrySummary from '@/components/EntrySummary.vue'
import AccessChoices from '@/components/ownership/AccessChoices.vue'
import GlassMark from '@/components/ownership/GlassMark.vue'
import KeyGate from '@/components/ownership/KeyGate.vue'
import PairDevices from '@/components/ownership/PairDevices.vue'
import RecoveryKey from '@/components/ownership/RecoveryKey.vue'
const PostControl = defineAsyncComponent(() => import('@/components/posts/PostControl.vue'))

type Dialog = 'access' | 'restore' | 'verify' | 'receive' | 'approve' | 'lock' | 'append' | AccessAction
const { t, catalog, props, action, path, locale, month } = useUI(ownership)
const rows = shallowRef<Entry[]>([])
const prepareLocale = (lang: Locale) => loadProfiles(lang,rows.value.map(row => row.input),props.value.catalog.roles)
const selected = ref('')
const observation = ref('')
const groups = computed(() => histories(rows.value))
const group = computed(() => groups.value.find(item => item.id === selected.value) ?? groups.value[0])
const entry = computed(() => group.value?.periods.find(item => item.observation_id === observation.value) ?? group.value?.latest)
const choices = computed(() => groups.value.map(item => item.latest).filter(item => item.access.mode === 'owner'))
const periods = computed(() => Object.fromEntries((group.value?.periods ?? []).map((item, index) =>
    [String(index), month(item.input.effective_month)])))
const periodIndex = computed(() => String(group.value?.periods.findIndex(row => row === entry.value) ?? 0))
const now = ref(0)
const fresh = computed(() => !!entry.value && isFresh(entry.value, now.value))
const activeOwner = computed(() => entry.value?.access.mode === 'owner')
const canAppend = computed(() => !!group.value && group.value.latest.input.effective_month < props.value.currentMonth)
const ready = ref(false)
const busy = ref(false)
const failure = ref('')
const notice = ref('')
const needsRetry = ref(false)
const lockFailed = ref(false)
const dialog = ref<Dialog | null>(null)
const consent = ref(false)
const afterVerify = ref<AccessAction | null>(null)
const initialKey = ref('')
const initialCode = ref('')
const replacement = shallowRef<{ series: string, key: string, label: string } | null>(null)
const backup = ref<HTMLElement>()
const detail = ref<HTMLElement>()
const confirmed = computed(() => dialog.value === 'deletePeriod' || dialog.value === 'deleteHistory' || dialog.value === 'rotate')
const erasing = computed(() => dialog.value === 'deletePeriod' || dialog.value === 'deleteHistory')
const sheetTitle = computed(() => {
    const labels: Record<Dialog, string> = {
        access: t.value.access, restore: t.value.gate, verify: t.value.verify, receive: t.value.newDevice,
        approve: t.value.otherDevice, append: t.value.nextPeriod, lock: t.value.lock, remember: t.value.remember,
        revoke: t.value.revoke, rotate: t.value.rotate, deleteHistory: t.value.deleteHistory, deletePeriod: t.value.deletePeriod,
    }
    return dialog.value ? labels[dialog.value] : ''
})
const note = computed(() => {
    const notes: Partial<Record<Dialog, string>> = {
        remember: t.value.rememberNote, revoke: t.value.revokeNote, rotate: t.value.rotateNote,
        append: canAppend.value ? t.value.append : t.value.sameMonth,
        deleteHistory: t.value.deleteAll, deletePeriod: t.value.deleteOne, lock: t.value.lockNote,
        verify: activeOwner.value ? t.value.fresh : t.value.limited,
    }
    return dialog.value ? notes[dialog.value] : undefined
})

let request: AbortController | null = null
let stopChanges: () => void
let tick: ReturnType<typeof setInterval>
let hiddenAt = 0

function reset() {
    request?.abort()
    request = null
    rows.value = []
    selected.value = observation.value = initialKey.value = initialCode.value = ''
    replacement.value = dialog.value = afterVerify.value = null
    consent.value = busy.value = needsRetry.value = lockFailed.value = false
    notice.value = failure.value = ''
}

function begin() {
    request?.abort()
    request = new AbortController()
    busy.value = true
    failure.value = ''
    needsRetry.value = lockFailed.value = false
    return request.signal
}

function show(next: Dialog | null) {
    failure.value = notice.value = ''
    consent.value = false
    dialog.value = next
    if (next !== 'restore') initialKey.value = ''
    if (next !== 'approve' && next !== 'restore') initialCode.value = ''
    if (next !== 'verify') afterVerify.value = null
}

function periodCount(count: number) {
    const word = count === 1 ? t.value.period : t.value.periods
    return count + ' ' + (locale.value === 'de' ? word : word.toLowerCase())
}

function choose(item: PayHistory, period = item.latest, focus = false) {
    selected.value = item.id
    observation.value = period.observation_id
    if (focus) {
        failure.value = notice.value = ''
        void nextTick(() => {
            detail.value?.focus({ preventScroll: true })
            if (window.matchMedia('(max-width: 850px)').matches) detail.value?.scrollIntoView({ block: 'start' })
        })
    }
}

function update(entries: Entry[], series = selected.value, period = observation.value) {
    now.value = Date.now()
    rows.value = entries
    const next = groups.value.find(item => item.id === series) ?? groups.value[0]
    if (next) choose(next, next.periods.find(item => item.observation_id === period))
    else selected.value = observation.value = ''
    if (replacement.value && !entries.some(item => item.series_id === replacement.value?.series)) replacement.value = null
}

async function list(signal: AbortSignal) {
    const result = await api<{entries: Entry[]}>(locale.value, 'entries', 'GET', {}, true, signal)
    if (signal.aborted) throw new DOMException('Aborted', 'AbortError')
    await loadProfiles(locale.value,result.entries.map(item => item.input),props.value.catalog.roles)
    if (signal.aborted) throw new DOMException('Aborted', 'AbortError')
    return result.entries
}

async function refresh(series = selected.value, period = observation.value) {
    const signal = begin()
    try {
        const entries = await list(signal)
        update(entries, series, period)
        if (initialKey.value && groups.value.length) show('restore')
        else if (initialCode.value && choices.value.length) show('approve')
        return true
    } catch (reason) {
        if (signal.aborted) return false
        rows.value = []
        show(null)
        failure.value = describe(reason, locale.value)
        needsRetry.value = true
        return false
    } finally {
        if (!signal.aborted) { ready.value = true; busy.value = false }
    }
}

function ask(name: AccessAction) {
    if (fresh.value) show(name)
    else {
        show('verify')
        afterVerify.value = name
    }
}

async function restored(item: Entry, paired = false) {
    const verifying = dialog.value === 'verify'
    const target = selected.value
    const snapshot = group.value
    const next = afterVerify.value
    const code = initialCode.value
    show(null)
    notifyOwnerChange()
    if (!await refresh(item.series_id, verifying ? observation.value : item.observation_id)) return
    if (verifying && target !== item.series_id) {
        failure.value = t.value.wrongHistory
    } else if (verifying && snapshot && !unchanged(snapshot, rows.value)) {
        failure.value = t.value.changed
    } else if (verifying) show(next || 'access')
    else if (code && choices.value.length) {
        initialCode.value = code
        show('approve')
    } else if (paired) notice.value = t.value.added
}

async function lock() {
    if (busy.value) return
    reset()
    clearEdit()
    const signal = begin()
    try {
        await api(locale.value, 'lock', 'POST', {}, true, signal)
        if (signal.aborted) return
        notifyOwnerChange('locked')
        notice.value = t.value.locked
    } catch (reason) {
        if (signal.aborted) return
        failure.value = describe(reason, locale.value)
        lockFailed.value = true
    } finally {
        if (!signal.aborted) busy.value = false
    }
}

/** Check the complete, originally selected history again before handing over an edit or erasing it. */
async function act(command: AccessAction | 'correct' | 'append') {
    if (busy.value || !entry.value || !group.value || (confirmed.value && !consent.value)) return
    const current = group.value
    const chosen = entry.value
    const series = current.id
    const signal = begin()
    try {
        const entries = await list(signal)
        update(entries)
        if (!unchanged(current, entries) || !entry.value || series !== entry.value.series_id) {
            show(null)
            failure.value = t.value.changed
            return
        }
        if (command === 'correct' || command === 'append') {
            if (command === 'append' && (!activeOwner.value || !canAppend.value)) return
            stageEdit({ mode: command, entry: command === 'append' ? group.value.latest : entry.value })
            show(null)
            router.visit(path('share'), { onCancel: clearEdit, onError: clearEdit })
            return
        }
        if (!fresh.value) {
            ask(command)
            return
        }
        const url = 'entries/' + series
        let success = ''
        if (command === 'deletePeriod' || command === 'deleteHistory') {
            const single = command === 'deletePeriod'
            const suffix = single ? '/' + chosen.observation_id : ''
            await api(locale.value, url + suffix, 'DELETE',
                single ? { confirm: true, expected_revision: chosen.revision } : { confirm: true }, true, signal)
            success = t.value.removed
        } else {
            const response = await api<{ recovery_key?: string }>(locale.value, url + '/' + command, 'POST', { confirm: true }, true, signal)
            if (signal.aborted) return
            if (command === 'rotate' && response.recovery_key) {
                replacement.value = { series, key: response.recovery_key, label: role(chosen, catalog.value) }
            } else success = command === 'revoke' ? t.value.disconnected : t.value.rememberedDone
        }
        if (signal.aborted) return
        show(null)
        notifyOwnerChange()
        await refresh()
        notice.value = success
        if (command === 'rotate') {
            await nextTick()
            backup.value?.focus()
        }
    } catch (reason) {
        if (signal.aborted) return
        if (reason instanceof Problem && reason.payload.code === 'fresh_proof_required' && command !== 'correct' && command !== 'append') {
            show('verify')
            afterVerify.value = command
            return
        }
        if (reason instanceof Problem && [404, 409].includes(reason.status)) {
            show(null)
            await refresh()
        }
        failure.value = describe(reason, locale.value)
    } finally {
        if (!signal.aborted) busy.value = false
    }
}

function confirm() {
    switch (dialog.value) {
        case 'lock': return lock()
        case 'append': case 'remember': case 'rotate': case 'revoke': case 'deleteHistory': case 'deletePeriod':
            return act(dialog.value)
    }
}

function checkTime() {
    now.value = Date.now()
    if (busy.value || !rows.value.length) return
    const valid = rows.value.filter(item => item.access.expires_at && Date.parse(item.access.expires_at) > now.value)
    if (valid.length !== rows.value.length) {
        update(valid)
        show(null)
        notice.value = t.value.expired
    }
}
function returned(event: PageTransitionEvent) {
    if (event.persisted && !props.value.preview) {
        ready.value = false
        void refresh()
    }
}
function visibility() {
    if (document.hidden) {
        hiddenAt = Date.now()
        return
    }
    checkTime()
    if (ready.value && !busy.value && !dialog.value && rows.value.length && Date.now() - hiddenAt > 1500) void refresh()
}
function incoming() {
    const fragment = consumeOwnerFragment()
    if (fragment?.kind === 'key') {
        initialKey.value = fragment.value
        if (groups.value.length) show('restore')
    } else if (fragment?.kind === 'pair') {
        initialCode.value = fragment.value
        if (choices.value.length) show('approve')
    }
}

onMounted(() => {
    incoming()
    if (props.value.preview) { reset(); return }
    stopChanges = listenOwnerChanges(change => {
        reset()
        ready.value = true
        if (change === 'locked') notice.value = t.value.locked
        else void refresh()
    })
    tick = setInterval(checkTime, 1000)
    window.addEventListener('pagehide', reset)
    window.addEventListener('pageshow', returned)
    window.addEventListener('hashchange', incoming)
    document.addEventListener('visibilitychange', visibility)
    void refresh()
})
onBeforeUnmount(() => {
    stopChanges?.()
    clearInterval(tick)
    window.removeEventListener('pagehide', reset)
    window.removeEventListener('pageshow', returned)
    window.removeEventListener('hashchange', incoming)
    document.removeEventListener('visibilitychange', visibility)
    reset()
})
</script>

<template>
    <PrismShell active="manage" :locale-pending="busy" :prepare-locale :title="t.title">
        <div class="manage-head" :class="{ 'has-history': group }">
            <div class="wrap manage-width">
                <div class="manage-lead">
                    <div class="overline row"><ShieldCheck :size="16" />{{ t.private }}</div>
                    <h1>{{ t.title }}</h1>
                    <template v-if="props.preview">
                        <p>{{ t.localNote }}</p>
                        <a :href="action('manage')" class="btn primary">{{ t.local }} <ArrowRight :size="18" /></a>
                    </template>
                    <template v-else-if="!group">
                        <p>{{ t.intro }}</p>
                        <p v-if="!ready || busy" role="status" class="sub">{{ t.loading }}</p>
                        <template v-else>
                            <p v-if="initialCode" class="sub">{{ t.pairMissing }}</p>
                            <KeyGate :key="initialKey ? 'link' : 'manual'" :initial="initialKey" @restored="restored" />
                        </template>
                    </template>
                </div>
                <div v-if="group" class="account-actions">
                    <button class="btn outline" type="button" :disabled="busy" aria-haspopup="dialog" @click="show('restore')"><KeyRound :size="17" />{{ t.gate }}</button>
                    <button class="btn solid" type="button" :disabled="busy" aria-haspopup="dialog" @click="show('lock')"><LockKeyhole :size="17" />{{ t.lock }}</button>
                </div>
                <GlassMark v-else />
            </div>
        </div>
        <div v-if="!props.preview" class="wrap manage-width private-area">
            <div v-if="failure && !dialog" class="flagline error" role="alert">
                {{ failure }}
                <button v-if="needsRetry || lockFailed" type="button" class="text-action" @click="lockFailed ? lock() : refresh()">{{ t.retry }}</button>
            </div>
            <p v-if="notice" role="status" class="flagline"><Check :size="16" />{{ notice }}</p>
            <div v-if="replacement" class="backup">
                <h2 tabindex="-1" ref="backup">{{ t.backup }} · {{ replacement.label }}</h2>
                <RecoveryKey :key="replacement.series" :secret="replacement.key" :series="replacement.series" readonly @acknowledged="replacement = null" />
            </div>
            <div v-if="group && entry" class="library">
                <aside>
                    <div class="between"><h2>{{ t.histories }}</h2><span class="total number">{{ groups.length }}</span></div>
                    <ul class="groups">
                        <li v-for="(item, idx) in groups" :key="item.id">
                            <button type="button" :aria-pressed="item.id === group.id" :disabled="busy" @click="choose(item, item.latest, true)">
                                <span>
                                    <strong>{{ idx + 1 }}. {{ role(item.latest, catalog) }}</strong>
                                    <span>{{ place(item.latest, catalog) }}</span>
                                    <small>{{ month(item.latest.input.effective_month) }} · {{ periodCount(item.periods.length) }}</small>
                                </span>
                                <ChevronRight :size="18" />
                            </button>
                        </li>
                    </ul>
                    <div class="tools">
                        <button v-if="activeOwner" class="text-action" type="button" :disabled="busy" aria-haspopup="dialog" @click="show('approve')">
                            <MonitorSmartphone />{{ t.otherDevice }}
                        </button>
                        <button class="text-action" type="button" :disabled="busy" aria-haspopup="dialog" @click="show('receive')">
                            <KeyRound />{{ t.newDevice }}
                        </button>
                    </div>
                </aside>
                <article :aria-busy="busy">
                    <div class="between view-head">
                        <div>
                            <h2 ref="detail" tabindex="-1">{{ role(entry, catalog) }}</h2>
                            <p class="sub">{{ place(entry, catalog) }} · {{ month(entry.input.effective_month) }}</p>
                        </div>
                        <button type="button" class="btn outline small" :disabled="busy" aria-haspopup="dialog" @click="show('access')">
                            <ShieldCheck :size="16" />{{ t.access }}
                        </button>
                    </div>
                    <div class="access-line">
                        <span v-if="!activeOwner" class="temp">{{ t.temporary }}</span>
                        <span v-if="entry.access.expires_at" class="row"><Clock3 :size="15" />{{ t.until }} {{ accessTime(entry.access.expires_at,locale) }}</span>
                        <span v-if="entry.access.remembered_until">{{ t.remembered }} {{ accessTime(entry.access.remembered_until,locale,true) }}</span>
                    </div>
                    <div v-if="!activeOwner" class="limited">
                        <p class="sub">{{ t.limited }}</p>
                        <button class="text-action" type="button" :disabled="busy" aria-haspopup="dialog" @click="show('verify')">{{ t.verify }}</button>
                    </div>
                    <div v-if="group.periods.length > 1" class="period-control">
                        <h3>{{ t.periods }}</h3>
                        <div v-if="group.periods.length <= 4" class="timeline">
                            <button v-for="(period, i) in group.periods" :key="period.observation_id" :disabled="busy"
                                :aria-pressed="period === entry" type="button" @click="choose(group, period)">
                                <span v-if="!i" class="sr-only">{{ t.newest }} · </span>{{ month(period.input.effective_month) }}
                            </button>
                        </div>
                        <SelectBox v-else :model-value="periodIndex" :options="periods" :label="t.period" kind="period" :disabled="busy"
                            @update:model-value="value => choose(group, group.periods[Number(value)])" />
                    </div>
                    <div class="change-line">
                        <button type="button" class="btn solid" :disabled="busy" @click="act('correct')"><Pencil :size="16" />{{ t.edit }}</button>
                        <button v-if="activeOwner" type="button" class="btn outline" :disabled="busy" aria-haspopup="dialog" @click="show('append')"><CalendarPlus :size="17" />{{ t.nextPeriod }}</button>
                    </div>
                    <PostControl v-if="activeOwner && entry === group.latest && !replacement" :entry :disabled="busy" />
                    <EntrySummary :key="entry.observation_id + '-' + entry.revision" :entry :allow-export="activeOwner" />
                    <div v-if="activeOwner" class="delete-link">
                        <button type="button" class="text-action" :disabled="busy" aria-haspopup="dialog" @click="ask(group.periods.length === 1 ? 'deleteHistory' : 'deletePeriod')">
                            <Trash2 />{{ group.periods.length === 1 ? t.deleteHistory : t.deletePeriod }}
                        </button>
                    </div>
                </article>
            </div>
            <div v-else-if="ready" class="help-grid">
                <section>
                    <MonitorSmartphone :size="24" />
                    <div>
                        <h2>{{ t.connected }}</h2>
                        <p class="sub">{{ t.connectedText }}</p>
                        <button class="text-action" :disabled="busy" type="button" aria-haspopup="dialog" @click="show('receive')">{{ t.newDevice }}<ArrowRight /></button>
                    </div>
                </section>
                <section>
                    <CircleHelp :size="24" />
                    <div>
                        <h2>{{ t.lost }}</h2>
                        <p class="sub">{{ t.lostText }}</p>
                        <a class="text-action" :href="path('feedback') + '#privacy'">{{ t.privacy }}<ArrowRight /></a>
                    </div>
                </section>
            </div>
        </div>
        <Sheet :open="!!dialog" :title="sheetTitle" :description="note" :compact="dialog !== 'access' && dialog !== 'receive'"
            @update:open="visible => { if (!visible && !busy) show(null) }">
            <AccessChoices v-if="dialog === 'access' && entry && group" :entry :fresh :count="group.periods.length"
                @action="ask" @pair="show('approve')" @verify="show('verify')" />
            <KeyGate v-else-if="dialog === 'restore' || dialog === 'verify'" :initial="initialKey" :verify="dialog === 'verify'" @restored="restored" />
            <PairDevices v-else-if="dialog === 'receive' || dialog === 'approve'" :receive="dialog === 'receive'"
                :choices :selected :initial-code="initialCode" @close="show(null)" @connected="item => restored(item, true)" />
            <div v-else-if="dialog" class="stack confirmation">
                <div v-if="entry && group && dialog !== 'lock'" class="target">
                    <h3>{{ role(dialog === 'append' ? group.latest : entry, catalog) }}</h3>
                    <p v-if="dialog === 'deletePeriod'" class="sub">{{ place(entry,catalog) }} · {{ month(entry.input.effective_month) }}</p>
                    <p v-else class="sub">
                        {{ group.periods.length === 1 ? t.period : t.periods }} · {{ month(group.periods.at(-1)!.input.effective_month) }}
                        <template v-if="group.periods.length > 1"> – {{ month(group.latest.input.effective_month) }} ({{ group.periods.length }})</template>
                    </p>
                </div>
                <label v-if="confirmed" class="tick"><input v-model="consent" type="checkbox" :disabled="busy" />{{ t.confirm }}</label>
                <p v-if="failure" class="field-error" role="alert">{{ failure }}</p>
                <div class="between confirmation-actions">
                    <a v-if="dialog === 'append'" class="text-action" :href="action('share')">{{ t.separate }}</a>
                    <button v-else type="button" class="text-action" :disabled="busy" @click="show(null)">{{ t.cancel }}</button>
                    <button v-if="dialog !== 'append' || canAppend" type="button" class="btn" :class="erasing ? 'danger' : 'primary'"
                        :disabled="busy || (confirmed && !consent)" @click="confirm">{{ busy ? t.busy : dialog === 'append' ? t.next : sheetTitle }}</button>
                    <button v-else type="button" class="btn outline" @click="show(null)">{{ t.close }}</button>
                </div>
            </div>
        </Sheet>
    </PrismShell>
</template>

<style scoped>
.manage-width { max-width: 1090px; }
.manage-head { background: var(--air); border-bottom: 1px solid var(--edge); }
.manage-head > .wrap { display: grid; grid-template-columns: minmax(0, 1fr) minmax(280px, 42%); align-items: center; gap: clamp(24px, 7vw, 103px); padding-block: clamp(42px, 5vw, 72px); }
.manage-lead { min-width: 0; }
.manage-lead .overline { gap: 7px; margin-bottom: 9px; }
.manage-lead > p { max-width: 53ch; color: var(--copy); font-size: 16px; line-height: 1.7; margin-block: 15px 26px; }
.manage-head .glass { justify-self: center; }
.manage-head.has-history .wrap { grid-template-columns: 1fr auto; padding-block: 34px 38px; gap: 18px; }
.account-actions, .change-line, .confirmation-actions, .view-head, .access-line { display: flex; align-items: center; flex-wrap: wrap; gap: 12px; }
.private-area { padding-block: 40px clamp(55px, 6vw, 90px); }
.help-grid { display: grid; grid-template-columns: repeat(2, minmax(0,1fr)); gap: clamp(26px, 4vw, 52px); }
.help-grid section { display: flex; align-items: flex-start; gap: 16px; }
.help-grid section + section { border-left: 1px solid var(--edge); padding-left: clamp(26px, 4vw, 52px); }
.help-grid section > svg { color: var(--violet); margin-top: 1px; }
.help-grid h2 { font-size: clamp(19px, 1.8vw, 22px); }
.help-grid p { margin: 9px 0 11px; max-width: 48ch; }
.help-grid .text-action { text-align: left; }
.flagline { display: flex; align-items: center; flex-wrap: wrap; gap: 10px; padding: 14px 18px; font-size: 14px; color: var(--green); background: color-mix(in srgb, currentColor 6%, var(--paper)); border-radius: 13px; margin-bottom: 22px; }
.flagline.error { color: var(--warning); }
.backup { max-width: 685px; padding-bottom: 40px; }
.backup h2 { margin-bottom: 14px; }
.library { display: grid; grid-template-columns: minmax(245px, 29%) minmax(0, 1fr); align-items: start; gap: clamp(30px, 4vw, 57px); }
.library aside { display: grid; gap: 17px; min-width: 0; }
.library aside h2 { font-size: 19px; }
.total { font-size: 13px; font-weight: 720; text-align: center; min-width: 26px; padding: 3px 8px; border-radius: 16px; color: var(--violet); background: var(--tint); }
.groups { display: grid; gap: 9px; }
.groups button { display: flex; align-items: center; justify-content: space-between; gap: 13px; width: 100%; text-align: left; padding: 16px; border: 1px solid var(--edge); border-radius: 17px; }
.groups button > span { display: grid; gap: 4px; min-width: 0; }
.groups strong { font-size: 15px; line-height: 1.4; overflow-wrap: anywhere; }
.groups button > span > span, .groups small { color: var(--muted); font-size: 13px; }
.groups svg { color: var(--muted); }
.groups button:hover { border-color: var(--active); }
.groups button[aria-pressed=true] { border-color: var(--handle); box-shadow: inset 0 0 0 1px var(--handle); background: var(--air); }
.groups button[aria-pressed=true] strong, .groups button[aria-pressed=true] svg { color: var(--violet); }
.tools { display: grid; gap: 3px; justify-items: start; }
.tools button { text-align: left; min-height: 37px; }
.library article { border-inline-start: 1px solid var(--edge); padding-inline-start: clamp(25px, 4vw, 50px); min-width: 0; }
.view-head h2 { font-size: clamp(23px, 2.3vw, 29px); }
.view-head .sub { margin-top: 5px; }
.access-line { color: var(--muted); font-size: 13px; gap: 8px 18px; margin-top: 9px; }
.access-line .row { gap: 6px; }
.temp { color: var(--gold); font-weight: 700; }
.limited { margin-top: 17px; padding: 15px; border-radius: 13px; background: var(--wash); }
.limited button { margin-top: 5px; }
.period-control { margin-top: 23px; display: flex; align-items: center; flex-wrap: wrap; gap: 12px 19px; }
.period-control h3 { font-size: 14px; font-weight: 675; }
.period-control :deep(.select-box) { flex: 1; min-width: 142px; max-width: 260px; }
.timeline { display: flex; flex-wrap: wrap; gap: 6px; }
.timeline button { min-height: 38px; padding-inline: 13px; border-radius: 50px; border: 1px solid var(--line); font-size: 13px; color: var(--copy); font-weight: 625; }
.timeline button[aria-pressed=true] { background: var(--tint); border-color: var(--handle); color: var(--violet); }
.timeline button:hover { border-color: var(--active); }
.change-line { margin: 24px 0 28px; }
.post-control { margin-bottom: 24px; }
.delete-link { margin-top: 22px; border-top: 1px solid var(--edge); padding-top: 14px; }
.delete-link button { color: var(--warning); }
.target { padding: 16px; background: var(--wash); border-radius: 16px; }
.target p { margin-top: 5px; }
.confirmation-actions .btn { max-width: 100%; }
@media (max-width: 850px) {
    .manage-head > .wrap { grid-template-columns: minmax(0,1fr) minmax(220px,32%); gap: 22px; }
    .manage-head.has-history .wrap { grid-template-columns: minmax(0, 1fr); }
    .library { grid-template-columns: minmax(0,1fr); }
    .groups { grid-template-columns: repeat(auto-fit, minmax(min(100%,215px),1fr)); }
    .groups button { height: 100%; }
    .tools { display: flex; flex-wrap: wrap; gap: 4px 21px; }
    .library article { border-left: 0; border-top: 1px solid var(--edge); padding: 27px 0 0; }
}
@media (max-width: 680px) {
    .manage-head > .wrap { position: relative; display: block; padding-block: 31px 35px; }
    .manage-head h1, .manage-head .overline { max-width: calc(100% - 100px); }
    .manage-head.has-history h1 { max-width: 100%; }
    .manage-head .glass { width: 98px; position: absolute; top: 29px; right: 0; }
    .manage-lead > p { font-size: 15px; margin-bottom: 20px; }
    .account-actions { margin-top: 17px; }
    .private-area { padding-block: 29px 49px; }
    .help-grid { grid-template-columns: minmax(0,1fr); }
    .help-grid section + section { border-left: none; padding-left: 0; border-top: 1px solid var(--edge); padding-top: 26px; }
    .manage-head.has-history .wrap { padding-block: 25px; }
    .change-line, .account-actions { gap: 9px; }
    .change-line .btn, .account-actions .btn { min-height: 43px; padding-inline: 14px; font-size: 14px; max-width: 100%; }
}
@media (max-width: 480px) {
    .groups:has(li + li) { grid-auto-flow: column; grid-template-columns: none; grid-auto-columns: min(81vw, 285px); overflow-x: auto; margin: -5px; padding: 5px; scroll-snap-type: x proximity; }
    .groups li { scroll-snap-align: center; }
    .groups button { padding: 13px 15px; }
    .library aside { gap: 14px; }
    .tools { display: grid; gap: 0; }
    .tools button { min-height: 40px; }
    .library { gap: 19px; }
    .change-line button, .account-actions button { flex: 1 1 auto; }
    .manage-lead .overline { font-size: 10px; }
}
@media (max-width: 360px) {
    .manage-head .glass { display: none; }
    .manage-head h1, .manage-head .overline { max-width: 100%; }
}
@media print { .manage-head, .private-area { display: none; } }
</style>
