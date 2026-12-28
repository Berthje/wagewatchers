<script setup lang="ts">
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import { ArrowUpRight, ArrowRight } from '@lucide/vue'
import { asQuery, useUI } from '@/lib/ui'
import { explore } from '@/copy/explore'
import { percentiles } from '@/lib/distribution'
import { choices, facets } from '@/lib/filters'
import type { Filters, Summary } from '@/lib/types'
import BenefitList from './BenefitList.vue'
import Sheet from './Sheet.vue'

defineProps<{ digits: number }>()
const detail = defineModel<(Summary & { title: string, filters: Filters }) | null>('detail', { required: true })
const emit = defineEmits<{ explore: [value: Filters] }>()
const { t, path, catalog, money } = useUI({
    ...explore,
    focus: ['Explore group', 'Groep bekijken', 'Explorer le groupe', 'Gruppe ansehen'],
    package: ['Group breakdown', 'Groepsdetails', 'Détail du groupe', 'Gruppendetails'],
    caution: ['These rates describe the group. They may come from different packages.', 'Deze percentages gelden voor de groep. Ze kunnen uit verschillende pakketten komen.', 'Ces taux décrivent le groupe et peuvent correspondre à différentes rémunérations.', 'Diese Quoten beschreiben die Gruppe und können aus unterschiedlichen Paketen stammen.'],
})
const filters = computed(() => detail.value?.filters)
const description = computed(() => filters.value ? [catalog.value.countries[filters.value.country].label,
    catalog.value.tracks[filters.value.track], catalog.value.metrics[filters.value.metric]].join(' · ') : '')
</script>
<template>
    <Sheet :open="Boolean(detail)" :title="detail?.title || t.package" :description @update:open="state => { if (!state) detail = null }">
        <div v-if="detail && filters" class="stack">
            <section class="summary">
                <p>{{ t.median }}</p>
                <strong class="num">{{ money(detail.p50, digits) }}</strong>
                <p>{{ detail.sample }} {{ t.packages }}</p>
            </section>
            <dl>
                <template v-for="k in facets" :key="k">
                    <div v-if="filters[k]" class="between stat-line">
                        <dt>{{ t[k] }}</dt><dd>{{ choices(catalog,filters,k)[filters[k]!] }}</dd>
                    </div>
                </template>
            </dl>
            <dl v-if="detail.p25 !== null">
                <template v-for="key in percentiles" :key>
                    <div v-if="detail[key] !== null" class="between stat-line">
                        <dt>{{ key.toUpperCase() }} {{ key === 'p50' ? ' · ' + t.median : '' }}</dt>
                        <dd class="num">{{ money(detail[key],digits) }}</dd>
                    </div>
                </template>
            </dl>
            <section v-if="Object.keys(detail.benefits).length">
                <h3>{{ t.common }}</h3>
                <p class="sub mt-2 mb-3">{{ t.caution }}</p>
                <BenefitList :data="detail" :country="filters.country" />
            </section>
        </div>
        <template #footer>
            <template v-if="filters">
                <button class="text-action" type="button" @click="emit('explore',filters)">{{ t.focus }} <ArrowRight /></button>
                <Link class="btn primary" :href="path('compare') + asQuery(filters)">{{ t.compare }} <ArrowUpRight :size="17" /></Link>
            </template>
        </template>
    </Sheet>
</template>
<style scoped>
.summary { background: var(--air); border-radius: 20px; padding: 20px 24px; }
.summary strong { font-size: 41px; font-weight: 765; letter-spacing: -.055em; }
.summary p { color: var(--muted); font-size: 14px; }
.stat-line dd { font-size: 15px; text-align: right; }
</style>
