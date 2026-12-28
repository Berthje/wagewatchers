<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { ArrowRight } from '@lucide/vue'
import { filterLabels } from '@/copy/explore'
import { choices, updateFilters } from '@/lib/filters'
import { useUI } from '@/lib/ui'
import type { Filters, Facet, Track } from '@/lib/types'
import Sheet from './Sheet.vue'
import FindOption from './FindOption.vue'
import SelectBox from './SelectBox.vue'

const open = defineModel<boolean>('open', { required: true })
const p = defineProps<{ filters: Filters }>()
const emit = defineEmits<{ apply: [value: Filters] }>()
const { props, t, catalog } = useUI(filterLabels)
const form = ref<Filters>({ ...p.filters })
watch(open, () => { form.value = { ...p.filters } })
const apply = (patch: Partial<Filters>) => { form.value = updateFilters(form.value, patch, props.value.trackMetrics) }
const group1: Facet[] = ['family','region','hours_band','status']
const group2: Facet[] = ['experience','seniority','age','education']
const group3: Facet[] = ['sector','company_size','work_mode','benefit']
const countries = computed(() => Object.fromEntries(Object.entries(catalog.value.countries).map(([k, v]) => [k, v.label])))
const metrics = computed(() => Object.fromEntries(props.value.trackMetrics[form.value.track].map(k => [k, catalog.value.metrics[k]])))
function reset() {
    const { country, track, metric } = form.value
    form.value = { country, track, metric, include_outliers: false }
}
</script>

<template>
    <Sheet v-model:open="open" :title="t.filters">
        <div class="stack">
            <section class="stack">
                <h3>{{ t.scope }}</h3>
                <div class="two-col">
                    <div class="field" :class="{ 'col-span-full': form.track !== 'employee' }"><span class="field-name">{{ t.country }}</span>
                        <SelectBox kind="country" :options="countries" :model-value="form.country" :label="t.country" @update:model-value="country => apply({country})" />
                    </div>
                    <div class="field" :class="{ 'col-span-full': form.track !== 'employee' }"><span class="field-name">{{ t.track }}</span>
                        <SelectBox kind="track" :options="catalog.tracks" :model-value="form.track" :label="t.track" @update:model-value="track => apply({track: track as Track})" />
                    </div>
                    <div class="field col-span-full"><span class="field-name">{{ t.metric }}</span>
                        <SelectBox v-model="form.metric" :options="metrics" :label="t.metric" />
                    </div>
                    <div class="field col-span-full"><span class="field-name">{{ t.role }}</span>
                        <FindOption :model-value="form.role" :options="choices(catalog,form,'role')" :label="t.role" :aliases="catalog.roles"
                            :placeholder="t.everyone" allow-empty @update:model-value="role => apply({role})" />
                    </div>
                    <template v-for="k in group1" :key="k">
                        <div v-if="Object.keys(choices(catalog,form,k)).length" class="field">
                            <span class="field-name">{{ t[k] }}</span>
                            <SelectBox :options="choices(catalog,form,k)" :label="t[k]" :model-value="form[k]" :empty="t.all"
                                @update:model-value="v => apply({[k]: v})" />
                        </div>
                    </template>
                </div>
            </section>
            <section v-for="(set, i) of [group2, group3]" :key="i" class="stack">
                <h3>{{ i === 0 ? t.who : t.details }}</h3>
                <div class="two-col">
                    <template v-for="k in set" :key="k">
                        <div v-if="Object.keys(choices(catalog,form,k)).length" class="field">
                            <span class="field-name">{{ t[k] }}</span>
                            <SelectBox :options="choices(catalog,form,k)" v-model="form[k]" :label="t[k]" :empty="t.all" />
                        </div>
                    </template>
                </div>
            </section>
            <section class="stack">
                <div v-if="form.metric.startsWith('tc_')">
                    <label class="tick">
                        <input type="checkbox" :checked="form.metric === 'tc_year'" @change="form.metric = form.metric === 'tc_year' ? 'tc_without_mobility_year' : 'tc_year'" />
                        <strong>{{ t.withCar }}</strong>
                    </label>
                    <p class="sub mt-1 ml-7">{{ t.withNote }}</p>
                </div>
                <div>
                    <label class="tick">
                        <input v-model="form.include_outliers" type="checkbox" />
                        <strong>{{ t.outliers }}</strong>
                    </label>
                    <p class="sub mt-1 ml-7">{{ t.outlierNote }}</p>
                </div>
            </section>
        </div>
        <template #footer>
            <button type="button" class="text-action" @click="reset">{{ t.reset }}</button>
            <button type="button" class="btn primary" @click="emit('apply', form); open = false">{{ t.apply }} <ArrowRight :size="17" /></button>
        </template>
    </Sheet>
</template>

<style scoped>
section + section { border-top: 1px solid var(--edge); padding-top: 20px; }
@media (min-width: 368px) and (max-width: 420px) {
    .two-col { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 12px; }
    .field { justify-content: space-between; }
    .select-box { font-size: 14px; padding-inline: 10px; }
}
</style>
