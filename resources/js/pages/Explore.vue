<script setup lang="ts">
import { computed, onBeforeUnmount, provide, ref, watch } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import { ArrowDown, ArrowRight, ArrowUpRight, BriefcaseBusiness, CalendarDays, Clock3, Factory, Info, ListFilter, Plus, SlidersHorizontal, UsersRound, X } from '@lucide/vue'
import { explore } from '@/copy/explore'
import { useUI, asQuery } from '@/lib/ui'
import { facets, facetText, unit, updateFilters } from '@/lib/filters'
import { changeCountry, clearSelection, hasFilters, isCountryDefault, pairedChoices, pairedPatch, pairedValue, publishedFacet, trackChoices, trackPatch, type MarketNotice } from '@/lib/publishedFilters'
import type { Facet, Filters, Groups, Report, Summary, Track } from '@/lib/types'
import { profile, percentiles } from '@/lib/distribution'
import { medianText } from '@/lib/median'
import { currencyContext, nativeDisplay, rateLabel, type Fixing } from '@/lib/displayCurrency'
import PrismShell from '@/components/PrismShell.vue'
import FindOption from '@/components/FindOption.vue'
import SelectBox from '@/components/SelectBox.vue'
import FilterSheet from '@/components/FilterSheet.vue'
import MetricChooser from '@/components/MetricChooser.vue'
import MedianRange from '@/components/MedianRange.vue'
import Distribution from '@/components/Distribution.vue'
import PayRanges from '@/components/PayRanges.vue'
import PayList from '@/components/PayList.vue'
import PackageDetail from '@/components/PackageDetail.vue'
import Sheet from '@/components/Sheet.vue'
import '@/../css/explore.css'

const p = defineProps<{ report: Report, rows: Groups, axes: Facet[], by: Facet | null, fx: Fixing }>()
const directory = useUI({}).catalog
const native = computed(() => directory.value.countries[p.report.filters.country].currency)
const currency = ref(native.value)
const display = computed(() => nativeDisplay(p.fx, native.value, currency.value))
watch(native, code => { currency.value = code })
watch(display, active => { if (currency.value !== active.code) currency.value = active.code })
provide(currencyContext, display)
const { t, path, action, catalog, props, money, month, locale, sampleText } = useUI(explore, display)
const currencies = computed(() => Object.fromEntries([native.value,...(p.fx.date && p.fx.rates[native.value] ? Object.keys(p.fx.rates) : [])].map(code => [code,code])))
const fixingDate = computed(() => p.fx.date ? new Intl.DateTimeFormat(locale.value, {
    day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC',
}).format(new Date(p.fx.date+'T00:00:00Z')) : '')
const filterSheet = ref(false)
const how = ref(false)
const loading = ref(false)
const detail = ref<(Summary & { filters: Filters, title: string }) | null>(null)
const f = computed(() => p.report.filters)
const pending = ref<Filters | null>(null)
const selected = computed(() => pending.value || f.value)
const marketNotice = ref<MarketNotice>(null)
const country = computed(() => catalog.value.countries[selected.value.country])
const regionNames = computed(() => Object.fromEntries(Object.entries(country.value.regionAliases || {}).map(([k,aliases]) => [k,{aliases}])))
const title = computed(() => catalog.value.roles[selected.value.role || '']?.label || catalog.value.families[selected.value.family || ''] || t.value.everyone)
const options = computed<Report['options']>(() => p.report.available ? p.report.options : {})
const roles = computed(() => publishedFacet(catalog.value, { ...f.value, family: undefined }, options.value, 'role'))
const families = computed(() => publishedFacet(catalog.value, f.value, options.value, 'family'))
const titleChoices = computed(() => ({
    ...roles.value, ...Object.fromEntries(Object.entries(families.value).map(([id,label]) => ['family:' + id,label])),
}))
const titleDetails = computed(() => Object.fromEntries(Object.keys(families.value).map(id => ['family:' + id,t.value.family])))
const titleKey = computed(() => selected.value.role || (selected.value.family ? 'family:' + selected.value.family : undefined))
const regions = computed(() => publishedFacet(catalog.value, f.value, options.value, 'region'))
const tracks = computed(() => trackChoices(catalog.value, f.value, p.report, t.value.employees))
const chooseTrack = computed(() => Object.keys(tracks.value).length > (p.report.available ? 1 : 0))
const sectors = computed(() => publishedFacet(catalog.value, f.value, options.value, 'sector'))
const hours = computed(() => pairedChoices('hours_band', catalog.value, f.value, options.value))
const digits = computed(() => unit(f.value.metric) === 'hour' ? 2 : 0)
const extras = computed(() => facets.filter(key => selected.value[key] &&
    (!p.report.available || !['role','family','region','sector','hours_band','weekly_hours'].includes(key))))
const employee = computed(() => f.value.track === 'employee')
const median = computed(() => medianText(p.report,money,digits.value))
const hasChart = computed(() => Boolean(p.report.available && !p.report.median_band && profile(p.report)))
const heading = computed(() => {
    const metric = f.value.metric
    if (p.report.median_band) return t.value.medianRange + ' · ' + catalog.value.metrics[metric]
    if (!employee.value || metric === 'gross_fte_month') return t.value.median + ' · ' + catalog.value.metrics[metric]
    if (metric.startsWith('tc_')) return ['tc_year','tc_without_mobility_year'].every(k => options.value.metric?.includes(k))
        ? t.value.labelTC : t.value.median + ' · ' + catalog.value.metrics[metric]
    return metric.startsWith('net') ? t.value.labelNet : t.value.labelGross
})
const facetLabel = (k: Facet, filters: Filters) => facetText(catalog.value,filters,k,t.value)
const currentTitle = computed(() => facets.flatMap(key => f.value[key] ? [facetLabel(key,f.value)] : [])[0] || title.value)
const alternatives = computed(() => p.report.alternatives.map(filters => ({
    filters, label: [catalog.value.countries[filters.country].label, ...facets.filter(k => filters[k]).map(k => facetLabel(k,filters))].join(' · ')
})))
function inspectExperience(key: string, value: Summary) {
    if (loading.value) return
    const filters = f.value.experience_years ? f.value : { ...f.value, experience: key }
    detail.value = { ...value, filters, title: facetLabel(filters.experience_years ? 'experience_years' : 'experience', filters) }
}

let request = 0
let checking: AbortController | undefined
onBeforeUnmount(() => checking?.abort())
function visit(next: Filters, by?: Facet, resetScroll = false, notice: MarketNotice = null) {
    checking?.abort()
    marketNotice.value = notice
    detail.value = null
    const id = ++request
    pending.value = next
    loading.value = true
    router.get(path('explore') + asQuery({ ...next, by }), {}, {
        preserveScroll: !resetScroll, preserveState: true,
        only: ['report', 'by', 'rows', 'axes', 'fx', 'catalog', 'post_benefits'],
        onFinish() { if (id === request) { loading.value = false; pending.value = null } },
    })
}
async function update(fields: Partial<Filters>) {
    if (loading.value) return
    const next = updateFilters(f.value, fields, props.value.trackMetrics)
    if (next.country !== f.value.country) {
        loading.value = true
        pending.value = next
        marketNotice.value = null
        const controller = checking = new AbortController()
        const timeout = setTimeout(() => controller.abort('timeout'), 12000)
        try {
            const result = await changeCountry(f.value, next, controller.signal)
            if (!controller.signal.aborted) visit(result.filters, undefined, false, result.notice)
        } catch {
            // A failed availability check is not evidence that a group is absent.
            if (!controller.signal.aborted || controller.signal.reason === 'timeout') visit(next)
        } finally { clearTimeout(timeout) }
        return
    }
    visit(next)
}
function chooseRole(id?: string) {
    void update(id?.startsWith('family:') ? { family: id.slice(7), role: undefined } : { role: id, family: undefined })
}
function reset() {
    visit(clearSelection(selected.value))
}
watch(() => p.report, () => { detail.value = null; how.value = false })
</script>

<template>
    <PrismShell active="explore" :market="selected" :locale-pending="loading" :title="t.title">
        <div class="explore-hero" :class="{ converted: display.code !== native }">
            <div class="wrap">
                <div class="hero-heading">
                    <h1>
                        <FindOption v-if="Object.keys(titleChoices).length" :disabled="loading" :jobs="selected.country" :model-value="titleKey"
                            :options="titleChoices" :placeholder="t.everyone" :details="titleDetails" :family-options="families" @family="id => chooseRole('family:' + id)" :empty-message="t.noPublishedMatch"
                            :label="t.role" :aliases="catalog.roles" allow-empty title @update:model-value="chooseRole" />
                        <span v-else class="break-words min-w-0">{{ title }}</span>
                        <span class="location-phrase"><span class="anchor-word">{{ t.in }}</span>
                        <FindOption v-if="Object.keys(regions).length" :disabled="loading" :model-value="selected.region" :aliases="regionNames"
                            :options="regions" :placeholder="country.label" :empty-message="t.noPublishedMatch"
                            :label="t.region" allow-empty title @update:model-value="region => update({region})" />
                        <span v-else class="break-words min-w-0">{{ country.regions[selected.region || ''] || country.label }}</span></span>
                    </h1>
                    <div class="country-range">
                        <SelectBox plain kind="country" :disabled="loading" :model-value="selected.country" :label="t.country"
                            :options="Object.fromEntries(Object.entries(catalog.countries).map(([k,v]) => [k,v.label]))"
                            @update:model-value="value => update({ country: value })" />
                        <i></i><span><CalendarDays :size="16" />{{ t.last }}</span>
                        <i></i><span v-if="pending && pending.country !== f.country">{{ country.currency }}</span>
                        <SelectBox v-else-if="report.available && Object.keys(currencies).length > 1" v-model="currency" plain :label="t.currency" :options="currencies" />
                        <span v-else>{{ native }}</span>
                    </div>
                </div>
                <div v-if="chooseTrack || report.available || !isCountryDefault(selected)" class="chip-line">
                    <SelectBox v-if="chooseTrack" compact kind="track" :disabled="loading" :model-value="report.available ? selected.track : undefined"
                        :label="t.track" :options="tracks" :placeholder="t.chooseTrack"
                        @update:model-value="track => track && update(trackPatch(track as Track,report))"><BriefcaseBusiness /></SelectBox>
                    <span v-else-if="report.available || selected.track !== 'employee'" class="workplace text-sm font-semibold">
                        <BriefcaseBusiness :size="16" />{{ selected.track === 'employee' ? t.employees : catalog.tracks[selected.track] }}
                    </span>
                    <SelectBox v-if="Object.keys(hours).length" compact :disabled="loading" :model-value="pairedValue('hours_band',selected)" :label="t.hours_band" :options="hours"
                        :empty="t.allHours" @update:model-value="id => update(pairedPatch('hours_band',id))"><Clock3 /></SelectBox>
                    <SelectBox v-if="Object.keys(sectors).length" compact :disabled="loading" :model-value="selected.sector" :label="t.sector" :options="sectors" :empty="t.sectors"
                        @update:model-value="sector => update({sector})"><Factory /></SelectBox>
                    <button v-if="report.available || extras.length" class="select-box select-compact open-filter" type="button" :disabled="loading" aria-haspopup="dialog" @click="filterSheet = true">
                        <SlidersHorizontal />{{ t.filters }}<span v-if="extras.length">{{ extras.length }}</span>
                    </button>
                    <button v-for="key in extras" :key type="button" :disabled="loading" class="selected-chip" @click="update({ [key]:undefined })">
                        {{ facetLabel(key, selected) }} <X :size="14" />
                    </button>
                    <button v-if="selected.include_outliers" type="button" :disabled="loading" class="selected-chip" @click="update({ include_outliers:false })">
                        {{ t.inclusive }} <X :size="14" />
                    </button>
                    <a v-if="report.available" class="jump-list" href="#packages"><ListFilter :size="16" />{{ t.jump }}<ArrowDown :size="14" /></a>
                </div>
                <p v-if="marketNotice" role="status" class="sub mt-3">{{ t[marketNotice] }}</p>
                <div aria-live="polite" class="sr-only">{{ loading ? t.updating : heading + ' ' + (report.available ? median : t.protected) }}</div>
                <div class="pay-hero" :class="{waiting: !report.available}" :aria-busy="loading" :inert="loading">
                    <div v-if="loading" class="amount-loading" aria-hidden="true"><i></i>{{ t.updating }}</div>
                    <section class="earning">
                        <button class="measure-label" type="button" :aria-label="heading + ' · ' + t.numbers" aria-haspopup="dialog" @click="how = true">
                            {{ heading }}<Info :size="16" />
                        </button>
                        <div v-if="report.available" class="salary-line" :class="{ 'long-number': median.length >= 8, 'median-range': report.median_band }"
                            :style="{ '--characters': median.length }">
                            <strong>{{ median }}</strong>
                            <span>/ {{ t[unit(f.metric)] }}</span>
                        </div>
                        <div v-if="report.available" class="evidence">
                            <UsersRound :size="18" />
                            <span>{{ sampleText(report.sample) }} {{ employee ? t.sample : t.packages }}</span>
                        </div>
                        <div v-else class="first-group">
                            <h2>{{ t.protected }}</h2>
                            <p>{{ chooseTrack ? t.availableTracks : t.waiting }}</p>
                        </div>
                        <MetricChooser :filters="f" :options @select="metric => update({metric})" />
                        <button v-if="display.code !== native" type="button" class="exchange" aria-haspopup="dialog" @click="how = true">
                            {{ t.approx }} · ECB · {{ fixingDate }}<Info :size="14" />
                        </button>
                        <div v-if="report.available" class="row flex-wrap group-actions">
                            <Link class="btn solid large compare-button" :href="path('compare') + asQuery(f)">{{ t.compare }} <ArrowUpRight :size="18" /></Link>
                            <button type="button" class="text-action" aria-haspopup="dialog" @click="detail = { ...report, title: currentTitle }">
                                {{ t.profileAction }} <ArrowRight :size="16" />
                            </button>
                        </div>
                        <div v-else class="first-actions">
                            <Link class="btn solid" :href="path('compare') + asQuery(f)">{{ t.reviewPay }} <ArrowUpRight :size="17" /></Link>
                            <a class="text-action" :href="action('share') + asQuery({country:f.country,track:f.track})"><Plus :size="17" /> {{ t.share }}</a>
                        </div>
                    </section>
                    <MedianRange v-if="report.available && report.median_band" :band="report.median_band" :digits />
                    <div v-else-if="hasChart" class="visual">
                        <Distribution :data="report" :digits />
                    </div>
                    <div v-else class="unpublished">
                        <span class="haze-mark" aria-hidden="true"><i v-for="n in 9" :key="n" :style="{ height: (100-Math.abs(5-n)*16)+'%' }"></i></span>
                        <h2>{{ report.available ? report.p25 === null ? t.limited : t.tied : alternatives.length ? t.wider : t.groupPrivacy }}</h2>
                        <div v-if="report.available && report.p25 !== null" class="row num flex-wrap">
                            <strong>P25 · {{ money(report.p25, digits) }}</strong>
                            <strong>P75 · {{ money(report.p75, digits) }}</strong>
                        </div>
                        <p v-if="!report.available && !alternatives.length">{{ t.smallGroup }}</p>
                        <div v-if="alternatives.length" class="wider">
                            <button v-for="option in alternatives" :key="option.label" type="button" @click="visit(option.filters)">{{ option.label }} <ArrowRight :size="15" /></button>
                        </div>
                        <button v-if="!report.available && !isCountryDefault(f) && !alternatives.some(item => !hasFilters(item.filters))"
                            type="button" class="text-action" @click="reset">{{ hasFilters(f) ? t.reset : t.resetMeasure }}</button>
                    </div>
                </div>
            </div>
        </div>
        <div class="result-sections" :inert="loading" :aria-busy="loading">
            <PayRanges v-if="report.available" :report :digits @inspect="inspectExperience" />
            <PayList :report :rows :digits :axes :by :loading @inspect="row => { if (!loading) detail = row }" @axis="key => visit(f, key)" @filters="filterSheet = true" @reset="reset" />
        </div>
        <FilterSheet v-model:open="filterSheet" :filters="f" :report @apply="(next, notice) => visit(next, undefined, false, notice)" />
        <PackageDetail v-model:detail="detail" :digits :current="f" :period="report.period" @explore="filters => visit(filters, undefined, true)" />
        <Sheet v-model:open="how" :title="t.numbers" :description="catalog.metrics[f.metric]">
            <div class="stack">
                <template v-if="report.median_band">
                    <p>{{ t.medianRangeMeaning }}</p>
                    <p>{{ t.medianRangeHelp }}</p>
                </template>
                <p v-else>{{ t.howBody }}</p>
                <p v-if="display.code !== native" class="sub">{{ t.conversion }} · ECB {{ fixingDate }} · {{ rateLabel(display,native,locale) }}</p>
                <p v-if="f.metric.startsWith('net')" class="sub">{{ t.netBody }}</p>
                <dl>
                    <div v-if="report.median_band" class="between stat-line flex-wrap">
                        <dt>{{ t.medianRange }}</dt><dd class="num">{{ median }}</dd>
                    </div>
                    <template v-for="key in percentiles" :key>
                        <div v-if="report[key] !== null" class="between stat-line">
                            <dt>{{ key.toUpperCase() }} {{ key === 'p50' ? ' · ' + t.median : '' }}</dt>
                            <dd class="num">{{ money(report[key], digits) }}</dd>
                        </div>
                    </template>
                </dl>
                <p class="sub">{{ f.include_outliers ? t.inclusive : t.normal }}</p>
                <p v-if="report.period" class="sub">{{ month(report.period.from) }} – {{ month(report.period.to) }}</p>
                <Link :href="path('method')" class="text-action justify-self-start">{{ t.how }} <ArrowRight /></Link>
            </div>
        </Sheet>
    </PrismShell>
</template>
