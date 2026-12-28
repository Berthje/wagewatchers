<script setup lang="ts">
import { computed, ref } from 'vue'
import { CalendarDays, LockKeyhole, Route, ScrollText, Wallet } from '@lucide/vue'
import { context } from '@/copy/context'
import { filterLabels } from '@/copy/explore'
import { setHomeDays } from '@/lib/entry'
import { useUI } from '@/lib/ui'
import type { Input, Labels } from '@/lib/types'
import SelectBox from '../SelectBox.vue'
import AmountField from './AmountField.vue'
import ContextSection from './ContextSection.vue'

const p = defineProps<{ errors: Labels }>()
const data = defineModel<Input>({ required: true })
const { t, catalog } = useUI({
    ...filterLabels,
    ...context,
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
// Keep form choices disjoint. A saved interval remains selectable when editing its own entry.
const employerSizes = computed(() => Object.fromEntries(Object.entries(catalog.value.company_size)
    .filter(([id]) => ['1_10','11_50','51_200','201_500','501_999','1000_plus'].includes(id) || id === data.value.company_size)))
const keys = ['sector','seniority','company_size','work_mode','status'] as const
const leave = computed(() => data.value.track === 'employee' || data.value.track === 'student')
const employee = computed(() => data.value.track === 'employee')
const compareDays = ref(employee.value && data.value.telework_days != null)
const home = computed(() => data.value.telework_days ?? data.value.remote_days)
function changeWorkDays(v: string | number | undefined) {
    data.value.working_days = String(v ?? '')
    if (compareDays.value) setHomeDays(data.value, home.value, true)
}
function shareWeek(include: boolean) {
    compareDays.value = include
    // A public-only answer has no private schedule to fall back to.
    setHomeDays(data.value, include || data.value.working_days ? home.value : undefined, include)
}
const group = (...names: string[]) => ({
    filled: names.some(k => data.value[k] !== undefined && data.value[k] !== ''),
    issue: names.some(k => Boolean(p.errors[k])),
})
</script>
<template>
    <div class="stack">
        <div class="two-col">
            <template v-for="k in keys" :key="k">
                <div v-if="k !== 'status' || data.track === 'employee'" class="field" :data-field="k">
                    <span class="field-name">{{ t[k] }}</span>
                    <SelectBox v-model="data[k]" :label="t[k]" :options="k === 'status' ? pack.status : k === 'company_size' ? employerSizes : catalog[k]" :empty="t.optional" />
                    <p v-if="errors[k]" class="field-error">{{ errors[k] }}</p>
                </div>
            </template>
        </div>
        <div class="panels">
        <ContextSection :title="leave ? t.journey : t.commute" v-bind="group('commute_km','commute_minutes','leave_days','adv_days')">
            <template #icon><Route :size="17" /></template>
            <p class="field-name">{{ t.commute }}</p>
            <div class="two-col">
                <AmountField v-model="data.commute_km" :label="t.distance" name="commute_km" :error="errors.commute_km" unit="km" />
                <AmountField v-model="data.commute_minutes" :label="t.duration" name="commute_minutes" :error="errors.commute_minutes" integer unit="min" />
            </div>
            <div v-if="leave" class="two-col">
                <AmountField v-model="data.leave_days" :label="t.leave" name="leave_days" :error="errors.leave_days" :unit="t.days" />
                <AmountField v-model="data.adv_days" :label="['BE','NL'].includes(data.country) ? t.adv : t.compensatory" name="adv_days" :error="errors.adv_days" :unit="t.days" />
            </div>
            <p v-if="leave" class="sub">{{ t.tip }}</p>
        </ContextSection>
        <ContextSection :title="t.remote" v-bind="group('remote_days','telework_days','working_days','work_life')">
            <template #icon><CalendarDays :size="17" /></template>
            <div class="two-col">
                <AmountField :model-value="data.working_days" :label="t.working_days" name="working_days"
                    :error="errors.working_days" :unit="t.days" @update:model-value="changeWorkDays" />
                <AmountField :model-value="home" :name="compareDays ? 'telework_days' : 'remote_days'"
                    :label="employee ? t.homeDays : t.remote_days" :tip="employee ? t.homeDaysTip : undefined"
                    :error="errors.telework_days || errors.remote_days" :unit="t.days"
                    @update:model-value="v => setHomeDays(data, v, compareDays)" />
            </div>
            <div v-if="employee">
                <label class="tick">
                    <input type="checkbox" :checked="compareDays" @change="shareWeek(($event.target as HTMLInputElement).checked)" />
                    {{ t.compareDays }}
                </label>
                <p class="sub mt-2 ml-7" aria-live="polite">{{ compareDays ? t.sharedWeek : t.privateWeek }}</p>
            </div>
            <p v-else class="sub">{{ t.dayHint }} {{ t.privacyHint }}</p>
            <fieldset data-field="work_life">
                <legend class="field-name">{{ t.work_life }} · {{ t.locked }}</legend>
                <div class="rating">
                    <button v-for="n in 5" :key="n" type="button" class="choice-key"
                        :aria-pressed="Number(data.work_life) === n" @click="data.work_life = Number(data.work_life) === n ? '' : String(n)">{{ n }}</button>
                </div>
                <div class="between sub mt-1"><span>{{ t.low }}</span><span>{{ t.high }}</span></div>
                <p v-if="errors.work_life" class="field-error">{{ errors.work_life }}</p>
            </fieldset>
        </ContextSection>
        <div class="privacy">
            <h3 class="row"><LockKeyhole :size="16" />{{ t.locked }}</h3>
            <p class="sub mt-1">{{ t.privacyHint }}</p>
        </div>
        <ContextSection v-if="data.track === 'employee'" :title="t.contract" v-bind="group('agreement','pay_scale')">
            <template #icon><ScrollText :size="17" /></template>
            <div v-for="k in (['agreement','pay_scale'] as const)" :key="k" class="field" :data-field="k">
                <label :for="k">{{ t[k] }}</label>
                <input :id="k" v-model="data[k]" class="field-input" type="text" autocomplete="off" maxlength="80" :aria-invalid="Boolean(errors[k])" />
                <p v-if="errors[k]" class="field-error">{{ errors[k] }}</p>
            </div>
        </ContextSection>
        <ContextSection v-if="data.track === 'freelance_company'" :title="t.director" v-bind="group('director_gross_month')">
            <template #icon><Wallet :size="17" /></template>
            <AmountField v-model="data.director_gross_month" name="director_gross_month" unit="money" :label="t.directorPay"
                :hint="t.directorHint" :error="errors.director_gross_month" />
        </ContextSection>
        <ContextSection :title="t.company + ' · ' + t.notes" v-bind="group('company_name','notes')">
            <template #icon><LockKeyhole :size="17" /></template>
            <p class="sub">{{ t.caution }}</p>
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
        </ContextSection>
        </div>
    </div>
</template>
<style scoped>
.panels { display: grid; gap: 10px; grid-template-columns: minmax(0, 1fr); }
.privacy { padding: 18px 0 6px; }
.privacy h3 { font-size: 15px; }
.privacy svg { color: var(--violet); }
.rating { display: grid; grid-template-columns: repeat(5,minmax(0,1fr)); gap: 6px; margin-top: 9px; }
.rating .choice-key { min-height: 41px; }
.sub { font-size: 13px; }
</style>
