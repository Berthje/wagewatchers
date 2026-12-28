<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue'
import { useUI } from '@/lib/ui'
import { filterLabels } from '@/copy/explore'
import type { Input, Labels } from '@/lib/types'
import HelpTip from '../HelpTip.vue'
import SelectBox from '../SelectBox.vue'

const p = defineProps<{ name: 'experience' | 'age', errors: Labels }>()
const data = defineModel<Input>({ required: true })
const { t, catalog } = useUI({
    ...filterLabels,
    range: ['Use range', 'Groep', 'Tranche', 'Spanne'],
    exact: ['Exact', 'Exact', 'Précis', 'Genau'],
    years: ['years', 'jaar', 'ans', 'Jahre'],
    ageHint: [
        'Use your age in the pay month. You can enter a range or leave it blank. A comparison only appears for a large enough group.',
        'Neem je leeftijd in de loonmaand. Kies een groep of laat leeg als je wilt. Alleen in grote groepen tonen we een vergelijking.',
        'Indiquez votre âge le mois de la paie, choisissez une tranche ou laissez vide. Seuls les groupes assez grands sont publiés.',
        'Nimm dein Alter im Lohnmonat. Du kannst eine Spanne wählen oder das Feld frei lassen. Nur große Gruppen erscheinen im Vergleich.',
    ],
    experienceHint: [
        'Count completed years across all jobs up to this pay month. Count overlapping jobs once. Use 0 for less than a year.',
        'Tel hele jaren in alle banen tot deze loonmaand. Tel gelijktijdige banen één keer. Vul 0 in voor minder dan een jaar.',
        'Comptez les années complètes tous postes confondus au mois de paie. Comptez une seule fois les périodes simultanées. Moins d’un an vaut 0.',
        'Zähle volle Jahre in allen Berufen bis zum Lohnmonat. Zähle parallele Jobs nur einmal. Unter einem Jahr gilt 0.',
    ],
    optional: ['Optional', 'Optioneel', 'Facultatif', 'Optional'],
    choose: ['Choose', 'Kies', 'Choisir', 'Wählen'],
})
const id = useId()
const field = computed(() => (p.name + '_years') as 'experience_years' | 'age_years')
const exact = computed(() => data.value[field.value])
const usingRange = () => exact.value == null && !!data.value[p.name] && data.value[p.name] !== 'withheld'
const range = ref(usingRange())
watch(data, () => { range.value = usingRange() })
const issue = computed(() => p.errors[field.value] || p.errors[p.name])
function switchMode() {
    range.value = !range.value
    if (range.value) delete data.value[field.value]
    else delete data.value[p.name]
}
function update(event: Event) {
    data.value[field.value] = (event.target as HTMLInputElement).value
    delete data.value[p.name]
}
</script>
<template>
    <div class="field" :data-field="errors[field] ? field : name">
        <div class="years-heading">
            <label :for="id">{{ t[name] }}</label>
            <HelpTip :label="t[name]" :text="name === 'age' ? t.ageHint : t.experienceHint" />
            <button type="button" class="mode" :aria-label="t[name] + ' · ' + (range ? t.exact : t.range)" @click="switchMode">{{ range ? t.exact : t.range }}</button>
        </div>
        <SelectBox v-if="range" :id v-model="data[name]" :options="catalog[name]" :empty="name === 'age' ? t.optional : t.choose"
            :label="t[name]" :aria-invalid="!!issue" />
        <div v-else class="field-input years-input" :class="{ invalid: !!issue }">
            <input :id :value="exact" :name="field" inputmode="numeric" autocomplete="off" type="text" maxlength="3"
                :aria-required="name === 'experience'" :aria-invalid="!!issue" :aria-describedby="issue ? id + '-error' : undefined"
                :placeholder="name === 'age' ? t.optional : '0'" @input="update" />
            <span>{{ t.years }}</span>
        </div>
        <p v-if="issue" :id="id + '-error'" role="status" class="field-error">{{ issue }}</p>
    </div>
</template>
<style scoped>
.years-heading,.years-input { display: flex; align-items: center; min-width: 0; }
.years-heading { flex-wrap: wrap; min-height: 23px; }
.years-heading label { color: var(--ink); font-size: 14px; font-weight: 650; }
.mode { font-weight: 630; color: var(--violet); font-size: 12.5px; margin-left: auto; margin-block: -4px; padding-block: 4px; }
.mode:hover { text-decoration: underline; text-underline-offset: 3px; }
.years-input input { min-width: 0; width: 100%; height: 100%; font-size: 16px; font-weight: 600; outline: none; }
.years-input input::placeholder { font-size: 14px; font-weight: 480; color: var(--quiet); }
.years-input span { font-size: 14px; color: var(--muted); }
.invalid { border-color: var(--warning); }
</style>
