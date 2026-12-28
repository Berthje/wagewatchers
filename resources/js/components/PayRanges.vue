<script setup lang="ts">
import { computed, ref } from 'vue'
import { ArrowUpRight, ChevronRight } from '@lucide/vue'
import { explore } from '@/copy/explore'
import { useUI } from '@/lib/ui'
import type { Report, Summary } from '@/lib/types'
import BenefitList from './BenefitList.vue'
import Sheet from './Sheet.vue'

const p = defineProps<{ report: Report, digits: number }>()
const emit = defineEmits<{ inspect: [key: string, value: Summary] }>()
const { t, money, catalog } = useUI(explore)
const details = ref(false)
const rows = computed(() => Object.keys(catalog.value.experience).filter(k => p.report.by_experience[k]))
const hasBenefits = computed(() => Object.keys(p.report.benefits).length > 0)
const scale = computed(() => {
    const values = rows.value.flatMap(key => {
        const { p25, p50, p75 } = p.report.by_experience[key]
        return [p25,p50,p75].filter((v): v is number => v !== null)
    })
    const min = Math.min(...values), max = Math.max(...values)
    return (v: number | null) => v === null || min === max ? 50 : 8 + 84 * (v - min) / (max - min)
})
</script>
<template>
    <div v-if="rows.length || hasBenefits" class="breakdowns wrap" :class="{ single: !rows.length || !hasBenefits }">
        <section v-if="rows.length">
            <div class="between ranges-title">
                <h2>{{ t.experienceTitle }}</h2>
                <div class="row key">
                    <span><i></i>{{ t.median }}</span>
                    <span><i></i>{{ t.middle }}</span>
                </div>
            </div>
            <template v-for="k in rows" :key="k">
                <button v-for="s in [report.by_experience[k]]" :key="k" type="button" class="range" aria-haspopup="dialog" @click="emit('inspect', k, s)">
                    <span>{{ catalog.experience[k] }}</span>
                    <span class="mini" aria-hidden="true">
                        <i v-if="s.p25 !== null" :style="{ left: scale(s.p25)+'%', width: (scale(s.p75)-scale(s.p25))+'%' }" />
                        <b :style="{ left: scale(s.p50)+'%' }" />
                    </span>
                    <strong class="num" :class="{ wide: money(s.p50, digits).length >= 10 }">{{ money(s.p50, digits) }}</strong>
                    <ChevronRight :size="17" />
                </button>
            </template>
        </section>
        <section v-if="hasBenefits" class="common">
            <div class="between">
                <h2>{{ t.common }}</h2>
                <button type="button" class="text-action" aria-haspopup="dialog" @click="details = true">{{ t.view }}<ArrowUpRight /></button>
            </div>
            <p>{{ t.answers }}</p>
            <BenefitList :data="report" :country="report.filters.country" :limit="3" />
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
.key { gap: 21px; color: var(--muted); font-size: 14px; font-weight: 540; white-space: nowrap; }
.key span { display: inline-flex; gap: 9px; align-items: center; }
.key i { width: 7px; height: 7px; background: var(--active); border-radius: 6px; }
.key span:last-child i { width: 17px; background: var(--handle); }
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
</style>
