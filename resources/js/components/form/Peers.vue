<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { ArrowDownRight, ArrowUpRight, ChevronDown, RefreshCw, ShieldCheck } from '@lucide/vue'
import { api, describe } from '@/lib/api'
import { useUI } from '@/lib/ui'
import { comparisonFor, position } from '@/lib/entry'
import { compareToBand, medianText } from '@/lib/median'
import { facets, facetText, unit } from '@/lib/filters'
import type { Filters, Preview, Report } from '@/lib/types'
import { explore } from '@/copy/explore'
import SelectBox from '../SelectBox.vue'

const p = defineProps<{ preview: Preview, base: Filters | null }>()
const { t, money, locale, catalog, sampleText } = useUI({
    ...explore,
    vs: ['Your comparison', 'Jouw vergelijking', 'Votre comparaison', 'Dein Vergleich'],
    yours: ['Your pay', 'Jouw bedrag', 'Votre montant', 'Dein Betrag'],
    diff: ['from the median', 'van de mediaan', 'par rapport à la médiane', 'vom Median'],
    belowMedianRange: ['Your pay is below the median range.', 'Je loon ligt onder het mediaanbereik.', 'Votre salaire se situe en dessous de l’intervalle de la médiane.', 'Dein Gehalt liegt unter dem Medianbereich.'],
    aboveMedianRange: ['Your pay is above the median range.', 'Je loon ligt boven het mediaanbereik.', 'Votre salaire se situe au-dessus de l’intervalle de la médiane.', 'Dein Gehalt liegt über dem Medianbereich.'],
    withinMedianRange: ['Your pay is within the median range.', 'Je loon valt binnen het mediaanbereik.', 'Votre salaire se situe dans l’intervalle de la médiane.', 'Dein Gehalt liegt im Medianbereich.'],
    range: ['Your band', 'Jouw groep', 'Votre tranche', 'Dein Bereich'],
    available: ['Pay measures with figures you supplied', 'Maatstaven met jouw gegevens', 'Indicateurs renseignés', 'Angaben mit deinen Werten'],
    approx: ['Position uses rounded percentiles. No precise rank is inferred.', 'Positie op basis van afgeronde percentielen, zonder exacte rang.', 'Position selon les percentiles arrondis, sans rang exact.', 'Position anhand gerundeter Perzentile ohne genaue Platzierung.'],
    privacyHint: ['We’ll show a median when enough comparable entries are available.', 'Je ziet een mediaan zodra er genoeg vergelijkbare bijdragen zijn.', 'La médiane apparaîtra dès que le groupe comptera assez de contributions comparables.', 'Der Median erscheint, sobald genügend vergleichbare Einträge vorliegen.'],
    first: ['Try the whole country', 'Bekijk het hele land', 'Essayer tout le pays', 'Ganzes Land ansehen'],
    try: ['Retry', 'Opnieuw', 'Réessayer', 'Erneut versuchen'],
    mismatch: ['Selected benchmark. Your answers may differ from this group.', 'Gekozen referentie. Je antwoorden kunnen afwijken van deze groep.', 'Référence choisie. Vos réponses peuvent différer de ce groupe.', 'Ausgewählte Referenz. Deine Angaben können abweichen.'],
    back: ['Original group', 'Oorspronkelijke groep', 'Groupe initial', 'Ursprüngliche Gruppe'],
    personal: ['Use my work and experience', 'Gebruik mijn werk en ervaring', 'Utiliser mon métier et mon expérience', 'Meine Tätigkeit und Erfahrung verwenden'],
})
const report = ref<Report>()
const scope = ref<Filters>(comparisonFor(p.preview,p.base))
const personal = computed(() => ({
    ...comparisonFor(p.preview,null),
    metric: scope.value.metric,
    include_outliers: scope.value.include_outliers,
}))
const benchmark = computed(() => p.base && p.base.country === p.preview.input.country && p.base.track === p.preview.input.track)
const sameAsMine = computed(() => facets.every(k => personal.value[k] === scope.value[k]))
const metrics = computed(() => Object.fromEntries(Object.keys(p.preview.metrics).map(k => [k,catalog.value.metrics[k]])))
const mine = computed(() => Number(p.preview.metrics[scope.value.metric]))
const available = computed(() => Boolean(report.value?.available && Number.isFinite(mine.value)
    && (report.value.median_band || report.value.p50 !== null)))
const difference = computed(() => {
    const r = report.value
    if (!r || !available.value || r.median_band || r.p50 === null || r.p50 <= 0) return null
    const ratio = (mine.value - r.p50) / r.p50
    return { ratio, percent: new Intl.NumberFormat(locale.value,{style:'percent',maximumFractionDigits:1,signDisplay:'exceptZero'}).format(ratio) }
})
const interval = computed(() => {
    const r = report.value
    if (!r || r.median_band || r.p25 === null || r.p50 === null || r.p75 === null || r.p25 >= r.p75) return null
    const min = Math.min(r.p10 ?? r.p25, mine.value)
    const max = Math.max(r.p90 ?? r.p75, mine.value)
    const x = (n: number) => 4 + 92 * (n - min) / (max - min)
    return {start:x(r.p25), width:x(r.p75)-x(r.p25), median:x(r.p50), mine:x(mine.value)}
})
const digits = computed(() => unit(scope.value.metric) === 'hour' ? 2 : 0)
const hasFacets = computed(() => facets.some(k => scope.value[k]))
const label = (f: Filters) => [catalog.value.countries[f.country].label,catalog.value.tracks[f.track],
    ...facets.filter(k => f[k]).map(k => facetText(catalog.value,f,k,t.value))].join(' · ')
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
        <p class="scope">{{ label(scope) }}</p>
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
                <div><small><i v-if="interval && available" class="you" aria-hidden="true"></i>{{ t.yours }}</small><strong class="num">{{ money(mine,2) }}</strong></div>
                <div v-if="available" :class="{ 'median-interval': report.median_band }">
                    <small><i v-if="interval" class="group" aria-hidden="true"></i>{{ report.median_band ? t.medianRange : t.median }}</small>
                    <strong class="num">{{ medianText(report,money,digits) }}</strong>
                </div>
            </div>
            <template v-if="available">
                <p v-if="report.median_band" class="difference">{{ t[compareToBand(mine,report.median_band)] }}</p>
                <p v-else-if="difference" class="difference">
                    <component v-if="Math.abs(difference.ratio) >= .0005" :is="difference.ratio > 0 ? ArrowUpRight : ArrowDownRight" :size="16" />
                    {{ difference.percent }} {{ t.diff }}
                </p>
                <div v-if="interval" class="pay-scale" aria-hidden="true">
                    <i class="middle" :style="{left:interval.start+'%',width:interval.width+'%'}"></i>
                    <i class="group" :style="{left:interval.median+'%'}"></i>
                    <i class="you" :style="{left:interval.mine+'%'}"></i>
                </div>
                <p v-if="report.median_band">{{ t.medianRangeHelp }}</p>
                <div v-else class="between"><span>{{ t.range }}</span><b class="num">{{ position(mine,report) }}</b></div>
                <div v-if="report.p25 !== null && report.p75 !== null" class="between"><span><i v-if="interval" class="middle" aria-hidden="true"></i>{{ t.middle }}</span><b class="num">{{ money(report.p25,digits) }} – {{ money(report.p75,digits) }}</b></div>
                <details class="evidence-copy">
                    <summary><span>{{ sampleText(report.sample) }} {{ t.packages }}<template v-if="scope.include_outliers"> · {{ t.inclusive }}</template></span><ChevronDown :size="15" /></summary>
                    <p><template v-if="!scope.include_outliers">{{ t.normal }} · </template>{{ report.median_band ? t.medianRangeMeaning : t.approx }}</p>
                </details>
            </template>
            <template v-else>
                <p>{{ t.protected }}. {{ t.privacyHint }}</p>
                <template v-if="report.alternatives.length">
                    <strong>{{ t.wider }}</strong>
                    <button v-for="alternative of report.alternatives" :key="label(alternative)" type="button"
                        class="try-group" @click="refresh(alternative,true)">{{ label(alternative) }}<ArrowUpRight :size="16" /></button>
                </template>
                <button v-else-if="hasFacets" type="button" class="text-action" @click="refresh({
                    country:scope.country, track: scope.track, metric: scope.metric, include_outliers: scope.include_outliers,
                },true)">{{ t.first }}<ArrowUpRight /></button>
            </template>
            <p v-if="(custom || benchmark) && !sameAsMine">{{ t.mismatch }}</p>
            <button v-if="benchmark && !custom && !sameAsMine" class="text-action" type="button" @click="refresh(personal,true)">
                {{ t.personal }}<ArrowUpRight :size="16" />
            </button>
            <button v-if="custom" class="text-action" type="button" @click="original">{{ t.back }}</button>
        </div>
    </section>
</template>
<style scoped>
.peers { display: grid; gap: 14px; padding: 23px; border-radius: 22px; background: var(--air); border: 1px solid var(--edge); }
.peers h3 svg { color: var(--violet); }
.peers p { font-size: 13px; font-weight: 565; color: var(--muted); line-height: 1.65; }
.peers .scope { text-wrap: balance; }
.peers .select-box { font-size: 14px; height: 43px; }
.metric { font-size: 14px; }
.result { display: grid; gap: 12px; }
.compares { display: flex; flex-wrap: wrap; gap: 12px 33px; padding-top: 4px; }
.compares > div { display: grid; gap: 4px; min-width: 0; max-width: 100%; }
.compares strong { font-size: clamp(24px, 2.2vw, 33px); font-weight: 750; line-height: 1.15; letter-spacing: -.052em; overflow-wrap: anywhere; }
.compares small { font-size: 13px; font-weight: 620; color: var(--muted); }
.compares .median-interval strong { text-wrap: balance; font-size: clamp(20px,2vw,29px); }
.peers .difference { color: var(--violet); display:flex; align-items: center; gap: 5px; font-weight: 705; font-size: 15px; }
.compares small, .between span { display: inline-flex; align-items:center; gap:7px; }
.pay-scale { background: light-dark(#dce0f7,#41405f); height:6px; border-radius:12px; position:relative; margin:9px 0 12px; }
.pay-scale i { position:absolute; top:50%; transform:translate(-50%,-50%); }
.group { height:13px; width:3px; border-radius:5px; background:var(--ink); }
.pay-scale .group { height:22px; }
.you { width:9px; height:9px; border-radius:50%; background:var(--violet); }
.pay-scale .you { width:15px; height:15px; box-shadow:0 0 0 3px var(--surface),0 0 0 6px #726cf422; }
.middle { display:inline-block; background:light-dark(#a6a0fa,#8174c9); border-radius:6px; width:17px; height:7px; }
.pay-scale .middle { transform:translateY(-50%); height:10px; }
.between { font-size: 14px; flex-wrap: wrap; gap: 5px; }
.try-group { border-radius: 12px; font-size: 13.5px; padding: 9px 13px; background: var(--surface); display: flex; align-items: center; justify-content: space-between; gap: 8px; text-align: left; font-weight: 620; color: var(--violet); }
.evidence-copy { border-top:1px solid var(--line); margin-top:3px; }
.evidence-copy summary { list-style:none; display:flex; align-items:center; gap:10px; justify-content:space-between; color:var(--muted); font-size:13px; padding:13px 0 3px; font-weight:620; }
.evidence-copy summary::-webkit-details-marker { display:none; }
.evidence-copy[open] svg { transform:rotate(180deg); }
.evidence-copy p { margin-top:8px; }
@media (max-width: 430px) { .peers { padding: 17px; } .compares { column-gap: 22px; } }
</style>
