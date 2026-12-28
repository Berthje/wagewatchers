<script setup lang="ts">
import { computed, ref, useId } from 'vue'
import { PopoverRoot, PopoverTrigger, PopoverPortal, PopoverContent, PopoverClose } from 'reka-ui'
import {
    Building2, ChartNoAxesColumn, Check, ChevronDown, Coins, Hand,
    Laptop, LocateFixed, MapPin, Minus, MousePointer2, Pause, Plus, Rotate3D, Search, Table2,
} from '@lucide/vue'
import FindOption from '@/components/FindOption.vue'
import HelpTip from '@/components/HelpTip.vue'
import { wrapped } from '@/copy/wrapped'
import { unit } from '@/lib/filters'
import type { Track } from '@/lib/types'
import { useUI } from '@/lib/ui'
import { formatBand, localHubs, mapScope, type Edition, type Mode } from '@/lib/wrapped/data'
import { MAX_ZOOM, MIN_ZOOM, globeBox } from '@/lib/wrapped/projection'
import { useGlobe } from '@/lib/wrapped/useGlobe'

const p = defineProps<{ report: Edition, busy: boolean }>()
const emit = defineEmits<{ track: [track: Track] }>()
const { t, catalog, money, locale } = useUI(wrapped)
const mode = ref<Mode>('volume')
const country = computed(() => p.report.filters.country)
const allHubs = computed(() => localHubs(p.report.locations, catalog.value))
const scope = computed(() => mapScope(p.report, catalog.value, allHubs.value, country.value, mode.value))
const hubs = computed(() => scope.value.hubs)
const {
    stage, canvas, flatCanvas, size, measured, view, frame, overlay, domain, active, selected, hover, area,
    immersive, flat, ready, blocked, failed, loading, reduced, grabbed, canDrag, rotating, touch,
    enable, fallback, rotate, reset, zoom, region, pick, down, move, up, key,
} = useGlobe(hubs, country, mode)
const keyboard = ref<HTMLDivElement>()
const keyHint = useId()
const gradient = useId()
const globe = computed(() => globeBox(size.value))
const viewBox = computed(() => {
    if (measured.value) return [0, 0, size.value.width, size.value.height].join(' ')
    const {x, y, radius} = globe.value
    return [x - radius, y - radius, radius * 2, radius * 2].join(' ')
})
const filter = computed(() => p.report.filters)
const selectedForm = computed(() => filter.value.track === 'freelance_sole_trader' ? t.value.sole
    : filter.value.track === 'freelance_company' ? t.value.company : '')
const forms = ['freelance_sole_trader', 'freelance_company'] as const
const all = computed(() => hubs.value.slice().sort((a,b) => a.name.localeCompare(b.name, locale.value)))
const options = computed(() => Object.fromEntries(all.value.map(h => [h.id, h.name + ' · ' + h.country])))
const aliases = computed(() => Object.fromEntries(hubs.value.map(h => [h.id, {aliases: [...h.aliases, h.countryName]}])))
const cityCount = computed(() => hubs.value.filter(h => h.kind === 'city').length)
const regionCount = computed(() => hubs.value.length - cityCount.value)
const cost = (amount: number, iso = country.value) => money(amount, unit(filter.value.metric) === 'hour' ? 2 : 0,catalog.value.countries[iso].currency)
const basis = computed(() => ({
    gross_year: t.value.annualGross, net_year: t.value.annualNet, day_rate: t.value.daily, hour_rate: t.value.hourly,
} as Record<string, string>)[filter.value.metric] || t.value.median + ' · ' + catalog.value.metrics[filter.value.metric])
const label = computed(() => mode.value === 'volume' ? t.value.volumeLegend : basis.value + ' · ' + scope.value.currency + ' · ' + t.value.linear)
const ticks = computed(() => [0, domain.value / (mode.value === 'pay' ? 2 : 4), domain.value]
    .map(n => mode.value === 'pay' ? cost(n) : n.toLocaleString(locale.value)))
const at = (box: {top: number, left: number, width: number}) =>
    ({top: box.top + 'px', left: box.left + 'px', width: box.width + 'px'})
const readoutAt = (box: {top:number, left:number, width:number}) => ({
    ...at(box), left: 'min(' + box.left + 'px, max(0px, calc(100% - ' + (box.width + 10) + 'px)))',
})
const focusHub = (id: string, scroll = false) => {
    pick(id, scroll)
    keyboard.value?.focus({preventScroll: true})
    if (scroll) stage.value?.scrollIntoView({behavior: reduced.value ? 'instant' : 'smooth', block: 'center'})
}
</script>

<template>
    <section class="atlas" :aria-label="t.map">
        <div class="switches">
            <div class="segments" role="group" :aria-label="t.scale">
                <button :aria-pressed="mode === 'volume'" @click="mode = 'volume'"><ChartNoAxesColumn :size="16" />{{ t.volume }}</button>
                <button :aria-pressed="mode === 'pay'" @click="mode = 'pay'"><Coins :size="15" />{{ t.pay }}</button>
            </div>
            <div class="segments" role="group" :aria-label="t.area">
                <button :disabled="!ready" :aria-pressed="area === 'europe'" @click="region('europe')">{{ t.europe }}</button>
                <button :disabled="!ready" :aria-pressed="area === 'benelux'" @click="region('benelux')">{{ t.benelux }}</button>
            </div>
            <div class="segments" role="group" :aria-label="t.track">
                <button :disabled="busy" :aria-pressed="filter.track === 'employee'" @click="emit('track','employee')">{{ t.employees }}</button>
                <PopoverRoot>
                    <PopoverTrigger :disabled="busy" :aria-pressed="!!selectedForm">
                        {{ selectedForm || t.freelancers }}<ChevronDown :size="14" />
                    </PopoverTrigger>
                    <PopoverPortal>
                        <PopoverContent class="flyout arrangements" :aria-label="t.chooseForm" :side-offset="9" :collision-padding="14">
                            <p class="flyout-label">{{ t.chooseForm }}</p>
                            <PopoverClose v-for="(track, i) of forms" :key="track" as-child>
                                <button :aria-pressed="filter.track === track" @click="emit('track',track)">
                                    <component :is="i === 0 ? Laptop : Building2" :size="17" />
                                    {{ i === 0 ? t.sole : t.company }}
                                    <Check v-if="filter.track === track" :size="16" />
                                </button>
                            </PopoverClose>
                        </PopoverContent>
                    </PopoverPortal>
                </PopoverRoot>
            </div>
        </div>

        <div class="world">
            <div ref="stage" class="stage" :class="{ unmeasured: !measured }" @keydown.esc="touch = false">
                <div class="surface" aria-hidden="true" :style="measured ? { width: globe.radius * 2 + 'px' } : {}">
                    <img v-if="!ready" src="/wrapped/europe-v1.svg" alt="" width="1000" height="1000" />
                </div>
                <canvas v-show="flat" ref="flatCanvas" aria-hidden="true"></canvas>
                <canvas v-show="immersive" ref="canvas" aria-hidden="true"></canvas>
                <div class="dawn"></div>
                <svg class="marks" :viewBox aria-hidden="true">
                    <defs>
                        <linearGradient :id="gradient" x1="0%" y1="0%" x2="0%" y2="100%">
                            <stop stop-color="#f300a0"/><stop offset="1" stop-color="#5836fa"/>
                        </linearGradient>
                    </defs>
                    <g v-if="!immersive">
                        <g v-for="mark in frame.marks" :key="mark.id" :opacity="mark.opacity" :transform="`translate(${mark.x} ${mark.top})`">
                            <g :transform="`matrix(1 0 ${((mark.foot-mark.x)/Math.max(mark.height,.01)).toFixed(4)} 1 0 0)`">
                                <rect :y="0" x="-4" width="8" :height="mark.height" rx="4" :fill="`url(#${gradient})`" opacity=".10" />
                                <rect :y="0" x="-1" width="2" :height="mark.height" rx="1" :fill="`url(#${gradient})`" />
                            </g>
                            <circle :cx="mark.foot-mark.x" :cy="mark.height" r="2.3" fill="#5737fd" />
                            <circle r="8" fill="#f40093" opacity=".13" />
                            <circle r="2.5" fill="#fa1498" />
                            <circle v-if="active?.id === mark.id" r="7" stroke-width="1.5" stroke="#fd2798" fill="none" />
                        </g>
                    </g>
                    <template v-if="measured">
                        <path v-for="item in overlay.labels" :key="item.mark.id" :d="item.path" />
                        <path v-if="overlay.card" :d="overlay.card.path" class="accent" />
                    </template>
                </svg>
                <span :id="keyHint" class="sr-only">{{ t.keys }}</span>
                <div ref="keyboard" class="hit" role="group" :tabindex="ready ? 0 : -1"
                    :class="{ grabbed, canDrag, touch }" :aria-label="t.mapLabel" :aria-describedby="keyHint"
                    @pointerdown="down" @pointermove="move" @pointerup="up" @pointercancel="up"
                    @lostpointercapture="up" @pointerleave="hover = ''" @keydown="key">
                </div>
                <button v-for="item in measured ? overlay.labels : []" :key="item.mark.id" class="hub"
                    :style="at(item)" :aria-pressed="selected === item.mark.id" @click="focusHub(item.mark.id)">
                    {{ item.mark.name }}
                </button>
                <div v-if="!hubs.length" class="notice" role="status">
                    <MapPin :size="19" />
                    {{ mode === 'pay' && allHubs.length ? t.noCurrencyPlaces.replace('{currency}', scope.currency) : t.mapEmpty }}
                </div>
                <button v-if="ready" class="interact" :aria-pressed="touch" @click="touch = !touch">
                    <component :is="touch ? Check : Hand" :size="16" />{{ touch ? t.done : t.interact }}
                </button>
                <span v-if="touch" class="pinch">{{ t.pinch }}</span>
            </div>
            <div v-if="active" class="readout" :class="{ floating: measured && overlay.card }" :style="measured && overlay.card ? readoutAt(overlay.card) : {}">
                <div class="city"><i class="flag" :class="'flag-' + active.country" aria-hidden="true"></i>{{ active.name }}
                    <span v-if="active.kind === 'region'">· {{ t.region }}</span>
                </div>
                <b class="num">{{ cost(active.p50,active.country) }}</b>
                <span class="basis">{{ basis }}</span>
                <span class="sample">{{ t.allRoles }} · {{ formatBand(active.sample, locale) }} {{ t.qualifying }}</span>
            </div>
            <p class="sr-only" aria-live="polite" aria-atomic="true">
                <template v-if="active && !hover">{{ active.name }} · {{ basis }} · {{ cost(active.p50,active.country) }} · {{ formatBand(active.sample, locale) }} {{ t.qualifying }}</template>
            </p>
            <div class="hud">
                <div class="find-place">
                    <FindOption v-if="hubs.length" :options :aliases :label="t.find" :placeholder="t.find"
                        model-value="" @update:model-value="id => pick(id, true)"><Search :size="17" /></FindOption>
                </div>
                <div v-if="ready" class="tips" aria-hidden="true">
                    <Hand :size="15" />{{ t.drag }}<template v-if="hubs.length"><i></i><MousePointer2 :size="15" />{{ t.hover }}</template>
                </div>
                <div v-if="ready" class="buttons">
                    <button :aria-label="t.reset" :title="t.reset" @click="reset"><LocateFixed /></button>
                    <span class="rocker">
                        <button :aria-label="t.zoomOut" :title="t.zoomOut" :disabled="view.zoom <= MIN_ZOOM" @click="zoom(1/1.35)"><Minus /></button>
                        <button :aria-label="t.zoomIn" :title="t.zoomIn" :disabled="view.zoom >= MAX_ZOOM" @click="zoom(1.35)"><Plus /></button>
                    </span>
                    <button v-if="!reduced" :aria-label="rotating ? t.pause : t.rotate" :title="rotating ? t.pause : t.rotate"
                        :aria-pressed="rotating" @click="rotate"><component :is="rotating ? Pause : Rotate3D" /></button>
                    <button v-if="!blocked" :aria-label="flat ? t.map3d : t.map2d" :title="flat ? t.map3d : t.map2d"
                        :disabled="loading" @click="flat ? enable() : fallback()">{{ flat ? '3D' : '2D' }}</button>
                </div>
                <span v-if="blocked || failed" class="sr-only">{{ t.flat }}</span>
            </div>
        </div>

        <dl v-if="scope.submissions || scope.countries || hubs.length" class="numbers num wrap">
            <div v-if="scope.submissions">
                <dt>{{ t.submissions }}<span v-if="scope.countryOnly"> · {{ country }}</span></dt>
                <dd>{{ formatBand(scope.submissions, locale) }}</dd>
            </div>
            <div v-if="hubs.length">
                <dt>{{ cityCount ? t.cities : t.regions }}
                    <span v-if="cityCount && regionCount"> · +{{ regionCount }} {{ t.regions.toLocaleLowerCase(locale) }}</span>
                </dt>
                <dd>{{ cityCount || regionCount }}</dd>
            </div>
            <div v-if="scope.countries">
                <dt>{{ scope.countries === 1 ? t.country : t.countries }}</dt>
                <dd>{{ scope.countries }}</dd>
            </div>
        </dl>

        <div v-if="hubs.length" class="wrap notes">
            <div class="legend">
                <span class="ticks" aria-hidden="true">
                    <span v-for="(tick, i) in ticks" :key="i">{{ tick }}</span>
                </span>
                <span>{{ label }}<span class="sr-only"> · {{ ticks.join(' · ') }}</span>
                    <HelpTip v-if="mode === 'pay'" :label="t.pay" :text="t.currencyHint" />
                </span>
            </div>
            <details>
                <summary><Table2 :size="16" />{{ t.places }} ({{ all.length }})<ChevronDown :size="16" /></summary>
                <div>
                    <p class="sub">{{ t.detailHint }} {{ t.scaleNote }}</p>
                    <table>
                        <caption class="sr-only">{{ catalog.tracks[filter.track] }} · {{ t.allRoles }}</caption>
                        <thead>
                            <tr><th scope="col">{{ t.location }}</th><th scope="col">{{ basis }}</th><th scope="col">{{ t.qualifying }}</th></tr>
                        </thead>
                        <tbody class="num">
                            <tr v-for="place in all" :key="place.id">
                                <th scope="row">
                                    <button :aria-pressed="selected === place.id" @click="focusHub(place.id, true)">
                                        <i class="flag" :class="'flag-' + place.country" aria-hidden="true"></i>
                                        <span>{{ place.name }}<span v-if="place.kind === 'region'"> · {{ t.region }}</span><span class="sr-only"> · {{ place.countryName }}</span></span>
                                        <MapPin :size="15" />
                                    </button>
                                </th>
                                <td>{{ cost(place.p50,place.country) }}</td><td>{{ formatBand(place.sample, locale) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </details>
        </div>
    </section>
</template>

<style scoped src="./sky.css"></style>
