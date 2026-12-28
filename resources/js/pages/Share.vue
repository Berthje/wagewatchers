<script setup lang="ts">
import { computed, defineAsyncComponent, ref } from 'vue'
import { ArrowLeft, ArrowRight, ArrowUpRight, Check, ChevronDown, ChevronRight, CircleCheck, FileClock, Gift, KeyRound, LockKeyhole, MapPin, Pencil, ShieldCheck, Timer, TriangleAlert, UsersRound } from '@lucide/vue'
import { asQuery } from '@/lib/ui'
import { loadProfiles } from '@/lib/directory'
import type { Filters, Locale } from '@/lib/types'
import { useContribution } from '@/lib/useContribution'
import { decimal, netReceipt } from '@/lib/entry'
import PrismShell from '@/components/PrismShell.vue'
import Sheet from '@/components/Sheet.vue'
import PayStep from '@/components/form/PayStep.vue'
import WorkStep from '@/components/form/WorkStep.vue'
import RecoveryKey from '@/components/ownership/RecoveryKey.vue'
import '../../css/share.css'

// The two optional sheets have no initial content. Load their controls only on request.
const EntrySummary = defineAsyncComponent(() => import('@/components/EntrySummary.vue'))
const Peers = defineAsyncComponent(() => import('@/components/form/Peers.vue'))
const Benefits = defineAsyncComponent(() => import('@/components/form/Benefits.vue'))
const Context = defineAsyncComponent(() => import('@/components/form/Context.vue'))
const PostControl = defineAsyncComponent(() => import('@/components/posts/PostControl.vue'))

const page = defineProps<{ filters: Filters, compare: boolean, targeted: boolean }>()
const {
    t, props, path, action, catalog, money, month, currency, input, preview, result, secret, edit, correcting, reviewYear, step, offer,
    busy, adult, consent, warningsConfirmed, error, errors, trap, interrupted, stopped, sheet, sheetInput, saved,
    autosave, saving, leaveFor, locked, confirmed, title, move, next, calculate, openSheet, closeSheet, send,
    saveDraft, discardDraft, resume, leave,
} = useContribution(page)

const marketPending = ref(false)
const prepareLocale = (locale: Locale) => loadProfiles(locale,[input.value,...(saved.value ? [saved.value] : [])],props.value.catalog.roles)
const workQuery = computed(() => asQuery({country:input.value.country,track:input.value.track}))
const steps = computed(() => [t.value.job,t.value.pay,t.value.review])
const headline = computed(() => [
    t.value.workHeadline, t.value.payHeadline, offer.value ? t.value.finish : t.value.ready, t.value.complete,
][step.value])
const actionName = computed(() => interrupted.value ? t.value.retry : correcting.value ? t.value.correct : edit.value ? t.value.append : t.value.share)
const job = computed(() => input.value.raw_title?.trim()
    ? input.value.raw_title.trim() : catalog.value.roles[input.value.role || '']?.label)
const region = computed(() => {
    const places = catalog.value.countries[input.value.country]
    return [places.regions[input.value.region || ''],places.label].filter(Boolean).join(' · ')
})
const net = computed(() => netReceipt(input.value,currency.value))
const summary = computed(() => {
    const d = input.value
    if (d.track === 'employee') {
        return [
            d.gross && decimal(d.gross,currency.value) ? [catalog.value.basis.gross + ' · ' + catalog.value.period[d.period || 'month'], money(decimal(d.gross,currency.value),2)] : null,
            net.value && net.value > 0 ? [catalog.value.metrics.net_month, money(net.value,2)] : null,
        ].filter((line): line is string[] => line !== null)
    }
    const metric = d.track === 'student' ? (d.basis === 'net' ? 'student_net_hour' : 'student_gross_hour') :
        d.track === 'stipend_fellowship' ? (d.basis === 'net' ? 'award_month' : d.basis === 'paid' ? 'award_paid_month' : 'award_gross_month') :
        d.track === 'regulated_fee' ? (d.rate_unit === 'case' ? 'fee_case' : d.rate_unit === 'hour' ? 'fee_hour' : 'retainer_month') :
        d.rate_unit === 'hour' ? 'hour_rate' : 'day_rate'
    const label = catalog.value.metrics[metric]
    const raw = d.award || d.rate
    return [
        raw ? [label, money(decimal(raw,currency.value),2)] : null,
        d.turnover ? [catalog.value.metrics.annual_revenue,money(decimal(d.turnover,currency.value),2)] : null,
    ].filter((line): line is string[] => line !== null)
})
</script>
<template>
    <PrismShell :title :market="filters" :locale-pending="marketPending || busy" :prepare-locale :active="compare ? 'compare' : 'share'">
        <div class="contribution">
            <div v-if="stopped" class="wrap stopped">
                <h1>{{ t.stopped }}</h1>
                <a class="btn primary" :href="action('manage')">{{ t.entries }}<ArrowRight :size="17" /></a>
            </div>
            <div v-else class="wrap form-frame" :class="{ 'has-comparison': step === 2, 'has-result': step === 3 }">
                <div class="form-header">
                    <div class="between">
                        <h1>{{ title }}</h1>
                        <span class="privacy-chip"><LockKeyhole :size="15" />{{ step === 3 || edit ? t.anonymous : t.privateOnly }}</span>
                    </div>
                    <ol v-if="step !== 3" class="form-steps">
                        <li v-for="(label,i) in steps" :key="i" :class="{ visited: i <= step }">
                            <button type="button" :disabled="i >= step || locked" :aria-current="i === step ? 'step':undefined" @click="move(i)">
                                <span><Check v-if="i < step" :size="16" /><template v-else>{{ i+1 }}</template></span>{{ label }}
                            </button>
                        </li>
                    </ol>
                </div>

                <div class="form-card">
                    <header class="form-title">
                        <h2 id="form-step" tabindex="-1">
                            <CircleCheck v-if="step === 3" :size="26" />{{ headline }}
                        </h2>
                        <p v-if="edit && step < 3" class="sub">{{ correcting ? t.replace : t.timeline }}</p>
                        <p v-else-if="step === 0" class="sub">{{ targeted && (filters.role || filters.region || filters.experience) ? t.prefill : t.promise }}</p>
                        <p v-else-if="step === 1" class="sub">{{ t.explain }}</p>
                        <p v-else-if="step === 3" class="sub">{{ t.completeCopy }}</p>
                        <div v-if="step === 0 && saved && !autosave" class="resume">
                            <button type="button" class="text-action" @click="resume"><FileClock />{{ t.resume }}</button>
                            <button type="button" class="text-action" @click="discardDraft">{{ t.forget }}</button>
                        </div>
                    </header>
                    <div v-if="error && !sheet" class="form-error" tabindex="-1" role="alert">
                        {{ error }}
                        <ul v-if="step === 2 && Object.keys(errors).length"><li v-for="(v,k) in errors" :key="k">{{ v }}</li></ul>
                    </div>
                    <p v-if="reviewYear && step < 3 && input.track === 'employee'" class="form-warning mb-4" role="status">{{ t.reviewYear }}</p>
                    <form v-if="step < 2" autocomplete="off" novalidate @submit.prevent="!marketPending && next()">
                        <fieldset :disabled="busy" class="min-w-0">
                            <WorkStep v-if="step === 0" v-model="input" v-model:pending="marketPending" :errors />
                            <PayStep v-else v-model="input" :errors />
                        </fieldset>
                        <div class="form-actions">
                            <button v-if="step > 0" class="text-action" type="button" :disabled="busy" @click="move(step-1)">
                                <ArrowLeft />{{ t.back }}
                            </button>
                            <button type="submit" class="btn primary large ml-auto" :disabled="busy || marketPending">
                                {{ busy ? t.working : step === 0 ? t.next : t.check }}<ArrowRight :size="18" />
                            </button>
                        </div>
                    </form>

                    <div v-else-if="step === 2 && preview" class="stack">
                        <div class="job-review">
                            <div>
                                <h3>{{ job }}</h3>
                                <p>{{ catalog.tracks[input.track] }} · {{ region }}</p>
                                <p>{{ catalog.experience_years['y'+input.experience_years] || catalog.experience[input.experience || ''] }} · {{ month(input.effective_month) }}</p>
                            </div>
                            <button type="button" class="text-action" :disabled="locked" @click="move(0)"><Pencil />{{ t.fix }}</button>
                        </div>
                        <details class="review-lines" open>
                            <summary>{{ t.detailsTitle }} <ChevronDown :size="17" /></summary>
                            <EntrySummary :entry="preview" compact />
                            <button type="button" class="text-action mt-4" :disabled="locked" @click="move(1)"><Pencil />{{ t.pay }}</button>
                        </details>
                        <div class="optional-tools">
                            <p class="form-kicker">{{ t.optional }}</p>
                            <button v-if="input.track === 'employee'" type="button" :disabled="locked" aria-haspopup="dialog" @click="openSheet('benefits')">
                                <span class="optional-icon"><Gift :size="19" /></span>
                                <span>{{ t.extras }} <small v-if="Object.keys(input.benefits).length">({{ Object.keys(input.benefits).length }})</small></span>
                                <ChevronRight :size="17" />
                            </button>
                            <button type="button" :disabled="locked" aria-haspopup="dialog" @click="openSheet('context')">
                                <span class="optional-icon"><MapPin :size="19" /></span>
                                <span>{{ t.details }}<small>{{ t.more }}</small></span>
                                <ChevronRight :size="17" />
                            </button>
                        </div>
                        <div v-if="preview.warnings.length" class="form-warning">
                            <strong class="row"><TriangleAlert :size="18" />{{ t.checkBefore }}</strong>
                            <ul><li v-for="w in preview.warnings" :key="w">{{ catalog.warnings[w] }}</li></ul>
                            <label v-if="offer && !props.preview" class="tick"><input v-model="warningsConfirmed" type="checkbox" :disabled="locked"/>{{ t.confirm }}</label>
                        </div>
                        <div v-if="props.preview" class="info-note">
                            <p>{{ t.demo }}</p>
                            <a class="text-action mt-2" :href="action('share') + workQuery">{{ t.demoButton }}<ArrowUpRight /></a>
                        </div>
                        <form v-else-if="offer" class="share-consent" @submit.prevent="send">
                            <div class="website" aria-hidden="true"><label>Website<input v-model="trap" type="text" name="website" autocomplete="off" tabindex="-1" /></label></div>
                            <template v-if="!correcting">
                                <label class="tick"><input v-model="adult" type="checkbox" :disabled="locked" />{{ t.agree }}</label>
                                <label class="tick"><input v-model="consent" type="checkbox" :disabled="locked" />{{ t.consent }}</label>
                                <a :href="path('method') + '#privacy'" class="text-action" target="_blank" rel="noopener">{{ t.terms }}<ArrowUpRight /></a>
                            </template>
                            <div class="form-actions">
                                <button type="button" class="text-action" :disabled="locked" @click="move(1)"><ArrowLeft />{{ t.back }}</button>
                                <button type="submit" class="btn primary large" :disabled="!confirmed || busy || saving">{{ busy ? t.working : actionName }}
                                    <ArrowRight :size="19" /></button>
                            </div>
                        </form>
                        <div v-else class="form-actions">
                            <button type="button" class="text-action" @click="move(1)"><ArrowLeft />{{ t.back }}</button>
                            <button type="button" class="btn primary" @click="offer = true">{{ t.enter }} <ArrowRight :size="18" /></button>
                        </div>
                    </div>

                    <div v-else-if="result" class="stack">
                        <RecoveryKey v-if="secret" :secret :series="result.series_id" @acknowledged="secret = ''" />
                        <PostControl v-else-if="!props.preview && result.access.mode === 'owner'" :entry="result" />
                        <EntrySummary :entry="result" :allow-export="result.access.mode === 'owner'" />
                        <div v-if="!secret" class="form-actions">
                            <a class="text-action" :href="path('explore') + workQuery">{{ t.explore }}</a>
                            <a class="btn solid" :href="action('manage')"><KeyRound :size="17" />{{ t.entries }}</a>
                        </div>
                    </div>
                </div>
                <aside v-if="step !== 3" class="form-aside">
                    <Peers v-if="step === 2 && preview" :preview :base="targeted ? filters : null" />
                    <div v-else class="glass-summary">
                        <img src="/prism.webp" width="57" height="42" alt="" />
                        <h3>{{ job || catalog.tracks[input.track] }}</h3>
                        <p v-if="job">{{ catalog.tracks[input.track] }}</p>
                        <p class="row"><MapPin :size="16" />{{ region }}</p>
                        <p v-if="input.experience" class="row"><Timer :size="16" />{{ catalog.experience[input.experience] }}</p>
                        <div v-if="step === 1 && summary.length" class="summary-numbers">
                            <div v-for="[key, value] in summary" :key="key"><span>{{ key }}</span><strong class="num">{{ value }}</strong></div>
                        </div>
                    </div>
                    <div v-if="!edit" class="aside-note">
                        <div class="aside-icon"><KeyRound :size="18" /></div>
                        <div><h3>{{ t.anonymous }}</h3><p class="sub">{{ t.stored }}</p></div>
                    </div>
                    <div v-if="!edit && !props.preview && !interrupted && (!saved || autosave)" class="aside-note draft-row">
                        <div class="aside-icon"><FileClock :size="18" /></div>
                        <div>
                            <button v-if="!autosave" type="button" class="text-action" :disabled="saving || busy" @click="saveDraft">{{ saving ? t.saving : t.save }}</button>
                            <h3 v-else class="row"><Check :size="16" />{{ saving ? t.saving : t.saved }}</h3>
                            <p class="sub">{{ t.saveHint }}</p>
                            <button v-if="autosave" class="text-action" type="button" :disabled="saving || busy" @click="discardDraft">{{ t.forget }}</button>
                        </div>
                    </div>
                </aside>
            </div>
        </div>
        <Sheet :open="!!sheet" :title="sheet === 'benefits' ? t.extras : t.details"
            :description="sheet === 'benefits' ? t.extrasHelp : t.more" @update:open="state => { if (!state) closeSheet() }">
            <p v-if="error && sheet" role="alert" class="form-error">{{ error }}</p>
            <template v-if="sheetInput">
                <Benefits v-if="sheet === 'benefits'" v-model="sheetInput" :errors />
                <Context v-else v-model="sheetInput" :errors />
            </template>
            <template #footer>
                <button type="button" class="text-action" :disabled="busy" @click="closeSheet">{{ t.cancel }}</button>
                <button type="button" class="btn primary" :disabled="busy" @click="calculate">{{ busy ? t.working : t.apply }}<Check :size="18" /></button>
            </template>
        </Sheet>
        <Sheet compact :open="!!leaveFor" :title="t.sure" @update:open="open => { if (!open) leaveFor = '' }">
            <div class="between">
                <button type="button" class="btn outline" @click="leaveFor = ''">{{ t.cancel }}</button>
                <button type="button" class="btn solid" @click="leave">{{ t.next }}</button>
            </div>
        </Sheet>
    </PrismShell>
</template>
