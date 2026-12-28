<script setup lang="ts">
import { computed, onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import { ArrowRight, X } from '@lucide/vue'
import { filterLabels } from '@/copy/explore'
import { facets, facetText, updateFilters } from '@/lib/filters'
import { changeCountry, clearSelection, hasFilters, isCountryDefault, pairedChoices, pairedPatch, pairedValue, published, publishedFacet, publishedSelection, trackChoices, trackPatch, type MarketNotice, type PublishedSelection } from '@/lib/publishedFilters'
import { loadDirectory } from '@/lib/directory'
import { useUI } from '@/lib/ui'
import type { Filters, Facet, Labels, Report, Track } from '@/lib/types'
import HelpTip from './HelpTip.vue'
import Sheet from './Sheet.vue'
import FindOption from './FindOption.vue'
import SelectBox from './SelectBox.vue'

const open = defineModel<boolean>('open', { required: true })
const p = defineProps<{ filters: Filters, report: Report }>()
const emit = defineEmits<{ apply: [value: Filters, notice: MarketNotice] }>()
const { props, t, catalog, locale } = useUI({
    ...filterLabels,
    exact: ['Exact','Exact','Précis','Genau'],
    range: ['Range','Groep','Tranche','Spanne'],
    help: [
        'Exact filters use completed years only. You can switch to a range if too few people match.',
        'Exacte filters gebruiken hele jaren. Kies een groep als er te weinig mensen overeenkomen.',
        'Les filtres précis portent sur les années révolues. Choisissez une tranche si les résultats sont rares.',
        'Die genaue Suche verwendet volle Jahre. Bei zu wenigen Treffern kannst du eine Spanne wählen.',
    ],
    loading: ['Updating filters…', 'Filters bijwerken…', 'Mise à jour des filtres…', 'Filter aktualisieren…'],
    retry: ['Retry', 'Opnieuw proberen', 'Réessayer', 'Erneut versuchen'],
    error: [
        'The filters couldn’t be updated. Your last selection is still in place.',
        'De filters konden niet worden bijgewerkt. Je vorige selectie blijft behouden.',
        'Impossible de mettre à jour les filtres. Votre sélection précédente est conservée.',
        'Die Filter konnten nicht aktualisiert werden. Deine letzte Auswahl bleibt erhalten.',
    ],
    unavailable: [
        'No public comparison for this selection yet. Try another country or clear a filter.',
        'Nog geen openbare vergelijking voor deze selectie. Kies een ander land of wis een filter.',
        'Aucune comparaison publique pour cette sélection. Changez de pays ou retirez un filtre.',
        'Für diese Auswahl gibt es noch keinen öffentlichen Vergleich. Wähle ein anderes Land oder entferne einen Filter.',
    ],
    studies: [
        'A person can match any of their qualifications. Level and field must belong to the same qualification.',
        'Elk diploma kan meetellen. Niveau en richting moeten bij hetzelfde diploma horen.',
        'Chaque diplôme peut correspondre. Niveau et domaine doivent relever du même diplôme.',
        'Jeder Abschluss kann passen. Stufe und Fach müssen zum selben Abschluss gehören.',
    ],
})
const form = ref<Filters>({ ...p.filters })
const exact = ref<Record<'experience'|'age',boolean>>({experience:false,age:false})
const selection = shallowRef<PublishedSelection>(p.report)
const options = computed<Report['options']>(() => selection.value.available ? selection.value.options : {})
const notice = ref<MarketNotice>(null)
const loading = ref(false)
const failed = shallowRef<Filters | null>(null)
const active = computed(() => facets.filter(key => form.value[key]))
const area = computed(() => catalog.value.countries[form.value.country])
const regionNames = computed(() => Object.fromEntries(Object.entries(area.value.regionAliases || {}).map(([k,aliases]) => [k,{aliases}])))
const provinceNames = computed(() => Object.fromEntries(Object.entries(area.value.provinceAliases || {}).map(([k,aliases]) => [k,{aliases}])))
const towns = computed(() => Object.fromEntries(Object.entries(area.value.cities).map(([k,v]) =>
    [k,[area.value.provinces[v.province || ''],area.value.regions[v.region]].filter((s,i,a) => s && a.indexOf(s) === i).join(' · ')])))
const countries = computed(() => Object.fromEntries(Object.entries(catalog.value.countries).map(([k, v]) => [k, v.label])))
const tracks = computed(() => trackChoices(catalog.value, form.value, selection.value))
const chooseTrack = computed(() => Object.keys(tracks.value).length > (selection.value.available ? 1 : 0))
const metrics = computed(() => published(Object.fromEntries(props.value.trackMetrics[form.value.track]
    .map(k => [k, catalog.value.metrics[k]])), options.value.metric))
const labels = computed(() => {
    const source = catalog.value
    const f = form.value
    const sets = Object.fromEntries(facets.map(key => [key, publishedFacet(source, f, options.value, key)])) as Record<Facet, Labels>
    sets.hours_band = pairedChoices('hours_band', source, f, options.value)
    sets.work_mode = pairedChoices('work_mode', source, f, options.value)
    return sets
})
const has = (key: Facet) => Object.keys(labels.value[key]).length > 0
const exactKey = (key: 'experience' | 'age') => key === 'age' ? 'age_years' : 'experience_years'
function field(key: Facet): Facet {
    if (key !== 'experience' && key !== 'age') return key
    const years = exactKey(key)
    return has(years) && (exact.value[key] || !has(key)) ? years : key
}
function searchable(key: Facet) {
    return ['city','province','study','sector','benefit','experience_years','age_years'].includes(field(key))
        || (key === 'region' && Object.keys(labels.value.region).length > 14)
}
const groups: Facet[][] = [
    ['family','region','province','city','hours_band','status'],
    ['experience','age','education','study','seniority'],
    ['sector','company_size','work_mode','benefit'],
]
const visible = computed(() => groups.map(keys => keys.filter(key => {
    if (key === 'province' && form.value.country === 'NL' && !form.value.province) return false
    if (key === 'family' && form.value.role) return false
    return has(field(key))
})))
const showOutliers = computed(() => options.value.include_outliers?.includes(!form.value.include_outliers))
const canReset = computed(() => selection.value.available ? hasFilters(form.value) : !isCountryDefault(form.value))

let request: AbortController | null = null
function cancel() {
    request?.abort()
    request = null
    loading.value = false
}
onBeforeUnmount(cancel)
watch(open, show => {
    cancel()
    if (!show) return
    form.value = { ...p.filters }
    selection.value = p.report
    exact.value = { experience: !!p.filters.experience_years, age: !!p.filters.age_years }
    failed.value = null
    notice.value = null
})

// The draft has its own server-approved choices. Only commit it when the
// answer and its translated labels have arrived for this exact request.
async function check(next: Filters) {
    if (loading.value) return
    const controller = request = new AbortController()
    const timer = setTimeout(() => controller.abort(), 12000)
    failed.value = null
    loading.value = true
    try {
        const market = next.country === form.value.country ? null : await changeCountry(form.value, next, controller.signal)
        const target = market?.filters ?? next
        const result = market?.selection ?? await publishedSelection(target, controller.signal)
        const code = target.country
        const lists = result.options
        if (result.available) {
            const missing = (keys: (string | boolean)[] | undefined, values: object) =>
                keys?.some(k => typeof k === 'string' && !Object.hasOwn(values, k))
            await Promise.all([
                !catalog.value.packs[code] || missing(lists.city, catalog.value.countries[code].cities) ? loadDirectory(locale.value, code) : null,
                missing(lists.role, catalog.value.roles) ? loadDirectory(locale.value, 'jobs') : null,
            ])
        }
        if (request !== controller) return
        form.value = target
        selection.value = result
        notice.value = market?.notice ?? null
    } catch {
        if (request === controller) failed.value = next
    } finally {
        clearTimeout(timer)
        if (request === controller) cancel()
    }
}
function apply(patch: Partial<Filters>) {
    void check(updateFilters(form.value, patch, props.value.trackMetrics))
}
function choose(key: Facet, value?: string) {
    if (key === 'hours_band' || key === 'work_mode') return apply(pairedPatch(key,value))
    if ((key === 'experience' || key === 'age') && !value) return apply({ [key]: undefined, [exactKey(key)]: undefined })
    apply({ [field(key)]: value })
}
function submit() {
    if (loading.value || failed.value) return
    emit('apply', form.value, notice.value)
    open.value = false
}
</script>

<template>
    <Sheet v-model:open="open" :title="t.filters" :description="selection.available ? t.publishedOnly : chooseTrack ? t.availableTracks : t.unavailable">
        <div class="stack" :aria-busy="loading">
            <p v-if="notice" role="status" class="sub">{{ t[notice] }}</p>
            <template v-for="(set, i) of visible" :key="i">
                <section v-if="i === 0 || set.length" class="stack">
                    <h3>{{ i === 0 ? t.scope : i === 1 ? t.who : t.details }}</h3>
                    <div class="two-col">
                        <template v-if="i === 0">
                            <div class="field" :class="{ 'col-span-full': !chooseTrack }">
                                <span class="field-name">{{ t.country }}</span>
                                <SelectBox kind="country" :options="countries" :model-value="form.country" :label="t.country" :disabled="loading"
                                    @update:model-value="country => apply({country})" />
                            </div>
                            <div v-if="chooseTrack" class="field"><span class="field-name">{{ t.track }}</span>
                                <SelectBox kind="track" :options="tracks" :model-value="selection.available ? form.track : undefined"
                                    :placeholder="t.chooseTrack" :label="t.track" :disabled="loading"
                                    @update:model-value="track => track && apply(trackPatch(track as Track,selection))" />
                            </div>
                            <div v-if="Object.keys(metrics).length > 1" class="field col-span-full">
                                <span class="field-name facet-head">{{ t.metric }}<HelpTip v-if="form.metric.startsWith('tc_')" :label="t.withCar" :text="t.withNote" /></span>
                                <SelectBox :model-value="form.metric" :options="metrics" :label="t.metric" :disabled="loading"
                                    @update:model-value="metric => apply({metric})" />
                            </div>
                            <div v-if="has('role')" class="field col-span-full"><span class="field-name">{{ t.role }}</span>
                                <FindOption :jobs="form.country" :model-value="form.role" :options="labels.role" :label="t.role" :family-options="labels.family" @family="family => apply({family,role:undefined})" :aliases="catalog.roles"
                                    :placeholder="t.everyone" :empty-message="t.noPublishedMatch" :disabled="loading" allow-empty @update:model-value="role => apply({role})" />
                            </div>
                            <div v-if="!selection.available" class="col-span-full flex flex-wrap gap-2">
                                <button v-for="key in active" :key type="button" class="selected-chip" :disabled="loading" @click="apply({[key]:undefined})">
                                    {{ facetText(catalog,form,key,t) }} <X :size="14" />
                                </button>
                                <button v-if="form.include_outliers" type="button" class="selected-chip" :disabled="loading" @click="apply({include_outliers:false})">
                                    {{ t.outliers }} <X :size="14" />
                                </button>
                            </div>
                        </template>
                        <div v-for="k in set" :key="k" class="field">
                            <span class="field-name facet-head">{{ t[k] }}
                                <template v-if="k === 'experience' || k === 'age'">
                                    <HelpTip :label="t[k]" :text="t.help" />
                                    <button v-if="has(k) && has(exactKey(k))" type="button" class="text-action" :disabled="loading"
                                        :aria-label="t[k] + ' · ' + (exact[k] ? t.range : t.exact)" @click="exact[k] = !exact[k]">
                                        {{ exact[k] ? t.range : t.exact }}
                                    </button>
                                </template>
                                <HelpTip v-if="k === 'study'" :label="t.study" :text="t.studies" />
                                <HelpTip v-if="k === 'hours_band'" :label="t.hours_band" :text="t.hoursHelp" />
                                <HelpTip v-if="k === 'work_mode' && has('telework_days')" :label="t.telework_days" :text="t.teleworkHelp" />
                            </span>
                            <FindOption v-if="searchable(k)" :options="labels[field(k)]" :label="t[field(k)]" :model-value="form[field(k)]"
                                :placeholder="t.all" :disabled="loading" :empty-message="t.noPublishedMatch" allow-empty
                                :aliases="k === 'city' ? area.cities : k === 'province' ? provinceNames : k === 'region' ? regionNames : undefined"
                                :details="k === 'city' ? towns : undefined" @update:model-value="v => choose(k,v)" />
                            <SelectBox v-else :options="labels[k]" :label="t[k]" :disabled="loading"
                                :model-value="k === 'hours_band' || k === 'work_mode' ? pairedValue(k,form) : form[k]" :empty="t.all" @update:model-value="v => choose(k,v)" />
                            <template v-if="(k === 'experience' || k === 'age') && !form[field(k)] && (form[k] || form[exactKey(k)])">
                                <button type="button" class="selected-chip justify-self-start" :disabled="loading" @click="choose(k)">
                                    {{ facetText(catalog,form,form[k] ? k : exactKey(k),t) }} <X :size="14" />
                                </button>
                            </template>
                        </div>
                    </div>
                </section>
            </template>
            <section v-if="showOutliers" class="stack">
                <div>
                    <label class="tick">
                        <input :checked="form.include_outliers" :disabled="loading" type="checkbox" @change="apply({include_outliers:!form.include_outliers})" />
                        <strong>{{ t.outliers }}</strong>
                    </label>
                    <p class="sub mt-1 ml-7">{{ t.outlierNote }}</p>
                </div>
            </section>
        </div>
        <template #footer>
            <template v-if="failed">
                <p role="alert" class="sub">{{ t.error }}</p>
                <button type="button" class="btn primary" @click="check(failed)">{{ t.retry }}</button>
            </template>
            <template v-else>
                <button v-if="canReset" type="button" class="text-action" :disabled="loading" @click="check(clearSelection(form))">
                    {{ hasFilters(form) ? t.reset : t.resetMeasure }}
                </button>
                <button type="button" class="btn primary ml-auto" :disabled="loading" @click="submit">
                    <span role="status">{{ loading ? t.loading : t.apply }}</span><ArrowRight :size="17" />
                </button>
            </template>
        </template>
    </Sheet>
</template>

<style scoped>
.facet-head { min-height: 23px; display: flex; align-items: center; flex-wrap: wrap; }
.facet-head button { font-size: 13px; margin-left: auto; }
section + section { border-top: 1px solid var(--edge); padding-top: 20px; }
@media (min-width: 368px) and (max-width: 420px) {
    .two-col { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 12px; }
    .field { justify-content: space-between; }
    .select-box { font-size: 14px; padding-inline: 10px; }
}
</style>
