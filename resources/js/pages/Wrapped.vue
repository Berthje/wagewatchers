<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import { ArrowRight, ArrowUpRight, Check, Copy, Plus, Share2, X } from '@lucide/vue'
import PrismShell from '@/components/PrismShell.vue'
import SelectBox from '@/components/SelectBox.vue'
import Sheet from '@/components/Sheet.vue'
import AnnualStories from '@/components/wrapped/AnnualStories.vue'
import Globe from '@/components/wrapped/Globe.vue'
import { wrapped } from '@/copy/wrapped'
import { choices, facets, updateFilters } from '@/lib/filters'
import type { Filters, Track } from '@/lib/types'
import { asQuery, useUI } from '@/lib/ui'
import { cleanScope, editionLink, formatBand, type Edition } from '@/lib/wrapped/data'

const p = defineProps<{ report: Edition }>()
const { t, path, action, props, catalog, locale } = useUI(wrapped)
const f = computed(() => p.report.filters)
const title = computed(() => t.value.title + ' ' + p.report.year)
const countryCount = computed(() => Object.keys(p.report.countries).length)
const years = computed(() => Object.fromEntries([...new Set([p.report.year, ...p.report.years, props.value.edition])].map(year => [year, String(year)])))
const scope = computed(() => facets.flatMap(key => {
    const code = f.value[key]
    return code ? [choices(catalog.value, f.value, key)[code]] : []
}).filter(Boolean))
const special = computed(() => !['employee', 'freelance_sole_trader', 'freelance_company'].includes(f.value.track))
const busy = ref(false)
const shareLink = computed(() => editionLink(props.value.site, locale.value, p.report.year))
const copying = ref(false), copied = ref(false)
const input = ref<HTMLInputElement>()
watch(shareLink, () => { copied.value = false; copying.value = false })

async function copyLink() {
    try {
        await navigator.clipboard.writeText(shareLink.value)
        copied.value = true
    } catch {
        input.value?.select()
    }
}
async function share() {
    copied.value = false
    if (navigator.share) {
        try {
            await navigator.share({ title: title.value, url: shareLink.value })
            return
        } catch (e) {
            if (e instanceof Error && e.name === 'AbortError') return
        }
    }
    copying.value = true
}
function visit(filters: Filters, year = p.report.year) {
    if (busy.value) return
    const { year: _edition, ...query } = filters as Filters & { year?: number }
    busy.value = true
    router.get(path('wrapped/' + year) + asQuery(query), {}, {
        preserveState: true, preserveScroll: true, only: ['report'],
        onFinish() { busy.value = false },
    })
}
function update(fields: Partial<Filters>) {
    visit(updateFilters(f.value, fields, props.value.trackMetrics))
}
function switchTrack(track: Track) {
    if (track === f.value.track) return
    const metric = track === 'employee' ? 'gross_year'
        : f.value.metric === 'hour_rate' ? 'hour_rate' : 'day_rate'
    update({ track, metric })
}
</script>

<template>
    <PrismShell active="wrapped" :title :description="t.intro">
        <article class="edition" :aria-busy="busy">
            <div class="opening">
                <header class="masthead wrap">
                    <div class="headline">
                        <h1>{{ t.title }} <span class="sr-only">{{ report.year }}</span></h1>
                        <SelectBox v-if="Object.keys(years).length > 1" class="year" plain order="descending" :label="t.edition + ' · ' + report.year"
                            :options="years" :disabled="busy" :model-value="String(report.year)"
                            @update:model-value="year => year && visit(f, Number(year))" />
                        <span v-else class="year ink-year" aria-hidden="true">{{ report.year }}</span>
                    </div>
                    <div class="intro">
                        <span>{{ t.months }}</span>
                        <span v-if="report.map_submission_band">{{ formatBand(report.map_submission_band, locale) }} {{ t.submissionWord }}</span>
                        <span v-if="countryCount">{{ countryCount }} {{ countryCount === 1 ? t.countryWord : t.countriesWord }}</span>
                    </div>
                    <div v-if="scope.length || f.include_outliers || special" class="scope">
                        <span v-if="special">{{ catalog.tracks[f.track] }}</span>
                        <span v-if="f.include_outliers">{{ t.in }}</span>
                        <button v-if="scope.length" :aria-label="t.clear" :disabled="busy" @click="visit(cleanScope(f))">{{ scope.join(' · ') }} <X :size="14" /></button>
                    </div>
                    <button class="share icon-button" :title="t.share" :aria-label="t.share" aria-haspopup="dialog" @click="share"><Share2 /></button>
                </header>
                <Globe :report :busy @track="switchTrack" />
            </div>

            <AnnualStories :report :busy :scope @update="update" />

            <section class="method wrap">
                <div>
                    <h2>{{ t.how }}</h2>
                    <p class="sub">{{ t.methodBody }} {{ t.scaleNote }}</p>
                    <p class="sub">{{ f.include_outliers ? t.in : t.out }} · {{ t.months }} {{ report.year }}</p>
                    <Link :href="path('method')" class="text-action">{{ t.method }} <ArrowUpRight /></Link>
                </div>
                <div class="join">
                    <h2>{{ t.join }}</h2>
                    <a class="btn primary" :href="action('share')"><Plus :size="17" />{{ t.contribute }}</a>
                    <Link class="text-action" :href="path('explore')">{{ t.explore }} <ArrowRight /></Link>
                </div>
            </section>
            <p class="credits wrap">
                {{ t.mapCredit }} · <a href="https://www.naturalearthdata.com/about/terms-of-use/" rel="noreferrer">Natural Earth</a>
                / <a href="https://github.com/topojson/world-atlas" rel="noreferrer">world-atlas</a>
                · {{ t.centres }} · <a href="https://www.geonames.org/export/" rel="noreferrer">GeoNames</a>
                (<a href="https://creativecommons.org/licenses/by/4.0/" rel="noreferrer">CC BY 4.0</a>)
            </p>
        </article>
        <span class="sr-only" role="status">{{ busy ? t.updating : '' }}</span>
        <Sheet v-model:open="copying" :title="t.share" :description="t.copyHelp" compact>
            <div class="stack">
                <input ref="input" class="field-input" type="url" :aria-label="t.edition" :value="shareLink" readonly @focus="input?.select()" />
                <button class="btn primary" @click="copyLink">
                    <component :is="copied ? Check : Copy" :size="17" />
                    <span role="status">{{ copied ? t.copied : t.copy }}</span>
                </button>
            </div>
        </Sheet>
    </PrismShell>
</template>

<style scoped>
.opening {
    background:
        linear-gradient(transparent 46%, var(--paper) 79%),
        radial-gradient(ellipse at 85% 22%, light-dark(#dffcf5,#153139) 0%, transparent 36%),
        radial-gradient(ellipse at 103% 50%, light-dark(#e0efff,#1e2949) 1%, transparent 48%),
        radial-gradient(ellipse at 3% 52%, light-dark(#ffe7df,#3e2839) 0%, transparent 30%),
        radial-gradient(ellipse at 11% 22%, light-dark(#e9e3ff,#332b52) 1%, transparent 44%),
        linear-gradient(180deg, light-dark(#fcfdff,#17172c), var(--paper) 84%);
}
.masthead { position: relative; text-align: center; padding-block: clamp(29px, 4.65svh, 64px) 24px; }
.headline, .intro, .scope, .scope button { display: flex; justify-content: center; align-items: center; }
.headline { gap: .29em; font-size: clamp(38px, 4.55vw, 68px); font-weight: 780; line-height: 1.15; align-items: baseline; }
h1 { font-size: inherit; letter-spacing: -.057em; word-spacing: .045em; font-weight: inherit; }
.headline :deep(.year) { line-height: 1.19; font-size: 1.11em; font-weight: 800; letter-spacing: -.067em; color: var(--violet); gap: .1em; }
.headline :deep(.year .select-caption), .ink-year {
    background: linear-gradient(109deg, light-dark(#6843f2,#aba0ff) 8%, light-dark(#3965dd,#94b4ff) 38%, light-dark(#037f97,#5de2de) 70%, light-dark(#009879,#5feaba) 100%);
    color: transparent; background-clip: text; padding: 0 .06em .02em 0; margin-right: -.04em;
}
.headline :deep(.year svg) { color: var(--copy); width: .3em; height: .3em; }
.intro { gap: 7px 12px; color: var(--muted); font-weight: 585; font-size: clamp(14px, 1.28vw, 17px); margin-top: 7px; flex-wrap: wrap; }
.intro span { display: inline-flex; align-items: center; gap: 12px; }
.intro span + span::before { content: ''; width: 3px; height: 3px; background: var(--muted); border-radius: 50%; }
.share { position: absolute; top: clamp(44px, 6.5svh, 79px); right: 0; width: 43px; height: 43px; border-color: var(--edge); box-shadow: 0 3px 6px #28234908; }
.scope { margin: 15px auto 0; gap: 10px 15px; flex-wrap: wrap; font-size: 13px; font-weight: 645; }
.scope button { color: var(--violet); padding: 8px 13px; gap: 7px; background: var(--tint); border-radius: 25px; }
.method, .credits { max-width: 1070px; }
.method { display: grid; grid-template-columns: 1.4fr 1fr; align-items: center; gap: 6vw; border-top: 1px solid var(--edge); padding-block: 44px 30px; }
.method .sub { margin: 12px 0; }
.method h2 { font-size: 23px; }
.join { display: flex; flex-direction: column; align-items: center; text-align: center; gap: 11px; background: var(--air); border-radius: 26px; padding: 32px 16px; }
.join h2 { margin-bottom: 10px; }
.credits { color: var(--muted); font-size: 12px; padding-bottom: 36px; line-height: 1.8; }
.credits a { text-decoration: underline; text-underline-offset: 3px; }
.credits a:hover { color: var(--violet); }
@media (max-width: 980px) {
    .headline { font-size: 4.65vw; }
    .method { gap: 32px; }
}
@media (max-width: 759px) {
    .masthead { padding-block: 24px 17px; }
    .headline { flex-direction: column; align-items: center; gap: 1px; font-size: clamp(22px,6.6vw,37px); }
    .headline :deep(.year) { font-size: 1.9em; }
    .headline :deep(.year svg) { width: .36em; height: .36em; }
    .share { height: 36px; width: 36px; top: 50%; }
    .share svg { width: 15px; }
    .intro, .intro span { gap: 6px; }
    .intro { font-size: clamp(11px,3.05vw,14px); margin-top: 6px; }
    .intro span + span::before { width: 2px; height: 2px; }
    .method { grid-template-columns: minmax(0,1fr); padding-block: 30px; }
}
@media (max-width: 369px) {
    .intro span:first-child { flex-basis: 100%; justify-content: center; }
    .intro span:nth-child(2)::before { display: none; }
    .share { top: 37%; }
}
@media (forced-colors: active) {
    .headline :deep(.year .select-caption), .ink-year { color: CanvasText; background: none; }
}
</style>
