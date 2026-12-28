<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { ArrowRight } from '@lucide/vue'
import { filterLabels } from '@/copy/explore'
import { choices, updateFilters } from '@/lib/filters'
import { loadDirectory } from '@/lib/directory'
import { useUI } from '@/lib/ui'
import type { Filters, Facet, Track } from '@/lib/types'
import HelpTip from './HelpTip.vue'
import Sheet from './Sheet.vue'
import FindOption from './FindOption.vue'
import SelectBox from './SelectBox.vue'

const open = defineModel<boolean>('open', { required: true })
const p = defineProps<{ filters: Filters }>()
const emit = defineEmits<{ apply: [value: Filters] }>()
const { props, t, catalog, locale } = useUI({
    ...filterLabels,
    exact: ['Exact','Exact','Précis','Genau'],
    range: ['Range','Groep','Tranche','Spanne'],
    help: [
        'Exact filters use completed years only. You can switch to a range if too few people match.',
        'Exacte filters gebruiken hele jaren. Kies een groep als er te weinig mensen overeenkomen.',
        'Les filtres précis portent sur les années révolues. Choisissez une tranche si les résultats sont rares.',
        'Die genaue Suche verwendet volle Jahre. Bei zu wenigen Treffern kannst du eine Spanne wählen.',
    ],
    retry: ['Reload locations', 'Locaties herladen', 'Recharger les lieux', 'Orte neu laden'],
    studies: [
        'A person can match any of their qualifications. Level and field must belong to the same qualification.',
        'Elk diploma kan meetellen. Niveau en richting moeten bij hetzelfde diploma horen.',
        'Chaque diplôme peut correspondre. Niveau et domaine doivent relever du même diplôme.',
        'Jeder Abschluss kann passen. Stufe und Fach müssen zum selben Abschluss gehören.',
    ],
})
const form = ref<Filters>({ ...p.filters })
const exact = ref<Record<'experience'|'age',boolean>>({experience:false,age:false})
const retry = ref(false)
const area = computed(() => catalog.value.countries[form.value.country])
const regionNames = computed(() => Object.fromEntries(Object.entries(area.value.regionAliases || {}).map(([k,aliases]) => [k,{aliases}])))
const provinceNames = computed(() => Object.fromEntries(Object.entries(area.value.provinceAliases || {}).map(([k,aliases]) => [k,{aliases}])))
const towns = computed(() => Object.fromEntries(Object.entries(area.value.cities).map(([k,v]) =>
    [k,[area.value.provinces[v.province || ''],area.value.regions[v.region]].filter((s,i,a) => s && a.indexOf(s) === i).join(' · ')])))
async function load() {
    const code = form.value.country
    retry.value = false
    try { await loadDirectory(locale.value,code) } catch { if (form.value.country === code) retry.value = true }
}
watch(open, show => {
    if (!show) return
    form.value = { ...p.filters }
    exact.value = {experience:!!p.filters.experience_years,age:!!p.filters.age_years}
    void load()
})
watch(() => form.value.country, () => { if (open.value) void load() })
function flip(key:'experience'|'age') {
    exact.value[key] = !exact.value[key]
    delete form.value[key]
    delete form.value[(key + '_years') as Facet]
}
const apply = (patch: Partial<Filters>) => { form.value = updateFilters(form.value, patch, props.value.trackMetrics) }
const group1: Facet[] = ['family','region','province','city','hours_band','status']
const group2: Facet[] = ['experience','age','education','study','seniority']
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
                        <FindOption :jobs="form.country" :model-value="form.role" :options="choices(catalog,form,'role')" :label="t.role" :aliases="catalog.roles"
                            :placeholder="t.everyone" allow-empty @update:model-value="role => apply({role})" />
                    </div>
                    <template v-for="k in group1" :key="k">
                        <div v-if="(k !== 'province' || form.country !== 'NL') && Object.keys(choices(catalog,form,k)).length" class="field">
                            <span class="field-name">{{ t[k] }}</span>
                            <FindOption v-if="k === 'city' || k === 'province' || (k === 'region' && Object.keys(area.regions).length > 14)"
                                :options="choices(catalog,form,k)" :label="t[k]" :model-value="form[k]" :placeholder="t.all" allow-empty
                                :aliases="k === 'city' ? area.cities : k === 'province' ? provinceNames : regionNames" :details="k === 'city' ? towns : undefined"
                                @update:model-value="v => apply({[k]:v})" />
                            <SelectBox v-else :options="choices(catalog,form,k)" :label="t[k]" :model-value="form[k]" :empty="t.all"
                                @update:model-value="v => apply({[k]: v})" />
                        </div>
                    </template>
                </div>
            </section>
            <button v-if="retry" class="text-action" type="button" @click="load">{{ t.retry }}</button>
            <section v-for="(set, i) of [group2, group3]" :key="i" class="stack">
                <h3>{{ i === 0 ? t.who : t.details }}</h3>
                <div class="two-col">
                    <template v-for="k in set" :key="k">
                        <div v-if="Object.keys(choices(catalog,form,k)).length" class="field">
                            <span class="field-name facet-head">{{ t[k] }}
                                <template v-if="k === 'experience' || k === 'age'">
                                    <HelpTip :label="t[k]" :text="t.help" />
                                    <button type="button" class="text-action" :aria-label="t[k] + ' · ' + (exact[k] ? t.range : t.exact)" @click="flip(k)">
                                        {{ exact[k] ? t.range : t.exact }}
                                    </button>
                                </template>
                                <HelpTip v-if="k === 'study'" :label="t.study" :text="t.studies" />
                            </span>
                            <FindOption v-if="(k === 'experience' || k === 'age') && exact[k]"
                                :options="catalog[k === 'age' ? 'age_years' : 'experience_years']"
                                :model-value="form[k === 'age' ? 'age_years' : 'experience_years']" :label="k === 'age' ? t.age_years : t.experience_years"
                                :placeholder="t.all" allow-empty @update:model-value="v => apply({[k+'_years']:v})" />
                            <FindOption v-else-if="k === 'study' || k === 'sector' || k === 'benefit'" :options="choices(catalog,form,k)"
                                v-model="form[k]" :label="t[k]" :placeholder="t.all" allow-empty />
                            <SelectBox v-else :options="choices(catalog,form,k)" v-model="form[k]" :label="t[k]" :empty="t.all" />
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
.facet-head { min-height: 23px; display: flex; align-items: center; flex-wrap: wrap; }
.facet-head button { font-size: 13px; margin-left: auto; }
section + section { border-top: 1px solid var(--edge); padding-top: 20px; }
@media (min-width: 368px) and (max-width: 420px) {
    .two-col { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 12px; }
    .field { justify-content: space-between; }
    .select-box { font-size: 14px; padding-inline: 10px; }
}
</style>
