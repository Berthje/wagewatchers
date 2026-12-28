<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import {
    ArrowDownRight, ArrowUpRight, BriefcaseBusiness, Building2, ChevronDown, GraduationCap, Laptop,
    MoveRight, NotebookPen, Scale,
} from '@lucide/vue'
import BenefitList from '@/components/BenefitList.vue'
import SelectBox from '@/components/SelectBox.vue'
import { wrapped } from '@/copy/wrapped'
import { unit } from '@/lib/filters'
import type { Filters, Track } from '@/lib/types'
import { shortBenefit, useUI } from '@/lib/ui'
import { curve } from '@/lib/wrapped/curve'
import { change, countryComparison, formatBand, formatChange, pointChanges, type Edition } from '@/lib/wrapped/data'

const p = defineProps<{ report: Edition, busy: boolean, scope: string[] }>()
const emit = defineEmits<{ update: [fields: Partial<Filters>] }>()
const { t, catalog, props, money, locale } = useUI(wrapped)
const f = computed(() => p.report.filters)
const market = computed(() => catalog.value.countries[f.value.country])
const name = computed(() => market.value.label)
const track = computed(() => catalog.value.tracks[f.value.track])
const measure = computed(() => catalog.value.metrics[f.value.metric])
const group = computed(() => p.scope.length ? p.scope.join(' · ') : t.value.allRoles)
const countries = computed(() => Object.fromEntries(Object.entries(catalog.value.countries).map(([code, area]) => [code, area.label])))
const metrics = computed(() => Object.fromEntries(props.value.trackMetrics[f.value.track].map(code => [code, catalog.value.metrics[code]])))
const cost = (value: number | null, metric = f.value.metric) => money(value, unit(metric) === 'hour' ? 2 : 0, market.value.currency)
const band = (value: string | null) => formatBand(value, locale.value)
const arrow = (n: number) => n > 0 ? ArrowUpRight : n < 0 ? ArrowDownRight : MoveRight
const years = computed(() => [
    {year: p.report.year, data: p.report},
    ...(p.report.previous ? [{year: p.report.year - 1, data: p.report.previous}] : []),
])
const top = computed(() => Math.max(1, ...years.value.map(row => row.data.p50 || 0)))
const icons = { employee: BriefcaseBusiness, freelance_sole_trader: Laptop, freelance_company: Building2, student: NotebookPen, stipend_fellowship: GraduationCap, regulated_fee: Scale }
const work = computed(() => (Object.keys(icons) as Track[]).flatMap(code => {
    const data = p.report.tracks[code]
    return data?.p50 != null ? [{code, data, label: catalog.value.tracks[code]}] : []
}))
const peers = computed(() => p.report.available && !p.scope.length
    ? countryComparison(p.report.countries, catalog.value, f.value.country) : [])
const extras = computed(() => Object.entries(p.report.countries)
    .filter(([,data]) => Object.keys(data.benefits).length))
const changes = computed(() => pointChanges(p.report, p.report.previous))
const pairs = computed(() => (p.report.work_pairs || []).filter(c => c.onsite.p50 != null && c.remote.p50 != null).map(c => ({
    ...c, delta: change(c.remote.p50, c.onsite.p50),
    name: [catalog.value.families[c.family], catalog.value.experience[c.experience], catalog.value.hours_band[c.hours_band]].join(' · '),
})))
const sections = ['experience','age','education'] as const
const axis = ref<typeof sections[number]>('experience')
const plots = computed(() => ({
    experience: curve(catalog.value.experience, p.report.by_experience),
    age: curve(catalog.value.age, p.report.by_age),
    education: curve(catalog.value.education, p.report.by_education, 'categorical'),
}))
const enabled = computed(() => sections.filter(code => plots.value[code].points.length))
watch(enabled, available => {
    if (available.length && !available.includes(axis.value)) axis.value = available[0]
}, {immediate: true})
const plot = computed(() => plots.value[axis.value])
const plotTitle = computed(() => enabled.value.length > 1 ? t.value.different : {
    experience: t.value.byExperience, age: t.value.byAge, education: t.value.byEducation,
}[axis.value])
const quartiles = computed(() => plot.value.points.some(row => row.lower != null && row.upper != null))
</script>

<template>
    <div class="stories wrap">
        <header class="overview">
            <div>
                <p class="overline">{{ t.months }} {{ report.year }}</p>
                <h2>{{ t.story }}</h2>
            </div>
            <div class="selectors">
                <SelectBox kind="country" compact :label="t.country" :options="countries" :model-value="f.country"
                    :disabled="busy" @update:model-value="country => country && emit('update', {country})" />
                <SelectBox kind="track" compact :label="t.track" :options="catalog.tracks" :model-value="f.track"
                    :disabled="busy" @update:model-value="code => code && emit('update', {track: code as Track, metric: code === 'employee' ? 'gross_year' : props.trackMetrics[code as Track][0]})" />
                <SelectBox compact :label="t.measure" :options="metrics" :model-value="f.metric"
                    :disabled="busy" @update:model-value="metric => metric && emit('update', {metric})" />
            </div>
        </header>

        <section v-if="report.available" class="shift">
            <div class="big">
                <p>{{ t.median }} · {{ measure }}</p>
                <h3 class="num">{{ cost(report.p50) }}</h3>
                <p v-if="report.change_percent !== null" class="delta num">
                    <b><component :is="arrow(report.change_percent)" :size="17" />{{ formatChange(report.change_percent, locale) }}</b>
                    {{ t.vs }} {{ report.year - 1 }}
                </p>
                <p class="sub">{{ name }} · {{ track }} · {{ group }}</p>
            </div>
            <div v-if="years.length > 1" class="years num">
                <div v-for="({year,data}, i) in years" :key="year" :class="{prior: i > 0}">
                    <div class="between"><strong>{{ year }}</strong><b>{{ cost(data.p50) }}</b></div>
                    <div class="rail" aria-hidden="true"><div :style="{width: 100 * (data.p50 || 0) / top + '%'}"></div></div>
                    <small>{{ band(data.sample) }} {{ t.qualifying }}</small>
                </div>
                <p class="sub">{{ report.change_percent === null ? t.first : t.approx }}</p>
            </div>
            <div v-else class="sample-size">
                <b class="num">{{ band(report.sample) }}</b>
                <p>{{ t.qualifying }} · {{ report.year }}</p>
                <p class="sub">{{ t.first }}</p>
            </div>
        </section>
        <section v-else class="empty">
            <h3>{{ t.noData }}</h3>
            <p class="sub">{{ name }} · {{ track }} · {{ measure }} · {{ group }}</p>
            <p class="sub">{{ t.unavailable }}</p>
        </section>

        <section v-if="work.length > 1" class="chapter">
            <header>
                <p class="kicker"><i class="flag" :class="'flag-' + f.country" aria-hidden="true"></i> {{ name }} · {{ t.allRoles }}</p>
                <h3>{{ t.work }}</h3>
                <p class="sub">{{ t.separate }}</p>
            </header>
            <div class="arrangements">
                <div v-for="row in work" :key="row.code" class="arrangement">
                    <h4><span class="symbol"><component :is="icons[row.code]" :size="18" /></span>{{ row.label }}</h4>
                    <p class="num quote">{{ cost(row.data.p50, row.data.metric) }}</p>
                    <div class="basis">{{ t.median }} · {{ catalog.metrics[row.data.metric] }}</div>
                    <p class="num"><small>{{ band(row.data.sample) }} {{ t.qualifying }}</small></p>
                    <div v-if="row.data.previous" class="prior-work num">
                        <p>{{ report.year - 1 }} · {{ cost(row.data.previous.p50, row.data.metric) }}
                            <b v-if="row.data.change_percent !== null">{{ formatChange(row.data.change_percent, locale) }}</b>
                        </p>
                        <small>{{ band(row.data.previous.sample) }} {{ t.qualifying }}</small>
                    </div>
                </div>
            </div>
        </section>
        <section v-else-if="peers.length" class="chapter">
            <header>
                <p class="kicker">{{ track }} · {{ measure }}</p>
                <h3>{{ t.byCountry }}</h3>
                <p class="sub">{{ t.countryBasis.replace('{currency}', market.currency) }}</p>
            </header>
            <dl class="country-pay">
                <div v-for="row in peers" :key="row.iso" class="country-row" :class="{ prior: row.iso !== f.country }">
                    <dt><i class="flag" :class="'flag-' + row.iso" aria-hidden="true"></i>{{ row.name }}</dt>
                    <dd class="amount num">
                        <div class="rail" aria-hidden="true"><div :style="{width: row.width + '%'}"></div></div>
                        <b><span class="sr-only">{{ t.median }} · </span>{{ cost(row.median) }}</b>
                    </dd>
                    <dd class="num"><small>{{ band(row.sample) }} {{ t.qualifying }}</small></dd>
                </div>
            </dl>
        </section>

        <section v-if="extras.length" class="chapter">
            <header>
                <p class="kicker">{{ track }} · {{ measure }}</p>
                <h3>{{ t.benefits }}</h3>
                <p class="sub">{{ t.benefitsNote }}</p>
            </header>
            <div class="country-benefits">
                <div v-for="[iso, data] in extras" :key="iso" class="benefits">
                    <h4><i class="flag" :class="'flag-' + iso" aria-hidden="true"></i>{{ countries[iso] }}</h4>
                    <BenefitList :data :country="iso" />
                </div>
            </div>
            <details v-if="changes.length">
                <summary>{{ name }} · {{ t.changePoints }}<ChevronDown :size="16" /></summary>
                <table class="num">
                    <caption class="sr-only">{{ name }} · {{ t.benefits }} · {{ t.known }}</caption>
                    <thead><tr><th scope="col">{{ t.benefits }}</th><th scope="col">{{ report.year - 1 }}</th><th scope="col">{{ report.year }}</th><th scope="col">{{ t.changePoints }}</th></tr></thead>
                    <tbody>
                        <tr v-for="row in changes" :key="row.code">
                            <th scope="row">{{ shortBenefit(catalog.packs[f.country].benefits[row.code].label) }}</th>
                            <td>{{ row.previous }}%<small>{{ band(row.priorSample) }}</small></td>
                            <td>{{ row.value }}%<small>{{ band(row.sample) }}</small></td>
                            <td>{{ formatChange(row.points, locale, false) }}</td>
                        </tr>
                    </tbody>
                </table>
            </details>
        </section>

        <section v-if="enabled.length" class="chapter">
            <div class="plot-title">
                <header>
                    <p class="kicker">{{ name }} · {{ track }} · {{ group }}</p>
                    <h3>{{ plotTitle }}</h3>
                    <p class="sub">{{ measure }}</p>
                </header>
                <div v-if="enabled.length > 1" class="segments" role="group" :aria-label="t.different">
                    <button v-for="code in enabled" :key="code" :aria-pressed="axis === code" @click="axis = code">{{ t[code] }}</button>
                </div>
            </div>
            <div v-if="plot.points.length > 1" class="plot" aria-hidden="true">
                <div class="key"><span>{{ t.median }}</span><span v-if="quartiles">{{ t.middle }}</span></div>
                <div class="graph num">
                    <span v-for="i in [0,.5,1]" :key="i" class="line" :style="{bottom: i * 100 + '%'}">
                        <span>{{ cost(i * plot.ceiling) }}</span>
                    </span>
                    <svg viewBox="0 0 100 100" preserveAspectRatio="none">
                        <path v-if="plot.ribbons" :d="plot.ribbons" class="ribbon" />
                        <path v-if="plot.strokes" :d="plot.strokes" class="curve" vector-effect="non-scaling-stroke" />
                    </svg>
                    <template v-for="point in plot.points" :key="point.code">
                        <span v-if="point.upper != null && point.lower != null" class="quartile"
                            :style="{left: point.x + '%', top: point.upper + '%', height: point.lower - point.upper + '%'}"></span>
                        <span v-if="point.mid !== null" class="dot" :style="{left: point.x + '%', top: point.mid + '%'}"></span>
                    </template>
                </div>
                <div class="scale num" :style="{gridTemplateColumns: 'repeat(' + plot.points.length + ', minmax(0, 1fr))'}">
                    <span v-for="(point,i) in plot.points" :key="point.code">
                        <span class="index">{{ i + 1 }}</span><span class="axis-name">{{ point.label }}</span><b>{{ cost(point.value?.p50 ?? null) }}</b>
                    </span>
                </div>
            </div>
            <table class="num bands">
                <caption class="sr-only">{{ name }} · {{ track }} · {{ measure }} · {{ t[axis] }}</caption>
                <thead>
                    <tr><th scope="col">{{ t[axis] }}</th><th scope="col">{{ t.median }}</th>
                        <th v-if="quartiles" scope="col">{{ t.middle }}</th><th scope="col">{{ t.qualifying }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(point,i) in plot.points" :key="point.code">
                        <th scope="row"><span v-if="plot.points.length > 1" class="index" aria-hidden="true">{{ i + 1 }}</span>{{ point.label }}</th>
                        <template v-if="point.value">
                            <td>{{ cost(point.value.p50) }}</td>
                            <td v-if="quartiles">
                                <template v-if="point.lower != null && point.upper != null">
                                    {{ cost(point.value.p25) }} <span>–</span> {{ cost(point.value.p75) }}
                                </template>
                                <template v-else><span aria-hidden="true">—</span><span class="sr-only">{{ t.unpublished }}</span></template>
                            </td>
                            <td>{{ band(point.value.sample) }}</td>
                        </template>
                        <td v-else :colspan="quartiles ? 3 : 2"><small>{{ t.unpublished }}</small></td>
                    </tr>
                </tbody>
            </table>
            <p class="sub">{{ t.differences }}</p>
        </section>

        <section v-if="f.track === 'employee' && report.available && pairs.length" class="chapter">
            <header>
                <p class="kicker">{{ name }} · {{ measure }}</p>
                <h3>{{ t.locationWork }}</h3>
                <p class="sub">{{ t.controlled }}</p>
            </header>
            <table class="num">
                <caption class="sr-only">{{ t.median }} · {{ t.qualifying }}</caption>
                <thead>
                    <tr><th scope="col">{{ t.selected }}</th><th scope="col">{{ catalog.work_mode.onsite }}</th>
                        <th scope="col">{{ catalog.work_mode.remote }}</th>
                        <th scope="col">{{ catalog.work_mode.remote }} {{ t.vs }} {{ catalog.work_mode.onsite }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in pairs" :key="row.name">
                        <th scope="row">{{ row.name }}</th>
                        <td>{{ cost(row.onsite.p50) }}<small>{{ band(row.onsite.sample) }}</small></td>
                        <td>{{ cost(row.remote.p50) }}<small>{{ band(row.remote.sample) }}</small></td>
                        <td>{{ row.delta == null ? '—' : formatChange(row.delta, locale) }}</td>
                    </tr>
                </tbody>
            </table>
        </section>
    </div>
</template>

<style scoped src="./stories.css"></style>
