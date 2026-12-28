<script setup lang="ts">
import { computed } from 'vue'
import { CarFront } from '@lucide/vue'
import { useUI } from '@/lib/ui'
import { explore } from '@/copy/explore'
import type { Filters } from '@/lib/types'
import { unit } from '@/lib/filters'
import SelectBox from './SelectBox.vue'

const p = defineProps<{ filters: Filters }>()
const emit = defineEmits<{ select: [metric: string] }>()
const { props, catalog, t } = useUI(explore)
const metric = computed(() => p.filters.metric)
const part = computed(() => metric.value.split('_')[0])
const choices = computed(() => Object.fromEntries(props.value.trackMetrics[p.filters.track].map(k => [k, catalog.value.metrics[k]])))
function change(choice: string) {
    if (choice === 'tc') emit('select', 'tc_year')
    else if (choice !== part.value) emit('select', choice + '_' + unit(metric.value))
}
</script>

<template>
    <div v-if="filters.track === 'employee'" class="control-line">
        <div class="segments" role="group" :aria-label="t.metric">
            <button v-for="[key, text] in [['gross',t.gross],['net',t.net],['tc',t.total]]" :key="key" type="button" :aria-pressed="part === key" @click="change(key)">{{ text }}</button>
        </div>
        <SelectBox v-if="part !== 'tc'" :label="t.period" kind="period" compact :model-value="metric === 'gross_fte_month' ? 'fte' : unit(metric)"
            :options="part === 'gross' ? { month:t.month,year:t.year,fte:'FTE' } : { month:t.month,year:t.year }"
            @update:model-value="value => emit('select', value === 'fte' ? 'gross_fte_month' : part + '_' + value)" />
        <button v-else type="button" class="car-switch" :aria-pressed="metric === 'tc_year'"
            @click="emit('select', metric === 'tc_year' ? 'tc_without_mobility_year' : 'tc_year')">
            <CarFront :size="17" /> {{ metric === 'tc_year' ? t.mobilityOn : t.mobilityOff }}
        </button>
    </div>
    <SelectBox v-else :label="t.metric" :options="choices" :model-value="metric" @update:model-value="k => k && emit('select', k)" />
</template>
<style scoped>
.control-line { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
.control-line .select-box { height: 42px; border-color: var(--line); background: color-mix(in srgb,var(--surface) 68%,transparent); font-size: 14px; gap: 12px; font-weight: 625; padding: 0 16px; }
.control-line :deep(.select-box span)::first-letter { text-transform: uppercase; }
.car-switch { display: flex; align-items: center; gap: 7px; color: var(--violet); font-size: 14px; min-height: 36px; font-weight: 665; }
@media (max-width: 640px) {
    .control-line { gap: 8px; }
    .control-line .select-box { font-size: 13px; gap: 6px; padding-inline: 12px; }
}
</style>
