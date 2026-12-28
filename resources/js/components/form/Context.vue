<script setup lang="ts">
import { computed } from 'vue'
import { LockKeyhole } from '@lucide/vue'
import { filterLabels } from '@/copy/explore'
import { useUI } from '@/lib/ui'
import type { Input, Labels } from '@/lib/types'
import SelectBox from '../SelectBox.vue'
import FindOption from '../FindOption.vue'
import AmountField from './AmountField.vue'

defineProps<{ errors: Labels }>()
const data = defineModel<Input>({ required: true })
const { t, catalog } = useUI({
    ...filterLabels,
    optional: ['Optional', 'Optioneel', 'Facultatif', 'Optional'],
    city: ['City of work', 'Werkstad', 'Ville de travail', 'Arbeitsort'],
    commute: ['One-way commute', 'Enkele reis', 'Trajet aller', 'Einfacher Arbeitsweg'],
    distance: ['Distance', 'Afstand', 'Distance', 'Entfernung'],
    duration: ['Journey time', 'Reistijd', 'Durée', 'Fahrzeit'],
    leave: ['Annual leave', 'Vakantie per jaar', 'Congés annuels', 'Jahresurlaub'],
    adv: ['Additional ADV / RTT', 'Extra ADV-dagen', 'Jours de RTT en plus', 'Zusätzliche Ausgleichstage'],
    days: ['days', 'dagen', 'jours', 'Tage'],
    tip: ['Count regular vacation and compensatory days separately.', 'Hou vakantie en inhaalrust apart.', 'Séparez les congés et les jours de récupération.', 'Urlaub und Ausgleichstage getrennt erfassen.'],
    locked: ['Only visible to you', 'Alleen zichtbaar voor jou', 'Visible par vous seul', 'Nur für dich sichtbar'],
    company: ['Employer name', 'Naam werkgever', 'Employeur', 'Arbeitgeber'],
    notes: ['Personal notes', 'Eigen notities', 'Notes personnelles', 'Persönliche Notizen'],
    caution: ['Skip anything that could identify you. Keep names, email addresses and key material out of your notes.', 'Sla herkenbare details over. Geen namen, e-mailadressen of sleutels in notities.', 'Évitez les détails identifiants. Aucun nom, e-mail ou code privé dans vos notes.', 'Vermeide identifizierende Details. Keine Namen, E-Mail-Adressen oder Schlüssel in den Notizen.'],
})
const pack = computed(() => catalog.value.packs[data.value.country])
const cities = computed(() => catalog.value.countries[data.value.country].cities)
const places = computed(() => Object.fromEntries(Object.entries(cities.value).filter(([,v]) => v.region === data.value.region).map(([k,v]) => [k,v.label])))
const keys = ['sector','seniority','company_size','work_mode','status'] as const
</script>
<template>
    <div class="stack">
        <div class="two-col">
            <template v-for="k in keys" :key="k">
                <div v-if="k !== 'status' || data.track === 'employee'" class="field" :data-field="k">
                    <span class="field-name">{{ t[k] }}</span>
                    <SelectBox v-model="data[k]" :label="t[k]" :options="k === 'status' ? pack.status : catalog[k]" :empty="t.optional" />
                    <p v-if="errors[k]" class="field-error">{{ errors[k] }}</p>
                </div>
            </template>
            <div v-if="Object.keys(places).length" class="field" data-field="city">
                <span class="field-name">{{ t.city }}</span>
                <FindOption v-model="data.city" :options="places" :aliases="cities" :label="t.city" :placeholder="t.optional" allow-empty />
                <p v-if="errors.city" class="field-error">{{ errors.city }}</p>
            </div>
        </div>
        <section>
            <h3>{{ t.commute }}</h3>
            <div class="two-col mt-4">
                <AmountField v-model="data.commute_km" :label="t.distance" name="commute_km" :error="errors.commute_km" unit="km" />
                <AmountField v-model="data.commute_minutes" :label="t.duration" name="commute_minutes" :error="errors.commute_minutes" integer unit="min" />
            </div>
        </section>
        <section v-if="data.track === 'employee' || data.track === 'student'">
            <div class="two-col">
                <AmountField v-model="data.leave_days" :label="t.leave" name="leave_days" :error="errors.leave_days" :unit="t.days" />
                <AmountField v-model="data.adv_days" :label="t.adv" name="adv_days" :error="errors.adv_days" :unit="t.days" />
            </div>
            <p class="sub mt-3">{{ t.tip }}</p>
        </section>
        <section class="stack">
            <div>
                <h3 class="row"><LockKeyhole :size="17" />{{ t.locked }}</h3>
                <p class="sub mt-2">{{ t.caution }}</p>
            </div>
            <div class="field" data-field="company_name">
                <label for="employer">{{ t.company }}</label>
                <input id="employer" v-model="data.company_name" class="field-input" type="text" autocomplete="off" maxlength="120" />
                <p v-if="errors.company_name" class="field-error">{{ errors.company_name }}</p>
            </div>
            <div class="field" data-field="notes">
                <label for="notes">{{ t.notes }}</label>
                <textarea id="notes" v-model="data.notes" class="field-input" rows="3" autocomplete="off" maxlength="1500" />
                <p v-if="errors.notes" class="field-error">{{ errors.notes }}</p>
            </div>
        </section>
    </div>
</template>
<style scoped>
section { border-top: 1px solid var(--edge); padding-top: 23px; }
.sub { font-size: 13px; }
</style>
