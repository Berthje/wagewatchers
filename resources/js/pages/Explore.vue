<script setup lang="ts">
import { computed, provide, ref, watch } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import { ArrowDown, ArrowRight, ArrowUpRight, BriefcaseBusiness, CalendarDays, ChevronDown, Clock3, Factory, Info, ListFilter, Plus, SlidersHorizontal, UsersRound, X } from '@lucide/vue'
import { explore } from '@/copy/explore'
import { useUI, asQuery } from '@/lib/ui'
import { choices, facets, facetText, unit, updateFilters } from '@/lib/filters'
import type { Facet, Filters, Groups, Report, Summary, Track } from '@/lib/types'
import { profile, percentiles } from '@/lib/distribution'
import { currencyContext, nativeDisplay, rateLabel, type Fixing } from '@/lib/displayCurrency'
import PrismShell from '@/components/PrismShell.vue'
import FindOption from '@/components/FindOption.vue'
import SelectBox from '@/components/SelectBox.vue'
import FilterSheet from '@/components/FilterSheet.vue'
import MetricChooser from '@/components/MetricChooser.vue'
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
const { t, path, action, catalog, props, money, month, locale } = useUI(explore, display)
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
const country = computed(() => catalog.value.countries[selected.value.country])
const regionNames = computed(() => Object.fromEntries(Object.entries(country.value.regionAliases || {}).map(([k,aliases]) => [k,{aliases}])))
const title = computed(() => catalog.value.roles[selected.value.role || '']?.label || catalog.value.families[selected.value.family || ''] || t.value.everyone)
const titleChoices = computed(() => choices(catalog.value, { ...selected.value, family: undefined }, 'role'))
const digits = computed(() => unit(f.value.metric) === 'hour' ? 2 : 0)
const extras = computed(() => facets.filter(key => !['role','region','sector','hours_band'].includes(key) && selected.value[key]))
const employee = computed(() => f.value.track === 'employee')
const hasChart = computed(() => Boolean(p.report.available && profile(p.report)))
const heading = computed(() => {
    const metric = f.value.metric
    if (!employee.value || metric === 'gross_fte_month') return t.value.median + ' · ' + catalog.value.metrics[metric]
    if (metric.startsWith('tc_')) return t.value.labelTC
    return metric.startsWith('net') ? t.value.labelNet : t.value.labelGross
})
const facetLabel = (k: Facet, filters: Filters) => facetText(catalog.value,filters,k,t.value)
const alternatives = computed(() => p.report.alternatives.map(filters => ({
    filters, label: [catalog.value.countries[filters.country].label, ...facets.filter(k => filters[k]).map(k => facetLabel(k,filters))].join(' · ')
})))
function inspectExperience(key: string, value: Summary) {
    if (loading.value) return
    const filters = f.value.experience_years ? f.value : { ...f.value, experience: key }
    detail.value = { ...value, filters, title: facetLabel(filters.experience_years ? 'experience_years' : 'experience', filters) }
}

let request = 0
function visit(next: Filters, by?: Facet, resetScroll = false) {
    detail.value = null
    const id = ++request
    pending.value = next
    loading.value = true
    router.get(path('explore') + asQuery({ ...next, by }), {}, {
        preserveScroll: !resetScroll, preserveState: true,
        only: ['report', 'by', 'rows', 'axes', 'fx', 'catalog'],
        onFinish() { if (id === request) { loading.value = false; pending.value = null } },
    })
}
function update(fields: Partial<Filters>) {
    const next = updateFilters(selected.value, fields, props.value.trackMetrics)
    visit(next)
}
function chooseRole(role?: string) {
    update({ role, family: undefined })
}
function reset() {
    const { country, metric, track } = selected.value
    visit({ country, metric, track, include_outliers: false })
}
watch(() => p.report, () => { detail.value = null; how.value = false })
</script>

<template>
    <PrismShell active="explore" :market="selected" :locale-pending="loading" :title="t.title">
        <div class="explore-hero" :class="{ converted: display.code !== native }">
            <div class="wrap">
                <div class="hero-heading">
                    <h1>
                        <FindOption :jobs="selected.country" :model-value="selected.role" :options="titleChoices" :placeholder="selected.family ? title : t.everyone"
                            :label="t.role" :aliases="catalog.roles" allow-empty title @update:model-value="chooseRole" />
                        <span class="location-phrase"><span class="anchor-word">{{ t.in }}</span>
                        <FindOption :disabled="loading" :model-value="selected.region" :aliases="regionNames" :options="choices(catalog,selected,'region')" :placeholder="country.label"
                            :label="t.region" allow-empty title @update:model-value="region => update({region})" /></span>
                    </h1>
                    <div class="country-range">
                        <SelectBox plain kind="country" :model-value="selected.country" :label="t.country"
                            :options="Object.fromEntries(Object.entries(catalog.countries).map(([k,v]) => [k,v.label]))"
                            @update:model-value="value => update({ country: value })" />
                        <i></i><span><CalendarDays :size="16" />{{ t.last }}</span>
                        <i></i><span v-if="pending && pending.country !== f.country">{{ country.currency }}</span>
                        <SelectBox v-else-if="Object.keys(currencies).length > 1" v-model="currency" plain :label="t.currency" :options="currencies" />
                        <span v-else>{{ native }}</span>
                    </div>
                </div>
                <div class="chip-line">
                    <SelectBox compact kind="track" :model-value="selected.track" :label="t.track" :options="{...catalog.tracks, employee:t.employees}"
                        @update:model-value="track => update({track:track as Track})"><BriefcaseBusiness /></SelectBox>
                    <SelectBox v-if="selected.track === 'employee'" compact :model-value="selected.hours_band" :label="t.hours_band" :options="catalog.hours_band"
                        :empty="t.allHours" @update:model-value="hours_band => update({hours_band})"><Clock3 /></SelectBox>
                    <SelectBox compact :model-value="selected.sector" :label="t.sector" :options="catalog.sector" :empty="t.sectors"
                        @update:model-value="sector => update({sector})"><Factory /></SelectBox>
                    <button class="select-box select-compact open-filter" type="button" :disabled="loading" aria-haspopup="dialog" @click="filterSheet = true">
                        <SlidersHorizontal />{{ t.filters }}<span v-if="extras.length">{{ extras.length }}</span>
                    </button>
                    <button v-for="key in extras" :key type="button" class="selected-chip" @click="update({ [key]:undefined })">
                        {{ facetLabel(key, selected) }} <X :size="14" />
                    </button>
                    <button v-if="selected.include_outliers" type="button" class="selected-chip" @click="update({ include_outliers:false })">
                        {{ t.inclusive }} <X :size="14" />
                    </button>
                    <a class="jump-list" href="#packages"><ListFilter :size="16" />{{ t.jump }}<ArrowDown :size="14" /></a>
                </div>
                <div aria-live="polite" class="sr-only">{{ loading ? t.updating : heading + ' ' + (report.available ? money(report.p50,digits) : t.protected) }}</div>
                <div class="pay-hero" :class="{waiting: !report.available}" :aria-busy="loading" :inert="loading">
                    <div v-if="loading" class="amount-loading" aria-hidden="true"><i></i>{{ t.updating }}</div>
                    <section class="earning">
                        <button class="measure-label" type="button" :aria-label="heading + ' · ' + t.numbers" aria-haspopup="dialog" @click="how = true">
                            {{ heading }}<Info :size="16" />
                        </button>
                        <div v-if="report.available" class="salary-line" :class="{ 'long-number': money(report.p50, digits).length >= 8 }"
                            :style="{ '--characters': money(report.p50, digits).length }">
                            <strong>{{ money(report.p50, digits) }}</strong>
                            <span>/ {{ t[unit(f.metric)] }}</span>
                        </div>
                        <div v-if="report.available" class="evidence">
                            <UsersRound :size="18" />
                            <span>{{ report.sample }} {{ employee ? t.sample : t.packages }}</span>
                        </div>
                        <div v-else class="first-group">
                            <h2>{{ t.protected }}</h2>
                            <p>{{ t.waiting }}</p>
                        </div>
                        <MetricChooser :filters="selected" @select="metric => update({metric})" />
                        <button v-if="display.code !== native" type="button" class="exchange" aria-haspopup="dialog" @click="how = true">
                            {{ t.approx }} · ECB · {{ fixingDate }}<Info :size="14" />
                        </button>
                        <Link v-if="report.available" class="btn solid large compare-button" :href="path('compare') + asQuery(f)">{{ t.compare }} <ArrowUpRight :size="18" /></Link>
                        <div v-else class="first-actions">
                            <Link class="btn solid" :href="path('compare') + asQuery(f)">{{ t.reviewPay }} <ArrowUpRight :size="17" /></Link>
                            <a class="text-action" :href="action('share') + asQuery({country:f.country,track:f.track})"><Plus :size="17" /> {{ t.share }}</a>
                        </div>
                    </section>
                    <div v-if="hasChart" class="visual">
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
                        <button v-if="!report.available && facets.some(k => f[k])" type="button" class="text-action" @click="reset">{{ t.reset }}</button>
                    </div>
                </div>
            </div>
        </div>
        <div class="result-sections" :inert="loading" :aria-busy="loading">
            <PayRanges v-if="report.available" :report :digits @inspect="inspectExperience" />
            <PayList :report :rows :digits :axes :by :loading @inspect="row => { if (!loading) detail = row }" @axis="key => visit(f, key)" @filters="filterSheet = true" @reset="reset" />
        </div>
        <FilterSheet v-model:open="filterSheet" :filters="selected" @apply="next => visit(next)" />
        <PackageDetail v-model:detail="detail" :digits @explore="filters => visit(filters, undefined, true)" />
        <Sheet v-model:open="how" :title="t.numbers" :description="catalog.metrics[f.metric]">
            <div class="stack">
                <p>{{ t.howBody }}</p>
                <p v-if="display.code !== native" class="sub">{{ t.conversion }} · ECB {{ fixingDate }} · {{ rateLabel(display,native,locale) }}</p>
                <p v-if="f.metric.startsWith('net')" class="sub">{{ t.netBody }}</p>
                <dl>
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
