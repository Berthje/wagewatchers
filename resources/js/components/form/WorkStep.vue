<script setup lang="ts">
import { computed } from 'vue'
import { BriefcaseBusiness, MapPin, Search } from '@lucide/vue'
import { filterLabels } from '@/copy/explore'
import { useUI } from '@/lib/ui'
import type { Input, Labels, Track } from '@/lib/types'
import { changeMarket } from '@/lib/entry'
import FindOption from '../FindOption.vue'
import SelectBox from '../SelectBox.vue'

defineProps<{ errors: Labels }>()
const data = defineModel<Input>({ required: true })
const { t, catalog } = useUI({
    ...filterLabels,
    choose: ['Choose', 'Kies', 'Choisir', 'Wählen'],
    search: ['Find your job title', 'Zoek je functie', 'Recherchez votre métier', 'Beruf suchen'],
    rawTitle: ['Your job title', 'Je functietitel', 'Intitulé de votre poste', 'Deine Berufsbezeichnung'],
    context: ['No match? Choose Other at the bottom to enter your title privately.', 'Geen resultaat? Kies onderaan Andere om je titel privé in te vullen.', 'Aucun résultat ? Choisissez Autre en bas pour saisir un intitulé privé.', 'Kein Treffer? Wähle unten Sonstige für eine private Berufsbezeichnung.'],
    private: ['Your title stays private. Unclassified roles don’t enter public comparisons.', 'Je titel blijft privé. Niet-ingedeelde functies tellen niet mee in openbare vergelijkingen.', 'L’intitulé reste privé. Les métiers non classés sont exclus des comparaisons publiques.', 'Der Titel bleibt privat. Unklassifizierte Berufe werden in Vergleichen ausgelassen.'],
    total: ['Total work experience', 'Totale werkervaring', 'Expérience professionnelle totale', 'Gesamte Berufserfahrung'],
    broad: ['Choose a broad band or keep your age and education private.', 'Kies een brede groep of houd leeftijd en diploma privé.', 'Choisissez une tranche ou gardez votre âge et diplôme privés.', 'Wähle eine Gruppe oder behalte Alter und Abschluss für dich.'],
})
const countries = computed(() => Object.fromEntries(Object.entries(catalog.value.countries).map(([k,v]) => [k,v.label])))
const roles = computed(() => Object.fromEntries(Object.entries(catalog.value.roles).map(([k,v]) => [k,v.label])))
const places = computed(() => catalog.value.countries[data.value.country])
function change(country: string, track: Track) {
    if (country === data.value.country && track === data.value.track) return
    data.value = changeMarket(data.value,country,track)
}
</script>
<template>
    <div class="stack">
        <div class="two-col market">
            <div class="field">
                <span class="field-name">{{ t.country }}</span>
                <SelectBox kind="country" :label="t.country" :options="countries" :model-value="data.country"
                    @update:model-value="key => key && change(key,data.track)" />
            </div>
            <div class="field">
                <span class="field-name">{{ t.track }}</span>
                <SelectBox kind="track" :label="t.track" :options="catalog.tracks" :model-value="data.track"
                    @update:model-value="key => key && change(data.country,key as Track)"><BriefcaseBusiness :size="17" /></SelectBox>
            </div>
        </div>
        <div class="field" data-field="role">
            <span class="field-name">{{ t.role }}</span>
            <FindOption :model-value="data.role" :invalid="!!errors.role" :options="roles" :aliases="catalog.roles" :label="t.role"
                :placeholder="t.search" @update:model-value="role => {data.role = role; delete data.raw_title}">
                <Search :size="17" />
            </FindOption>
            <p v-if="errors.role" class="field-error">{{ errors.role }}</p>
            <p v-else-if="!data.role" class="sub">{{ t.context }}</p>
        </div>
        <div v-if="data.role === 'other'" class="field" data-field="raw_title">
            <label for="job_title">{{ t.rawTitle }}</label>
            <input id="job_title" v-model="data.raw_title" class="field-input" type="text" maxlength="120" autocomplete="off" :aria-invalid="!!errors.raw_title" />
            <p class="sub">{{ t.private }}</p>
            <p v-if="errors.raw_title" class="field-error">{{ errors.raw_title }}</p>
        </div>
        <div class="field" data-field="region">
            <span class="field-name">{{ t.region }}</span>
            <SelectBox :model-value="data.region" :options="places.regions" :label="t.region" :empty="t.choose"
                :aria-invalid="!!errors.region" @update:model-value="region => {data.region=region;delete data.city}"><MapPin :size="17" /></SelectBox>
            <p v-if="errors.region" class="field-error">{{ errors.region }}</p>
        </div>
        <fieldset data-field="experience">
            <legend class="field-name mb-2">{{ t.total }}</legend>
            <div class="xp">
                <button v-for="(label,key) in catalog.experience" :key type="button" class="choice-key"
                    :aria-pressed="data.experience === key" @click="data.experience = key">{{ label }}</button>
            </div>
            <p v-if="errors.experience" class="field-error mt-2">{{ errors.experience }}</p>
        </fieldset>
        <div>
            <div class="two-col">
                <div v-for="k in (['age','education'] as const)" :key="k" class="field" :data-field="k">
                    <span class="field-name">{{ t[k] }}</span>
                    <SelectBox v-model="data[k]" :label="t[k]" :options="catalog[k]" :empty="t.choose" :aria-invalid="!!errors[k]" />
                    <p v-if="errors[k]" class="field-error">{{ errors[k] }}</p>
                </div>
            </div>
            <p class="sub mt-2">{{ t.broad }}</p>
        </div>
    </div>
</template>
<style scoped>
.market { grid-template-columns: minmax(0,.82fr) minmax(0,1.18fr); }
.xp { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; }
.sub { font-size: 13px; }
@media (max-width: 555px) {
    .market { grid-template-columns: minmax(0, 1fr); gap: 16px; }
    .xp { grid-template-columns: repeat(2, minmax(0,1fr)); }
}
</style>
