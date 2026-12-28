<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue'
import { profile, percentiles } from '@/lib/distribution'
import { useUI } from '@/lib/ui'
import type { Summary } from '@/lib/types'
const p = defineProps<{ data: Summary, digits: number }>()
const { t, money, converted } = useUI({
    median: ['Median', 'Mediaan', 'Médiane', 'Median'],
    q1: ['25th percentile', '25e percentiel', '25ᵉ percentile', '25. Perzentil'],
    q3: ['75th percentile', '75e percentiel', '75ᵉ percentile', '75. Perzentil'],
    hint: ['Estimated shape from rounded percentiles. Use the arrow keys to inspect.', 'Geschat profiel op basis van afgeronde percentielen. Gebruik de pijltjestoetsen.', 'Profil estimé à partir de percentiles arrondis. Utilisez les flèches.', 'Geschätzte Form aus gerundeten Perzentilen. Nutze die Pfeiltasten.'],
})
const id = useId()
const graph = computed(() => profile(p.data))
const active = ref('p50')
const selected = computed(() => graph.value?.ticks.find(k => k.key === active.value) || graph.value?.ticks.find(k => k.key === 'p50'))
const currentIndex = computed(() => graph.value?.ticks.findIndex(k => k.key === active.value) ?? 0)
watch(graph, () => { active.value = 'p50' })
function move(n: number) {
    const ticks = graph.value?.ticks
    if (ticks) active.value = ticks[Math.max(0, Math.min(ticks.length - 1, currentIndex.value + n))].key
}
function point(e: PointerEvent) {
    if (e.pointerType === 'touch' && e.type === 'pointermove') return
    const box = (e.currentTarget as HTMLElement).getBoundingClientRect()
    const at = (e.clientX - box.left) / box.width
    active.value = graph.value?.ticks.reduce((a, b) => Math.abs(a.x - at) < Math.abs(b.x - at) ? a : b).key || 'p50'
}
function label(value: number) {
    return !converted.value && value !== 0 && value % 1000 === 0 && money(1).length <= 3 ? money(value / 1000) + 'k' : money(value, p.digits)
}
const legend = computed(() => graph.value?.ticks.filter(tick => ['p25','p50','p75'].includes(tick.key)) || [])
const tooltip = computed(() => selected.value ? (selected.value.key === 'p50' ? '' : selected.value.key.toUpperCase() + ' · ') + money(selected.value.amount, p.digits) : '')
const colors = (fill: string) => 'url(#' + id + '-' + fill + ')'
</script>

<template>
    <div v-if="graph && selected" class="dist" :class="{ cramped: graph.cramped || label(graph.high).length > 8 || money(data.p75, digits).length > 8 }">
        <div role="slider" tabindex="0" :aria-label="t.hint" :aria-valuemin="1" :aria-valuemax="graph.ticks.length"
            :aria-valuenow="currentIndex + 1" :aria-valuetext="selected.key.toUpperCase() + ' ' + money(selected.amount, digits)"
            @keydown.left.prevent="move(-1)" @keydown.down.prevent="move(-1)" @keydown.right.prevent="move(1)" @keydown.up.prevent="move(1)"
            @keydown.home.prevent="move(-10)" @keydown.end.prevent="move(10)" @blur="active = 'p50'"
            @pointermove="point" @pointerdown="point" @pointerleave="active = 'p50'" class="dist-plot">
            <svg viewBox="0 0 720 202" aria-hidden="true" preserveAspectRatio="none" class="dist-bars">
                <defs>
                    <linearGradient :id="id + '-prism'" x1="0%" y1="0%" x2="95%" y2="10%">
                        <stop stop-color="#8fceff"/><stop offset=".26" stop-color="#6da4ff"/><stop offset=".475" stop-color="#5450fa"/>
                        <stop offset=".685" stop-color="#8551fa"/><stop offset=".91" stop-color="#d295fe"/><stop offset="1" stop-color="#e5b3fa"/>
                    </linearGradient>
                    <linearGradient :id="id + '-shine'">
                        <stop stop-color="#fff" stop-opacity=".48"/><stop offset=".39" stop-color="#fff" stop-opacity=".12"/>
                        <stop offset="1" stop-color="#3731ce" stop-opacity=".18"/>
                    </linearGradient>
                    <linearGradient :id="id + '-soft'" x1="0" x2="0" y1="0" y2="1">
                        <stop stop-color="#fff" stop-opacity=".08"/><stop offset=".47" stop-color="#fff" stop-opacity="0"/>
                        <stop offset="1" stop-color="#f8f6ff" stop-opacity=".61"/>
                    </linearGradient>
                    <clipPath :id="id + '-bars'">
                        <rect v-for="bar in graph.bars" :key="bar.x" :x="bar.x" :y="202-bar.h" width="7.6" :height="bar.h" rx="3.8"/>
                    </clipPath>
                </defs>
                <g :clip-path="colors('bars')">
                    <rect width="720" height="202" :fill="colors('prism')"/>
                    <rect v-for="bar in graph.bars" :key="bar.x" :x="bar.x" :y="202-bar.h" width="7.6" :height="bar.h" :fill="colors('shine')"/>
                    <rect width="720" height="202" :fill="colors('soft')" class="sheen"/>
                </g>
            </svg>
            <i v-for="tick in legend" :key="tick.key" class="dist-line" :style="{ left: tick.x*100+'%' }" />
            <span class="dist-hair" :style="{ left: selected.x*100+'%' }"></span>
            <span class="dist-dot" :style="{ left: selected.x*100+'%', bottom: graph.peak(selected.amount)*99+'%' }"></span>
            <span class="dist-tooltip num" :style="{ left: 'clamp(var(--half), '+selected.x*100+'%, 100% - var(--half))', '--half': 'min(49%, ' + Math.max(70, tooltip.length * 5.2 + 19) + 'px)' }">{{ tooltip }}</span>
        </div>
        <div class="dist-ticks" aria-hidden="true">
            <span class="dist-min">{{ label(graph.low) }}</span>
            <span v-for="(tick, i) in legend" :key="tick.key" class="dist-tick" :style="{ left: tick.x*100+'%' }">
                <b>{{ i === 1 ? t.median : money(tick.amount, digits) }}</b>
                <small v-if="i !== 1">{{ i === 0 ? t.q1 : t.q3 }}</small>
            </span>
            <span class="dist-max">{{ label(graph.high) }}</span>
        </div>
        <dl class="sr-only">
            <template v-for="k in percentiles" :key="k">
                <template v-if="data[k] !== null"><dt>{{ k.toUpperCase() }}</dt><dd>{{ money(data[k], digits) }}</dd></template>
            </template>
        </dl>
    </div>
</template>

<style scoped>
.dist { padding: 62px 2px 0; container-type: inline-size; }
.dist-plot { position: relative; height: clamp(143px,28cqw,202px); cursor: crosshair; border-radius: 6px; touch-action: pan-y; }
.dist-bars { display: block; position: absolute; width: 100%; height: 100%; transform-origin: bottom; animation: rise .54s cubic-bezier(.15,.83,.3,1); }
@keyframes rise { from { transform: scaleY(.18); opacity: .14; } }
.dist-line, .dist-hair, .dist-dot, .dist-tooltip, .dist-tick { position: absolute; display: block; transform: translateX(-50%); }
.dist-line { top: 4%; bottom: -5px; background: repeating-linear-gradient(0deg, var(--violet) 0px 3px, transparent 3px 7px); width: 1.25px; opacity: .6; }
.dist-hair { top: -19px; bottom: -6px; background: light-dark(#26205b,#faf8ff); width: 1.75px; }
.dist-dot { width: 14px; height: 14px; border-radius: 100%; background: light-dark(#29205f,#fff); border: 2.6px solid light-dark(#fff,#362c76); margin-bottom: -7px; }
.dist-tooltip { bottom: calc(100% + 25px); min-width: 105px; padding: 6px 16px 7px; font-size: 17px; line-height: 23px; font-weight: 720; letter-spacing: -.025em; color: var(--paper); background: var(--ink); text-align: center; border-radius: 35px; white-space: nowrap; }
.dist-ticks { position: relative; height: 60px; padding-top: 16px; }
.dist-min,.dist-max { position: absolute; color: var(--muted); font-size: 14px; }
.dist-max { right: 0; }
.dist-tick { display: grid; text-align: center; gap: 2px; white-space: nowrap; font-size: 16px; }
.dist-tick b { font-weight: 715; }
.dist-tick small { color: var(--muted); font-size: 13.5px; }
.cramped .dist-ticks { display: flex; justify-content: space-evenly; gap: 6px; height: auto; min-height: 60px; }
.cramped .dist-tick { white-space: normal; font-size: clamp(12px, 3.5cqw, 16px); }
.cramped .dist-tick b { overflow-wrap: anywhere; min-width: 0; }
.cramped .dist-tick { position: static; transform: none; }
.cramped :is(.dist-min, .dist-max) { display: none; }
@container (max-width: 535px) {
    .dist-ticks { display: flex; justify-content: space-evenly; height: 51px; padding-top: 12px; }
    .dist-tick { position: static; transform: none; font-size: 14px; }
    .dist-tick small { font-size: 11px; }
    .dist-min, .dist-max { display: none; }
    .dist-tooltip { min-width: 80px; font-size: 15px; padding: 4px 12px 5px; }
}
</style>
