<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { ArrowDown, ArrowUp, ArrowUpDown, ChevronRight, PanelsTopLeft, Search, SlidersHorizontal, X } from '@lucide/vue'
import { asQuery, normalize, shortBenefit, useUI } from '@/lib/ui'
import { benefitRates } from '@/lib/groupBenefits'
import { postsForGroup } from '@/lib/posts'
import { choices, facets, facetText } from '@/lib/filters'
import { comparePay, medianDifference, medianText } from '@/lib/median'
import type { Facet, Filters, Groups, Report, Summary } from '@/lib/types'
import { explore } from '@/copy/explore'
import SelectBox from './SelectBox.vue'
import Sheet from './Sheet.vue'
import HelpTip from './HelpTip.vue'

const p = defineProps<{ report: Report, rows: Groups, axes: Facet[], by: Facet | null, digits: number, loading: boolean }>()
const emit = defineEmits<{
    axis: [key?: Facet], filters: [], reset: [],
    inspect: [row: Summary & { filters: Filters, title: string }]
}>()
const { catalog, path, money, locale, t, props, sampleText } = useUI({
    ...explore,
    heading: ['Salary list', 'Loonlijst', 'Liste des salaires', 'Gehaltsliste'],
    group: ['Group by', 'Groeperen op', 'Grouper par', 'Gruppieren nach'],
    count: ['Submissions', 'Bijdragen', 'Contributions', 'Einträge'],
    perk: ['Reported benefit', 'Gemeld voordeel', 'Avantage déclaré', 'Genannte Leistung'],
    search: ['Search this list', 'Zoek in deze lijst', 'Rechercher dans la liste', 'Liste durchsuchen'],
    note: ['Each row groups similar packages. Open one to see the breakdown.', 'Elke rij groepeert vergelijkbare pakketten. Open een rij voor details.', 'Chaque ligne regroupe des rémunérations similaires. Ouvrez-la pour le détail.', 'Jede Zeile fasst ähnliche Pakete zusammen. Öffne eine Zeile für Details.'],
    none: ['No matches in this list', 'Geen resultaten in deze lijst', 'Aucun résultat dans cette liste', 'Keine Treffer in dieser Liste'],
    later: [
        'Each row will show the median, the middle 50% and how many packages are in that group. We publish new comparisons on Mondays.',
        'Elke rij toont straks de mediaan, de middelste 50% en het aantal pakketten in die groep. Op maandag publiceren we nieuwe vergelijkingen.',
        'Chaque ligne indiquera la médiane, les 50 % centraux et le nombre de rémunérations du groupe. Les nouvelles comparaisons paraissent le lundi.',
        'Jede Zeile zeigt künftig den Median, die mittleren 50 % und die Anzahl der Pakete in der Gruppe. Neue Vergleiche erscheinen montags.',
    ],
    singleNote: ['Open the row to see the group profile.', 'Open de rij voor het groepsprofiel.', 'Ouvrez la ligne pour voir le profil du groupe.', 'Öffne die Zeile für das Gruppenprofil.'],
    unavailable: ['No public rows for this grouping yet. Try another grouping or remove a filter.', 'Nog geen rijen voor deze groepering. Kies een andere groep of verwijder een filter.', 'Aucune ligne publiable. Modifiez le regroupement ou retirez un filtre.', 'Keine öffentlichen Zeilen. Ändere die Gruppierung oder entferne einen Filter.'],
    restore: ['Show available groups', 'Toon beschikbare groepen', 'Voir les groupes disponibles', 'Verfügbare Gruppen anzeigen'],
    clear: ['Clear search', 'Zoekopdracht wissen', 'Effacer', 'Suche löschen'],
    pair: ['Compare groups', 'Vergelijk groepen', 'Comparer les groupes', 'Gruppen vergleichen'],
    select: ['Select for comparison', 'Selecteren voor vergelijking', 'Sélectionner pour comparer', 'Für Vergleich auswählen'],
    chosen: ['Choose one more row', 'Kies nog een rij', 'Choisissez une autre ligne', 'Weitere Zeile auswählen'],
    difference: ['Difference in medians', 'Verschil in medianen', 'Écart des médianes', 'Differenz der Mediane'],
    rangeOrder: ['Median ranges sort by their lower limit.', 'Mediaanbereiken worden op de ondergrens gesorteerd.', 'Les intervalles de la médiane se trient par leur borne inférieure.', 'Medianbereiche werden nach ihrer Untergrenze sortiert.'],
    missing: ['Not published', 'Niet gepubliceerd', 'Non publié', 'Nicht veröffentlicht'],
    noDifference: ['A median range leaves the exact difference between groups unknown.', 'Bij een mediaanbereik is het exacte verschil tussen groepen onbekend.', 'Un intervalle de la médiane ne permet pas de calculer l’écart exact entre les groupes.', 'Bei einem Medianbereich bleibt der genaue Unterschied zwischen den Gruppen offen.'],
    people: ['The figures describe groups of voluntary contributors.', 'De cijfers beschrijven groepen vrijwillige deelnemers.', 'Les chiffres décrivent des groupes de volontaires.', 'Die Zahlen beziehen sich auf Gruppen freiwilliger Teilnehmer.'],
})
type Sort = 'title'|'p50'|'p25'|'sample'
const filter = ref('')
const order = ref<Sort>('title')
const descending = ref(false)
const selected = ref<string[]>([])
const pair = ref(false)
const f = computed(() => p.report.filters)
const postList = computed(() => path('posts') + postsForGroup(f.value, props.value.post_benefits))
const options = computed(() => Object.fromEntries(p.axes.map(key => [key, t.value[key]])))
const canRegroup = computed(() => !!p.by && p.axes.length > 1 && p.axes.includes(p.by))
const text = computed(() => p.by ? choices(catalog.value, f.value, p.by) : {selection:
    catalog.value.roles[f.value.role || '']?.label || catalog.value.families[f.value.family || '']
        || facets.flatMap(key => f.value[key] ? [facetText(catalog.value,f.value,key,t.value)] : [])[0] || t.value.everyone})
const descriptor = computed(() => [
    catalog.value.countries[f.value.country].label,
    ...facets.filter(facet => f.value[facet]).map(facet => facetText(catalog.value,f.value,facet,t.value)),
    catalog.value.metrics[f.value.metric],
].join(' · '))
const groups = computed(() => Object.entries(p.rows).map(([key,row]) => {
    const benefit = benefitRates(row)[0]
    const top = benefit ? shortBenefit(catalog.value.packs[row.filters.country].benefits[benefit.key].label) + ' · ' + benefit.rate : null
    return { ...row, key, title: text.value[key] || '', top }
}))
// Keep a dedicated column only when most groups have publishable benefits.
// A sparse benefit stays with its own row, including on narrow screens.
const hasTop = computed(() => groups.value.filter(group => group.top).length > groups.value.length / 2)
const hasBands = computed(() => groups.value.some(group => group.median_band))
const hasMiddle = computed(() => groups.value.some(group => group.p25 !== null && group.p75 !== null))
const canCompare = computed(() => groups.value.length > 1)
const matched = computed(() => {
    const field = order.value
    const keys = Object.keys(text.value)
    return groups.value.filter(row => {
        const words = [row.title, ...(p.by === 'role' ? catalog.value.roles[row.key].aliases : []) || []].join(' ')
        return normalize(words).includes(normalize(filter.value))
    }).sort((a,b) => {
        if (field === 'p50' || field === 'p25') return comparePay(a,b,field,descending.value)
        const compare = field === 'title' ? (
            p.by && ['experience','age','age_years','experience_years','company_size','weekly_hours','telework_days'].includes(p.by)
                ? keys.indexOf(a.key)-keys.indexOf(b.key) : a.title.localeCompare(b.title, locale.value))
            : parseInt((a.sample || '0').replace(',','')) - parseInt((b.sample || '0').replace(',',''))
        return (descending.value ? -1 : 1) * compare
    })
})
const compared = computed(() => selected.value.map(k => groups.value.find(g => g.key === k)).filter(g => g !== undefined))
const delta = computed(() => compared.value.length === 2 ? medianDifference(compared.value[0],compared.value[1]) : null)
const columns = computed(() => ({
    title: p.by ? t.value[p.by] : t.value.groupSelection, p50: t.value.median,
    ...(hasMiddle.value ? {p25:t.value.middle} : {}), sample: t.value.count,
}))
function sortBy(key: Sort) {
    descending.value = order.value === key ? !descending.value : key !== 'title'
    order.value = key
}
watch(() => [p.report.release, p.by, JSON.stringify(f.value)], () => {
    filter.value = ''
    selected.value = []
    pair.value = false
    if (order.value === 'p25' && !hasMiddle.value) sortBy('title')
})
</script>
<template>
    <section id="packages" class="wrap list-wrap" :aria-busy="loading" tabindex="-1">
        <div class="between list-title">
            <h2>{{ t.heading }}</h2>
            <a class="post-link" :href="postList">
                <PanelsTopLeft :size="16" />{{ t.posts }}<ChevronRight :size="15" />
            </a>
            <button type="button" class="btn outline small" aria-haspopup="dialog" @click="emit('filters')"><SlidersHorizontal :size="16" />{{ t.filters }}</button>
        </div>
        <p v-if="report.available" class="sub">
            {{ canCompare ? t.note : t.singleNote }}
            <template v-if="hasBands && canCompare">
                {{ t.rangeOrder }} <HelpTip :label="t.medianRange" :text="t.medianRangeHelp" />
            </template>
        </p>
        <div v-if="report.available && (canCompare || canRegroup)" class="list-tools">
            <label v-if="canCompare" class="list-search">
                <Search :size="18" />
                <input v-model="filter" type="search" :placeholder="t.search" :aria-label="t.search" autocomplete="off" />
            </label>
            <span v-if="canRegroup && by" class="row"><span>{{ t.group }}</span>
                <SelectBox compact :model-value="by" :label="t.group" :options @update:model-value="key => emit('axis',key as Facet)" />
            </span>
        </div>
        <div v-if="selected.length" class="between comparison-line">
            <button class="text-action" type="button" @click="selected = []"><X />{{ selected.length }} / 2</button>
            <button type="button" class="btn small solid" :disabled="compared.length !== 2" aria-haspopup="dialog" @click="pair = true">{{ selected.length === 2 ? t.pair : t.chosen }}</button>
        </div>
        <div class="sub description" :class="{ 'mt-4': !report.available }">{{ descriptor }}</div>
        <table v-if="matched.length" :class="{ single: !canCompare }">
            <caption class="sr-only">{{ t.heading }} · {{ descriptor }}</caption>
            <thead>
                <tr>
                    <th v-if="canCompare" class="check"><span class="sr-only">{{ t.pair }}</span></th>
                    <th v-for="(label, field) in columns" :key="field" :aria-sort="!canCompare ? undefined : order === field ? (descending ? 'descending':'ascending') : 'none'" :class="'col-' + field">
                        <span v-if="!canCompare" class="static-head">{{ label }}</span>
                        <button v-else type="button" @click="sortBy(field)">
                            {{ label }}<component :is="order === field ? (descending ? ArrowDown : ArrowUp) : ArrowUpDown" :size="14" />
                        </button>
                    </th>
                    <th v-if="hasTop" class="col-top">{{ t.perk }}</th>
                    <th class="tail"><span class="sr-only">{{ t.view }}</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in matched" :key="row.key">
                    <td v-if="canCompare" class="check">
                        <input v-model="selected" type="checkbox" :value="row.key" :aria-label="t.select+' · '+row.title" :disabled="selected.length >= 2 && !selected.includes(row.key)" />
                    </td>
                    <th scope="row">
                        <a :href="path('explore') + asQuery(row.filters)" aria-haspopup="dialog" @click.exact.prevent="emit('inspect', row)">
                            {{ row.title }}<small>{{ sampleText(row.sample) }} {{ t.count.toLowerCase() }}</small>
                            <small v-if="row.top" class="row-perk" :class="{ 'has-column': hasTop }">
                                <span class="sr-only">{{ t.perk }} · </span>{{ row.top }}
                            </small>
                        </a>
                    </th>
                    <td class="col-p50 num" :class="{ 'median-interval': row.median_band }">
                        <b>{{ medianText(row,money,digits) }}</b>
                        <small v-if="row.median_band" class="band-tag">{{ t.medianRange }}</small>
                        <small v-else-if="row.p25 !== null && row.p75 !== null"><span class="sr-only">{{ t.middle }} </span>{{ money(row.p25, digits) }} – {{ money(row.p75, digits) }}</small>
                    </td>
                    <td v-if="hasMiddle" class="col-p25 num">
                        <template v-if="row.p25 !== null && row.p75 !== null">{{ money(row.p25, digits) }} – {{ money(row.p75, digits) }}</template>
                        <template v-else><span aria-hidden="true" class="muted">—</span><span class="sr-only">{{ t.missing }}</span></template>
                    </td>
                    <td class="col-sample num">{{ sampleText(row.sample) }}</td>
                    <td v-if="hasTop" class="col-top">
                        <template v-if="row.top">{{ row.top }}</template>
                        <template v-else><span aria-hidden="true">—</span><span class="sr-only">{{ t.missing }}</span></template>
                    </td>
                    <td class="tail"><ChevronRight :size="17" /></td>
                </tr>
            </tbody>
        </table>
        <div v-else class="empty">
            <p>{{ filter ? t.none : report.available ? t.unavailable : t.later }}</p>
            <button v-if="filter" type="button" class="text-action" @click="filter = ''">{{ t.clear }}</button>
            <button v-else-if="report.available && by" type="button" class="text-action" @click="emit('axis')">{{ t.restore }}</button>
            <button v-else-if="facets.some(k => f[k])" type="button" class="text-action" @click="emit('reset')">{{ t.reset }}</button>
        </div>
        <div class="method sub">
            {{ f.include_outliers ? t.inclusive : t.normal }} · <a :href="path('method')">{{ t.how }}</a>
        </div>
    </section>
    <Sheet v-model:open="pair" :title="t.pair" :description="descriptor">
        <div v-if="compared.length === 2" class="stack">
            <section v-for="g in compared" :key="g.key">
                <h3>{{ g.title }}</h3>
                <div class="between stat-line mt-4 flex-wrap"><span>{{ g.median_band ? t.medianRange : t.median }}</span><b class="num">{{ medianText(g,money,digits) }}</b></div>
                <div v-if="g.p25 !== null && g.p75 !== null" class="between stat-line flex-wrap"><span>{{ t.middle }}</span><b class="num">{{ money(g.p25, digits) }} – {{ money(g.p75, digits) }}</b></div>
                <div class="between stat-line"><span>{{ t.count }}</span><b class="num">{{ sampleText(g.sample) }}</b></div>
            </section>
            <div v-if="delta !== null" class="between stat-line flex-wrap"><span>{{ t.difference }}</span><b>{{ money(delta,digits) }}</b></div>
            <template v-else>
                <p>{{ t.noDifference }}</p>
                <p class="sub">{{ t.medianRangeHelp }}</p>
            </template>
            <p class="sub">{{ t.people }}</p>
        </div>
    </Sheet>
</template>

<style scoped>
.list-wrap { margin-block: 42px 65px; padding-top: 30px; border-top: 1px solid var(--edge); }
.list-wrap:focus { outline: none; }
.list-title h2 { font-size: 28px; }
.list-title { flex-wrap: wrap; }
.post-link { display: inline-flex; gap: 7px; align-items: center; margin-right: auto; padding: 8px 11px 8px 14px; color: var(--violet); background: var(--tint); font-size: 13px; font-weight: 690; border-radius: 22px; }
.post-link:hover { box-shadow: inset 0 0 0 1px var(--active); }
.list-wrap > p { font-size: 15px; margin-top: 4px; }
.list-tools { margin: 24px 0 15px; display: flex; justify-content: space-between; gap: 12px 20px; align-items: center; flex-wrap: wrap; }
.list-tools > span { font-size: 14px; color: var(--muted); font-weight: 580; }
.list-search { width: min(335px, 100%); background: var(--wash); display: flex; align-items: center; gap: 9px; color: var(--muted); border: 1px solid var(--edge); border-radius: 50px; padding: 0 15px; }
.list-search input { font-size: 15px; padding-block: 10px; outline: none; width: 100%; color: var(--ink); }
.list-search input::placeholder { color: var(--muted); }
.list-search:focus-within { outline: 2px solid var(--active); }
.description { padding-bottom: 14px; }
table { width: 100%; text-align: left; font-size: 15px; }
thead { position: sticky; top: -1px; background: var(--wash); z-index: 1; box-shadow: 0 1px var(--edge); font-size: 13px; font-weight: 620; }
thead th { border-top: 1px solid var(--edge); color: var(--muted); font-weight: inherit; }
thead .static-head, thead button { display: flex; align-items: center; gap: 7px; min-height: 47px; font-weight: 655; }
thead .col-title button { text-align: left; overflow-wrap: anywhere; }
thead button:hover, thead th[aria-sort=ascending] button, thead th[aria-sort=descending] button, tbody a:hover { color: var(--violet); }
td, th { padding: 0 11px; }
td { color: var(--copy); }
td b { color: var(--ink); }
tbody tr { position: relative; border-bottom: 1px solid var(--edge); }
tbody tr:hover { background: var(--wash); }
tbody a { display: block; padding-block: 20px; font-weight: 665; }
.single tbody a::after { left: 0; }
tbody a::after { content: ''; position: absolute; inset: 0; left: 45px; }
.check { width: 45px; text-align: center; }
.check input { margin: auto; vertical-align: middle; }
.check input:disabled { opacity: .4; }
.tail { text-align: right; color: var(--muted); width: 32px; }
.col-p25, .col-sample, .col-p50 { white-space: nowrap; }
.col-p50.median-interval, td.col-p25 { white-space: normal; overflow-wrap: anywhere; text-wrap: balance; }
.median-interval b { display: block; }
.band-tag { display: block; color: var(--violet); font-weight: 625; }
.stat-line .num { overflow-wrap: anywhere; }
td.col-top { font-size: 14px; }
small { display: none; color: var(--muted); font-size: 12px; font-weight: 535; margin-top: 4px; }
.method { font-size: 13px; margin-top: 18px; }
.method a { color: var(--violet); text-decoration: underline; text-underline-offset: 3px; }
.method a:hover { text-decoration-thickness: 2px; }
.empty { padding: 23px 18px; border-radius: 16px; background: var(--wash); color: var(--muted); font-size: 14px; display: grid; justify-items: start; gap: 8px; }
.comparison-line { margin-bottom: 16px; }
.row-perk { display: block; color: var(--violet); font-size: 13px; font-weight: 580; overflow-wrap: anywhere; }
@media (min-width: 1031px) { .row-perk.has-column { display: none; } }
@media (max-width: 1030px) { .col-top { display: none; } }
@media (max-width: 790px) {
    .list-title { display: grid; grid-template-columns: minmax(0,1fr) auto; gap: 10px; }
    .post-link { grid-column: 1 / -1; grid-row: 2; margin-bottom: 5px; }
    .col-sample { display: none; }
    a small { display: block; }
    .list-wrap { margin-block: 23px 48px; padding-top: 24px; }
    .list-search input { font-size: 16px; }
    .list-title h2 { font-size: 24px; }
    td,th { padding-inline: 5px; }
}
@media (max-width: 600px) {
    .col-p25 { display: none; }
    .col-p50 small { display: block; }
    .col-p50 { text-align: right; }
    .col-p50 button { margin-left: auto; }
    .list-search { width: 100%; }
    .list-tools { margin-top: 16px; }
    .list-tools > span { width: 100%; justify-content: space-between; }
    .check { width: 29px; padding-left: 0; }
    .tail { width: 20px; padding: 0; }
    table { font-size: 14px; }
    .description { font-size: 12.5px; }
    .list-wrap > p { font-size: 14px; }
    tbody a { padding-block: 15px; overflow-wrap: anywhere; }
    td,th { padding-inline: 4px; }
    .row-perk { font-size: 12px; text-wrap: balance; }
    .col-p50 small { font-size: 11px; max-width: 46vw; margin-left: auto; white-space: normal; text-wrap: balance; }
    .col-p50 b { font-size: clamp(12px, 3.6vw, 14px); }
    .col-p50.median-interval b { max-width: 44vw; margin-left: auto; }
}
</style>
