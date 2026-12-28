<script setup lang="ts">
import { computed } from 'vue'
import { useUI } from '@/lib/ui'
import HelpTip from '../HelpTip.vue'
import SelectBox from '../SelectBox.vue'

const limits = defineProps<{ from: string }>()
const value = defineModel<string>({ required: true })
const { locale, props, t } = useUI({
    title: ['Pay applies from', 'Geldig vanaf', 'Rémunération à partir de', 'Vergütung ab'],
    started: ['Only dates from the start of this currency are available.', 'Je kunt alleen datums vanaf de invoering van deze munt kiezen.', 'Seuls les mois à partir du passage à cette devise sont disponibles.', 'Es gibt nur Zeiträume ab Einführung dieser Währung.'],
    month: ['Pay month', 'Loonmaand', 'Mois de paie', 'Gehaltsmonat'],
    year: ['Pay year', 'Loonjaar', 'Année de paie', 'Gehaltsjahr'],
})
const year = computed(() => value.value.slice(0,4))
const now = computed(() => props.value.currentMonth)
const available = computed(() => Object.fromEntries(Array.from({ length: Number(now.value.slice(0,4))-Number(limits.from.slice(0,4))+1 }, (_, i) => {
    const n = Number(now.value.slice(0,4))-i
    return [String(n), String(n)]
})))
const months = computed(() => {
    const fmt = new Intl.DateTimeFormat(locale.value, {month:'long', timeZone:'UTC'})
    return Object.fromEntries(Array.from({ length: year.value === now.value.slice(0,4) ? Number(now.value.slice(5,7)) : 12 }, (_, i) =>
        [String(i+1).padStart(2,'0'), fmt.format(new Date(Date.UTC(2020,i,1)))]))
})
function changeYear(y: string) {
    const date = y + value.value.slice(4)
    value.value = date > now.value ? now.value : date < limits.from ? limits.from : date
}
</script>
<template>
    <div class="date-row" data-field="effective_month">
        <span>{{ t.title }}<HelpTip v-if="from > '1900-01'" :label="t.title" :text="t.started" /></span>
        <div class="row">
            <SelectBox :model-value="value.slice(5,7)" :label="t.month" :options="months" compact kind="period" order="ascending" @update:model-value="k => { if (k) value = year+'-'+k }" />
            <SelectBox :model-value="year" :label="t.year" :options="available" compact order="descending" @update:model-value="k => k && changeYear(k)" />
        </div>
    </div>
</template>
<style scoped>
.date-row { display: flex; align-items: center; flex-wrap: wrap; gap: 9px 14px; justify-content: space-between; font-size: 14px; color: var(--muted); font-weight: 580; }
.date-row .select-box { font-size: 13px; height: 37px; }
.date-row :deep(.select-caption)::first-letter { text-transform: uppercase; }
</style>
