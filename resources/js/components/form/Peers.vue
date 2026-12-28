<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { ArrowDownRight, ArrowUpRight, RefreshCw, ShieldCheck } from '@lucide/vue'
import { api, describe } from '@/lib/api'
import { useUI } from '@/lib/ui'
import { comparisonFor, position } from '@/lib/entry'
import { choices, facets, unit } from '@/lib/filters'
import type { Filters, Preview, Report } from '@/lib/types'
import { explore } from '@/copy/explore'
import SelectBox from '../SelectBox.vue'

const p = defineProps<{ preview: Preview, base: Filters | null }>()
const { t, money, locale, catalog, props } = useUI({
    ...explore,
    vs: ['Your comparison', 'Jouw vergelijking', 'Votre comparaison', 'Dein Vergleich'],
    yours: ['Your pay', 'Jouw bedrag', 'Votre montant', 'Dein Betrag'],
    diff: ['from the median', 'van de mediaan', 'par rapport à la médiane', 'vom Median'],
    range: ['Your band', 'Jouw groep', 'Votre tranche', 'Dein Bereich'],
    available: ['Pay measures with figures you supplied', 'Maatstaven met jouw gegevens', 'Indicateurs renseignés', 'Angaben mit deinen Werten'],
    approx: ['Position uses rounded percentiles. No precise rank is inferred.', 'Positie op basis van afgeronde percentielen, zonder exacte rang.', 'Position selon les percentiles arrondis, sans rang exact.', 'Position anhand gerundeter Perzentile ohne genaue Platzierung.'],
    first: ['Try the whole country', 'Bekijk het hele land', 'Essayer tout le pays', 'Ganzes Land ansehen'],
    privateOnly: ['Private comparison', 'Privévergelijking', 'Comparaison privée', 'Privater Vergleich'],
    try: ['Retry', 'Opnieuw', 'Réessayer', 'Erneut versuchen'],
    mismatch: ['Selected benchmark. Your answers may differ from this group.', 'Gekozen referentie. Je antwoorden kunnen afwijken van deze groep.', 'Référence choisie. Vos réponses peuvent différer de ce groupe.', 'Ausgewählte Referenz. Deine Angaben können abweichen.'],
    back: ['Original group', 'Oorspronkelijke groep', 'Groupe initial', 'Ursprüngliche Gruppe'],
})
const report = ref<Report>()
const scope = ref<Filters>(comparisonFor(p.preview,p.base))
const metrics = computed(() => Object.fromEntries(Object.keys(p.preview.metrics).map(k => [k,catalog.value.metrics[k]])))
const mine = computed(() => Number(p.preview.metrics[scope.value.metric]))
const others = computed(() => report.value?.p50 || 0)
const difference = computed(() => mine.value - others.value)
const diffPercent = computed(() => new Intl.NumberFormat(locale.value,{style:'percent',maximumFractionDigits:1,signDisplay:'exceptZero'})
    .format(difference.value / others.value))
const available = computed(() => Boolean(report.value?.available && others.value && mine.value))
const digits = computed(() => unit(scope.value.metric) === 'hour' ? 2 : 0)
const hasFacets = computed(() => facets.some(k => scope.value[k]))
const label = (f: Filters) => [catalog.value.countries[f.country].label,catalog.value.tracks[f.track],
    ...facets.filter(k => f[k]).map(k => choices(catalog.value,f,k)[f[k]!])].join(' · ')
const error = ref('')
const loading = ref(false)
const custom = ref(false)
let ctrl: AbortController | null = null
async function refresh(filters: Filters, switched = false) {
    ctrl?.abort()
    ctrl = new AbortController()
    const signal = ctrl.signal
    loading.value = true
    error.value = ''
    report.value = undefined
    custom.value = switched
    scope.value = filters
    try {
        const result = await api<Report>(locale.value,'peers','POST', filters, true, signal)
        if (!signal.aborted) report.value = result
    } catch (e) { if (!signal.aborted) error.value = describe(e,locale.value) }
    finally { if (!signal.aborted) loading.value = false }
}
function original() { void refresh(comparisonFor(p.preview,p.base)) }
watch(() => p.preview, original, { immediate:true })
onBeforeUnmount(() => ctrl?.abort())
</script>

<template>
    <section class="peers" :aria-busy="loading">
        <h3 class="row"><ShieldCheck :size="18" />{{ t.vs }}</h3>
        <p>{{ label(scope) }}</p>
        <SelectBox v-if="Object.keys(metrics).length > 1" :model-value="scope.metric" :options="metrics" :label="t.available"
            @update:model-value="key => key && refresh({...scope,metric:key},custom)" />
        <b v-else class="metric">{{ catalog.metrics[scope.metric] }}</b>
        <p v-if="loading" role="status">{{ t.updating }}</p>
        <div v-else-if="error">
            <p class="field-error" role="alert">{{ error }}</p>
            <button type="button" class="text-action" @click="refresh(scope,custom)"><RefreshCw />{{ t.try }}</button>
        </div>
        <div v-else-if="report" class="result" aria-live="polite">
            <div class="compares">
                <div><small>{{ t.yours }}</small><strong class="num">{{ money(mine,2) }}</strong></div>
                <div><small>{{ t.median }}</small><strong class="num">{{ money(report.p50,digits) }}</strong></div>
            </div>
            <template v-if="available">
                <p class="difference">
                    <component v-if="difference !== 0" :is="difference > 0 ? ArrowUpRight : ArrowDownRight" :size="16" />
                    {{ diffPercent }} {{ t.diff }}
                </p>
                <div class="between"><span>{{ t.range }}</span><b class="num">{{ position(mine,report) }}</b></div>
                <div v-if="report.p25 !== null" class="between"><span>{{ t.middle }}</span><b class="num">{{ money(report.p25,digits) }} – {{ money(report.p75,digits) }}</b></div>
                <p class="evidence-copy">{{ report.sample }} {{ t.packages }} · {{ scope.include_outliers ? t.inclusive : t.normal }}</p>
                <p>{{ t.approx }}</p>
            </template>
            <template v-else>
                <p>{{ t.protected }}. {{ t.private }}</p>
                <template v-if="report.alternatives.length">
                    <strong>{{ t.wider }}</strong>
                    <button v-for="alternative of report.alternatives" :key="label(alternative)" type="button"
                        class="try-group" @click="refresh(alternative,true)">{{ label(alternative) }}<ArrowUpRight :size="16" /></button>
                </template>
                <button v-else-if="hasFacets" type="button" class="text-action" @click="refresh({
                    country:scope.country, track: scope.track, metric: scope.metric, include_outliers: scope.include_outliers,
                },true)">{{ t.first }}<ArrowUpRight /></button>
            </template>
            <p v-if="custom || base">{{ t.mismatch }}</p>
            <p v-if="props.preview" class="sample-caption">{{ t.privateOnly }} · {{ t.sample }}</p>
            <button v-if="custom" class="text-action" type="button" @click="original">{{ t.back }}</button>
        </div>
    </section>
</template>
<style scoped>
.peers { display: grid; gap: 14px; padding: 23px; border-radius: 22px; background: var(--air); border: 1px solid var(--edge); }
.peers h3 svg { color: var(--violet); }
.peers p { font-size: 13px; font-weight: 565; color: var(--muted); line-height: 1.65; }
.peers .select-box { font-size: 14px; height: 43px; }
.metric { font-size: 14px; }
.result { display: grid; gap: 12px; }
.compares { display: flex; flex-wrap: wrap; gap: 12px 33px; }
.compares > div { display: grid; gap: 4px; }
.compares strong { font-size: clamp(24px, 2.2vw, 33px); font-weight: 750; line-height: 1.15; letter-spacing: -.052em; overflow-wrap: anywhere; }
.compares small { font-size: 13px; font-weight: 620; color: var(--muted); }
.peers .difference { color: var(--violet); display:flex; align-items: center; gap: 5px; font-weight: 705; font-size: 15px; padding-bottom: 12px; border-bottom: 1px solid var(--line); }
.between { font-size: 14px; flex-wrap: wrap; gap: 5px; }
.try-group { border-radius: 12px; font-size: 13.5px; padding: 9px 13px; background: var(--surface); display: flex; align-items: center; justify-content: space-between; gap: 8px; text-align: left; font-weight: 620; color: var(--violet); }
.peers .evidence-copy { margin-top: 5px; }
@media (max-width: 430px) { .peers { padding: 17px; } .compares { column-gap: 22px; } }
</style>
