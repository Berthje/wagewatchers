<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useUI } from '@/lib/ui'
import { decimal } from '@/lib/entry'
import type { Input, Labels } from '@/lib/types'
import SelectBox from '../SelectBox.vue'
import PayMonth from './PayMonth.vue'
import NetPay from './NetPay.vue'
import AmountField from './AmountField.vue'

defineProps<{ errors: Labels }>()
const data = defineModel<Input>({ required: true })
const { t, catalog, currency } = useUI({
    gross: ['Gross base pay', 'Brutobasisloon', 'Salaire brut de base', 'Bruttogrundgehalt'],
    period: ['Pay period', 'Loonperiode', 'Période de paie', 'Zeitraum'],
    base: ['Use your contracted amount before tax, excluding bonuses, holiday pay and benefits. Net only? Leave gross blank.', 'Gebruik je basisloon vóór belasting, zonder premies, vakantiegeld of voordelen. Alleen netto? Laat bruto leeg.', 'Indiquez le brut contractuel, hors primes, pécule et avantages. Si vous connaissez seulement le net, laissez le brut vide.', 'Vertragslohn vor Steuern, ohne Boni, Urlaubsgeld oder Extras. Nur Netto bekannt? Brutto leer lassen.'],
    hours: ['Contracted hours per week', 'Contracturen per week', 'Heures par semaine', 'Wochenstunden laut Vertrag'],
    normHelp: [
        'Use the standard weekly hours for a full-time contract at your employer. For example, 30 hours out of 40 is 75% full-time.',
        'Neem de normale voltijdse werkweek bij je werkgever. Zo is 30 uur van 40 bijvoorbeeld 75% voltijds.',
        'Indiquez les heures normales à temps plein chez votre employeur. Par exemple, 30 heures sur 40 représentent 75 %.',
        'Nutze die übliche Vollzeitwoche in deinem Betrieb. 30 von 40 Stunden entsprechen beispielsweise 75 %.',
    ],
    norm: ['Full-time hours per week here', 'Voltijds per week bij jou', 'Temps plein par semaine ici', 'Vollzeitstunden pro Woche'],
    full: ['These are full-time hours at my workplace', 'Dit is voltijds bij mijn werkgever', 'C’est un temps plein chez mon employeur', 'Das ist bei uns Vollzeit'],
    rate: ['Invoice rate, excluding VAT', 'Tarief exclusief btw', 'Tarif hors TVA', 'Honorarsatz ohne MwSt.'],
    rateUnit: ['Rate unit', 'Eenheid', 'Unité', 'Einheit'],
    perDay: ['Hours per billed day', 'Uren per factuurdag', 'Heures par jour facturé', 'Stunden pro Abrechnungstag'],
    days: ['Billed days per year', 'Factuurdagen per jaar', 'Jours facturés par an', 'Abgerechnete Tage pro Jahr'],
    revenue: ['Annual turnover, excluding VAT', 'Jaaromzet exclusief btw', 'Chiffre d’affaires annuel hors TVA', 'Jahresumsatz ohne MwSt.'],
    business: ['Share a rate, actual billed revenue or both. Keep your personal payout separate.', 'Deel je tarief, werkelijke omzet of beide. Houd je eigen uitkering apart.', 'Partagez votre tarif ou le montant facturé, ou les deux. Séparez votre rémunération personnelle.', 'Gib deinen Satz, den tatsächlich fakturierten Umsatz oder beides an. Trenne persönliche Entnahmen.'],
    legal: ['Legal form', 'Rechtsvorm', 'Forme juridique', 'Rechtsform'],
    retainer: ['Fee, excluding VAT', 'Ereloon exclusief btw', 'Honoraires hors TVA', 'Honorar ohne MwSt.'],
    stipend: ['Monthly award', 'Maandelijkse beurs', 'Bourse mensuelle', 'Monatliches Stipendium'],
    basis: ['Amount basis', 'Soort bedrag', 'Nature du montant', 'Betragsart'],
    wage: ['Hourly pay', 'Uurloon', 'Salaire horaire', 'Stundenlohn'],
    optional: ['Optional', 'Optioneel', 'Facultatif', 'Optional'],
})
const netOpen = ref(Boolean(data.value.net_basis))
const same = ref(!data.value.full_time_hours || Number(data.value.weekly_hours) === Number(data.value.full_time_hours))
watch(() => data.value.weekly_hours, value => {
    if (same.value) data.value.full_time_hours = value
})
watch(same, yes => { data.value.full_time_hours = yes ? data.value.weekly_hours : '' })
const pack = computed(() => catalog.value.packs[data.value.country])
const annualHint = computed(() => data.value.period === 'month' && Number(decimal(data.value.gross,currency.value)) >= 20000 * pack.value.scale)
const rateUnits = computed(() => Object.fromEntries((data.value.track === 'regulated_fee' ? ['month','hour','case'] : ['day','hour'])
    .map(k => [k,catalog.value.rate_unit[k]])))
const basis = computed(() => data.value.track === 'student' ? { gross: catalog.value.basis.gross, net: catalog.value.basis.net } : catalog.value.basis)
</script>
<template>
    <div class="stack">
        <PayMonth v-model="data.effective_month" :from="pack.from" />
        <p v-if="errors.effective_month" class="field-error" role="alert">{{ errors.effective_month }}</p>
        <template v-if="data.track === 'employee'">
            <section>
                <div class="two-col split-amount">
                    <AmountField v-model="data.gross" :error="errors.gross" :label="t.gross" :tip="t.base" name="gross" unit="money" />
                    <div class="field" data-field="period"><span class="field-name">{{ t.period }}</span>
                        <SelectBox v-model="data.period" :options="catalog.period" :label="t.period" kind="period" :aria-invalid="!!errors.period" />
                        <p v-if="errors.period" class="field-error">{{ errors.period }}</p>
                    </div>
                </div>
                <p class="sub mt-2">{{ data.period === pack.period ? pack.hint : t.base }}</p>
                <p v-if="annualHint" role="status" class="form-warning mt-2">{{ catalog.warnings.check_monthly_pay }}</p>
            </section>
            <section>
                <div class="hours-row">
                    <AmountField v-model="data.weekly_hours" :error="errors.weekly_hours" :label="t.hours" :tip="t.normHelp" name="weekly_hours" required unit="h" />
                    <div class="hours-presets">
                        <button v-for="h in ['36','38','40']" :key="h" type="button" class="choice-key"
                            :aria-pressed="Number(data.weekly_hours) === +h" @click="data.weekly_hours = h">{{ h }}</button>
                    </div>
                </div>
                <label class="tick mt-3"><input v-model="same" type="checkbox"/>{{ t.full }}</label>
                <AmountField v-if="!same" v-model="data.full_time_hours" class="mt-4" :error="errors.full_time_hours" :label="t.norm" :tip="t.normHelp" name="full_time_hours" required unit="h" />
            </section>
            <NetPay v-model="data" v-model:open="netOpen" :errors />
        </template>
        <template v-else-if="data.track.startsWith('freelance') || data.track === 'regulated_fee'">
            <p v-if="data.track !== 'regulated_fee'" class="sub">{{ t.business }}</p>
            <div class="two-col">
                <AmountField v-model="data.rate" :error="errors.rate" :label="data.track === 'regulated_fee' ? t.retainer : t.rate" name="rate" unit="money" />
                <div class="field">
                    <span class="field-name">{{ t.rateUnit }}</span>
                    <SelectBox v-model="data.rate_unit" :options="rateUnits" :label="t.rateUnit" :aria-invalid="!!errors.rate_unit" />
                    <p v-if="errors.rate_unit" class="field-error">{{ errors.rate_unit }}</p>
                </div>
            </div>
            <template v-if="data.track !== 'regulated_fee'">
                <div class="two-col">
                    <AmountField v-model="data.hours_per_day" :error="errors.hours_per_day" :label="t.perDay" name="hours_per_day" unit="h" :placeholder="t.optional" />
                    <AmountField v-model="data.billable_days" :error="errors.billable_days" :label="t.days" name="billable_days" :placeholder="t.optional" />
                </div>
                <AmountField v-model="data.turnover" :error="errors.turnover" :label="t.revenue" name="turnover" unit="money" />
                <div class="field">
                    <span class="field-name">{{ t.legal }}</span>
                    <SelectBox v-model="data.legal_form" :options="catalog.packs[data.country].legal_forms[data.track]" :label="t.legal" :empty="t.optional" />
                </div>
                <p v-if="Number(decimal(data.billable_days)) > 260" role="status" class="form-warning">{{ catalog.warnings.check_billable_days }}</p>
            </template>
        </template>
        <template v-else>
            <div class="two-col">
                <AmountField v-if="data.track === 'stipend_fellowship'" v-model="data.award" :label="t.stipend" name="award" required unit="money" :error="errors.award" />
                <AmountField v-else v-model="data.rate" :label="t.wage" name="rate" required unit="money" :error="errors.rate" />
                <div class="field">
                    <span class="field-name">{{ t.basis }}</span>
                    <SelectBox v-model="data.basis" :options="basis" :label="t.basis" />
                </div>
            </div>
        </template>
    </div>
</template>

<style scoped>
.hours-row { display: flex; align-items: flex-end; gap: 12px; }
.hours-row .field { flex: 1; }
.hours-presets { display: flex; align-items: center; gap: 7px; }
.hours-presets .choice-key { width: 52px; }
.split-amount { grid-template-columns: minmax(0,1.15fr) minmax(0,1fr); align-items: start; }
.sub { font-size: 13px; }
@media (max-width: 560px) {
    .hours-presets { gap: 5px; }
    .hours-presets .choice-key { width: 41px; }
}
@media (max-width: 430px) {
    .hours-row { flex-direction: column; align-items: stretch; gap: 8px; }
    .hours-presets .choice-key { min-height: 36px; width: auto; flex: 1; }
    .split-amount { grid-template-columns: minmax(0,1fr); }
}
</style>
