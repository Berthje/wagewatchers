<script setup lang="ts">
import { computed } from 'vue'
import { CarFront } from '@lucide/vue'
import { useUI } from '@/lib/ui'
import { explore } from '@/copy/explore'
import type { Filters, Report } from '@/lib/types'
import { unit } from '@/lib/filters'
import { published } from '@/lib/publishedFilters'
import SelectBox from './SelectBox.vue'

const p = defineProps<{ filters: Filters, options: Report['options'] }>()
const emit = defineEmits<{ select: [metric: string] }>()
const { props, catalog, t } = useUI(explore)
const metric = computed(() => p.filters.metric)
const part = computed(() => metric.value.split('_')[0])
const choices = computed(() => published(Object.fromEntries(props.value.trackMetrics[p.filters.track]
    .map(k => [k, catalog.value.metrics[k]])), p.options.metric))
const keys = computed(() => Object.keys(choices.value))
const segments = computed(() => [
    { key: 'gross', text: t.value.gross },
    { key: 'net', text: t.value.net },
    { key: 'tc', text: t.value.total },
].flatMap(item => {
    const samePeriod = item.key + '_' + unit(metric.value)
    const target = choices.value[samePeriod] ? samePeriod : keys.value.find(k => k.startsWith(item.key + '_'))
    return target ? [{ ...item, target }] : []
}))
const periods = computed(() => Object.fromEntries(keys.value.filter(k => k.startsWith(part.value + '_'))
    .map(k => [k, k === 'gross_fte_month' ? 'FTE' : t.value[unit(k)]])))
const otherPackage = computed(() => metric.value === 'tc_year' ? 'tc_without_mobility_year' : 'tc_year')
</script>

<template>
    <div v-if="keys.length > 1 && filters.track === 'employee'" class="control-line">
        <div v-if="segments.length > 1" class="segments" role="group" :aria-label="t.metric">
            <button v-for="{ key, text, target } in segments" :key type="button" :aria-pressed="part === key"
                @click="part !== key && emit('select', target)">{{ text }}</button>
        </div>
        <SelectBox v-if="part !== 'tc' && Object.keys(periods).length > 1" :label="t.period" kind="period" compact
            :model-value="metric" :options="periods" @update:model-value="value => value && emit('select', value)" />
        <button v-else-if="part === 'tc' && choices[otherPackage]" type="button" class="car-switch" :aria-pressed="metric === 'tc_year'"
            @click="emit('select', otherPackage)">
            <CarFront :size="17" /> {{ metric === 'tc_year' ? t.mobilityOn : t.mobilityOff }}
        </button>
    </div>
    <SelectBox v-else-if="keys.length > 1" :label="t.metric" :options="choices" :model-value="metric" @update:model-value="k => k && emit('select', k)" />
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
