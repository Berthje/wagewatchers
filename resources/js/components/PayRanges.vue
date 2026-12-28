<script setup lang="ts">
import { computed, ref } from 'vue'
import { ArrowUpRight, ChevronRight } from '@lucide/vue'
import { explore } from '@/copy/explore'
import { useUI } from '@/lib/ui'
import { medianText } from '@/lib/median'
import type { Report, Summary } from '@/lib/types'
import BenefitList from './BenefitList.vue'
import Sheet from './Sheet.vue'
import HelpTip from './HelpTip.vue'

const p = defineProps<{ report: Report, digits: number }>()
const emit = defineEmits<{ inspect: [key: string, value: Summary] }>()
const { t, money, catalog } = useUI(explore)
const details = ref(false)
const rows = computed(() => p.report.filters.experience || p.report.filters.experience_years ? [] : Object.keys(catalog.value.experience).flatMap(key => {
    const data = p.report.by_experience[key]
    return data && (data.p50 !== null || data.median_band) ? [{ key, data, text: medianText(data,money,p.digits) }] : []
}))
const hasBands = computed(() => rows.value.some(row => row.data.median_band))
const hasPoints = computed(() => rows.value.some(row => row.data.p50 !== null))
const hasMiddle = computed(() => rows.value.some(row => row.data.p25 !== null && row.data.p75 !== null))
const hasBenefits = computed(() => Object.keys(p.report.benefits).length > 0 || Object.keys(p.report.benefit_ranges || {}).length > 0)
const scale = computed(() => {
    const values = rows.value.flatMap(({data}) => {
        const { p25, p50, p75, median_band } = data
        return median_band ?? [p25,p50,p75].filter((v): v is number => v !== null)
    })
    const min = Math.min(...values), max = Math.max(...values)
    return (v: number) => min === max ? 50 : 8 + 84 * (v - min) / (max - min)
})
</script>
<template>
    <div v-if="rows.length || hasBenefits" class="breakdowns wrap" :class="{ single: !rows.length || !hasBenefits }">
        <section v-if="rows.length" :class="{ 'with-bands': hasBands }">
            <div class="between ranges-title">
                <h2>{{ t.experienceTitle }}</h2>
                <div class="row key">
                    <span v-if="hasPoints"><i></i>{{ t.median }}</span>
                    <span v-if="hasMiddle"><i class="middle"></i>{{ t.middle }}</span>
                    <span v-if="hasBands">
                        <i class="band"></i>{{ t.medianRange }}<HelpTip :label="t.medianRange" :text="t.medianRangeHelp" />
                    </span>
                </div>
            </div>
            <button v-for="{key, data:s, text} in rows" :key type="button" class="range" aria-haspopup="dialog" @click="emit('inspect', key, s)">
                <span>{{ catalog.experience[key] }}</span>
                <span class="mini" aria-hidden="true">
                    <i v-if="s.median_band" class="band" :style="{ left: scale(s.median_band[0])+'%', width: (scale(s.median_band[1])-scale(s.median_band[0]))+'%' }" />
                    <template v-else>
                        <i v-if="s.p25 !== null && s.p75 !== null" :style="{ left: scale(s.p25)+'%', width: (scale(s.p75)-scale(s.p25))+'%' }" />
                        <b v-if="s.p50 !== null" :style="{ left: scale(s.p50)+'%' }" />
                    </template>
                </span>
                <strong class="num" :class="{ wide: !hasBands && text.length >= 10 }">
                    <span class="sr-only">{{ s.median_band ? t.medianRange : t.median }} </span>{{ text }}
                </strong>
                <ChevronRight :size="17" />
            </button>
        </section>
        <section v-if="hasBenefits" class="common">
            <div class="between">
                <h2>{{ t.common }}</h2>
                <button type="button" class="text-action" aria-haspopup="dialog" @click="details = true">{{ t.view }}<ArrowUpRight /></button>
            </div>
            <p>{{ t.answers }} <HelpTip v-if="report.benefit_ranges" :label="t.common" :text="t.benefitBandHelp" /></p>
            <BenefitList :data="report" :country="report.filters.country" :limit="3" :wide="!rows.length" />
            <Sheet v-model:open="details" :title="t.common" :description="t.answers">
                <BenefitList :data="report" :country="report.filters.country" />
            </Sheet>
        </section>
    </div>
</template>

<style scoped>
.breakdowns { padding-top: 34px; display: grid; grid-template-columns: minmax(0,1.58fr) minmax(0,1fr); gap: clamp(24px,3.8vw,50px); }
.breakdowns.single { grid-template-columns: minmax(0,1fr); }
.ranges-title { padding-bottom: 18px; flex-wrap: wrap; }
.key { gap: 9px 21px; color: var(--muted); font-size: 14px; font-weight: 540; white-space: nowrap; flex-wrap: wrap; }
.key span { display: inline-flex; gap: 9px; align-items: center; }
.key i { width: 7px; height: 7px; background: var(--active); border-radius: 6px; }
.key i.middle { width: 17px; background: var(--handle); }
.key i.band { width: 23px; position: relative; }
.range { min-height: 53px; width: 100%; text-align: left; display: grid; grid-template-columns: minmax(105px,19%) minmax(0,1fr) 115px 38px; align-items: center; border-top: 1px solid var(--edge); font-size: 16.5px; font-weight: 555; letter-spacing: -.025em; color: var(--copy); }
.range strong { font-size: 17px; text-align: right; letter-spacing: -.032em; color: var(--ink); font-weight: 720; }
.range:has(strong.wide) { grid-template-columns: minmax(78px,19%) minmax(24px,1fr) max-content 24px; }
.range strong.wide { padding-left: 15px; font-size: clamp(12px,3vw,16px); }
.range svg { justify-self: end; color: var(--quiet); transition: transform .18s; }
.range:hover, .range:hover strong { color: var(--violet); }
.range:hover svg { transform: translateX(2px); color: var(--violet); }
.mini { width: 100%; position: relative; height: 6px; background: light-dark(#f3f4fa,#292941); border-radius: 5px; }
.mini i { position: absolute; height: 8px; border-radius: 9px; top: -1px; background: var(--handle); }
.mini b { width: 14px; height: 14px; background: var(--active); border: 2px solid var(--paper); box-shadow: 0 0 0 1px #6854f624; border-radius: 50%; position: absolute; top: -4px; margin-left: -7px; }
.mini i.band, .key i.band { height: 5px; background: linear-gradient(90deg,#467fff,#8a52ec); }
.mini i.band { top: .5px; }
.band::before,.band::after { content: ''; position: absolute; width: 4px; height: 13px; top: -4px; border-radius: 2px; background: var(--active); }
.band::before { left: -2px; }
.band::after { right: -2px; }
.with-bands .range { grid-template-columns: minmax(100px,19%) minmax(0,1fr) min(42%,246px) 25px; }
.with-bands .range strong { padding: 8px 0 8px 10px; text-wrap: balance; overflow-wrap: anywhere; }
.common { border-left: 1px solid var(--edge); padding-left: clamp(24px,3.7vw,47px); }
.single .common { border: none; padding: 0; }
.common p { font-size: 15px; color: var(--muted); margin: 5px 0 10px; font-weight: 520; }
@media (max-width: 1050px) {
    .range { grid-template-columns: 102px 1fr 96px 28px; font-size: 15px; }
    .range strong { font-size: 15.5px; }
    .key { font-size: 13px; gap: 14px; }
    .common .text-action { font-size: 13px; }
}
@media (max-width: 830px) {
    .breakdowns { grid-template-columns: minmax(0,1fr); gap: 25px; padding-top: 26px; }
    .common { border-left: none; padding: 22px 0 0; border-top: 1px solid var(--edge); }
    .ranges-title { gap: 9px; padding-bottom: 14px; }
}
@media (max-width: 485px) {
    .range { grid-template-columns: 88px 1fr 86px 21px; min-height: 49px; font-size: 14px; }
    .range strong { font-size: 14px; }
    .key { width: 100%; }
}
@media (max-width: 540px) {
    .with-bands .range { grid-template-columns: minmax(74px,1fr) minmax(0,1.8fr) 21px; padding: 10px 0 17px; row-gap: 13px; }
    .with-bands .range strong { padding-block: 0; }
    .with-bands .mini { grid-row: 2; grid-column: 1/-1; }
}
</style>
