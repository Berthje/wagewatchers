<script setup lang="ts">
import { computed } from 'vue'
import { ChartNoAxesColumn, ChevronDown } from '@lucide/vue'
import { context } from '@/copy/context'
import { filterLabels } from '@/copy/explore'
import { formatMoney, useUI } from '@/lib/ui'
import { deductions } from '@/lib/entry'
import type { Entry, Preview } from '@/lib/types'
import MarkdownExport from './MarkdownExport.vue'

const p = defineProps<{ entry: Preview | Entry, allowExport?: boolean, compact?: boolean }>()
const { t, locale, catalog, path } = useUI({
    ...filterLabels,
    ...context,
    unusual: ['Outside the usual range', 'Buiten het gebruikelijke bereik', 'Hors de la plage habituelle', 'Außerhalb des üblichen Bereichs'],
    outlier: ['Your entry is saved. The default comparison omits the amounts below. People can choose to include statistical outliers.', 'Je bijdrage is bewaard. De standaardvergelijking slaat deze bedragen over. Bezoekers kunnen statistische uitschieters meenemen.', 'Votre contribution est enregistrée. Ces montants sont exclus par défaut. Les visiteurs peuvent inclure les valeurs atypiques.', 'Dein Eintrag bleibt gespeichert. Die folgenden Beträge sind standardmäßig ausgeblendet. Besucher können statistische Ausreißer einbeziehen.'],
    how: ['How we compare', 'Hoe we vergelijken', 'Méthode de comparaison', 'Wie wir vergleichen'],
    receipt: ['Monthly salary receipt', 'Maandelijks loonoverzicht', 'Décompte mensuel', 'Monatsabrechnung'],
    paid: ['Bank deposit', 'Bankstorting', 'Virement reçu', 'Überweisung'],
    included_expenses: ['Expenses & allowances', 'Onkosten en vergoedingen', 'Frais et indemnités', 'Auslagen und Zulagen'],
    included_mobility: ['Mobility payment', 'Mobiliteitsbetaling', 'Versement mobilité', 'Mobilitätszahlung'],
    included_other: ['Other extras', 'Andere extra’s', 'Autres suppléments', 'Weitere Extras'],
    net: ['Net salary without extras', 'Nettoloon zonder extra’s', 'Salaire net hors suppléments', 'Nettolohn ohne Extras'],
    excluded: ['Not included in net comparisons', 'Buiten nettovergelijkingen', 'Exclu des comparaisons nettes', 'Kein Nettovergleich'],
    package: ['Annual benefits', 'Jaarlijkse voordelen', 'Avantages annuels', 'Jährliche Leistungen'],
    known: ['Known annual subtotal', 'Gekend subtotaal per jaar', 'Sous-total annuel connu', 'Bekannter Jahresbetrag'],
    unpriced: ['Value unknown', 'Waarde onbekend', 'Valeur inconnue', 'Wert unbekannt'],
    omitted: ['No extra value added', 'Niet extra meegeteld', 'Aucun ajout au total', 'Kein Aufschlag'],
    cash: ['Annual gross cash', 'Bruto geldloon per jaar', 'Brut annuel en espèces', 'Bruttoauszahlung pro Jahr'],
    estimate: ['Rate × days, illustrative only', 'Tarief × dagen, enkel ter illustratie', 'Tarif × jours, à titre indicatif', 'Satz × Tage, nur Beispiel'],
    details: ['Your answers', 'Je antwoorden', 'Vos réponses', 'Deine Angaben'],
    hours: ['Contract / full-time week', 'Contract / voltijdse week', 'Contrat / temps plein', 'Vertrag / Vollzeit'],
    city: ['City', 'Stad', 'Ville', 'Stadt'],
    notes: ['Notes', 'Notities', 'Notes', 'Notizen'],
    employer: ['Employer', 'Werkgever', 'Employeur', 'Arbeitgeber'],
    commute: ['One-way travel', 'Enkele reis', 'Trajet aller', 'Arbeitsweg'],
    vacation: ['Annual leave', 'Vakantie', 'Congés annuels', 'Urlaub'],
    private: ['Private', 'Privé', 'Privé', 'Privat'],
    rate: ['Days billed', 'Factuurdagen', 'Jours facturés', 'Abrechnungstage'],
    basis: ['Original amount', 'Oorspronkelijk bedrag', 'Montant initial', 'Ursprünglicher Betrag'],
    perDay: ['Hours per day', 'Uren per dag', 'Heures par jour', 'Stunden pro Tag'],
    legal: ['Legal form', 'Rechtsvorm', 'Forme juridique', 'Rechtsform'],
    gross: ['Gross', 'Bruto', 'Brut', 'Brutto'],
    no: ['No', 'Nee', 'Non', 'Nein'],
    yes: ['Yes', 'Ja', 'Oui', 'Ja'],
})
const d = computed(() => p.entry.input)
const pack = computed(() => catalog.value.packs[d.value.country])
const area = computed(() => catalog.value.countries[d.value.country])
const money = (value: string | number | undefined | null, digits = 0) => formatMoney(value,locale.value,digits,area.value.currency)
const dimensions = ['sector','seniority','work_mode','company_size','status'] as const
const receipt = computed(() => p.entry.receipt)
const paidDeductions = computed(() => deductions.filter(k => Number(receipt.value?.deductions[k]) > 0))
const isExtra = (key: string) => !!p.compact && d.value.track === 'employee' && !['gross_month', 'tc_year'].includes(key)
const main = computed(() => Object.entries(p.entry.metrics).filter(([k]) => !isExtra(k)))
const extra = computed(() => Object.entries(p.entry.metrics).filter(([k]) => isExtra(k)))
const b = computed(() => p.entry.breakdown)
const full = computed(() => 'access' in p.entry ? p.entry as Entry : null)
const amountLabel = computed(() => {
    const input = d.value
    if (input.gross) return [t.value.gross, catalog.value.period[input.period || ''], money(input.gross, 2)].join(' · ')
    if (input.rate && input.rate_unit) return [catalog.value.rate_unit[input.rate_unit], money(input.rate, 2)].join(' · ')
    return ''
})
const paidBenefits = computed(() => Object.keys(d.value.benefits || {}).filter(k => d.value.benefits[k].present))
</script>
<template>
    <div class="entry-summary">
        <details v-if="full?.outside_metrics?.length" class="unusual">
            <summary><span class="row"><ChartNoAxesColumn :size="17" />{{ t.unusual }}</span><ChevronDown :size="16" /></summary>
            <p class="sub">{{ t.outlier }}</p>
            <ul><li v-for="key in full.outside_metrics" :key>{{ catalog.metrics[key] }}</li></ul>
            <a class="text-action" :href="path('method')">{{ t.how }}</a>
        </details>
        <dl class="measures">
            <div v-for="[k,v] in main" :key="k">
                <dt>{{ catalog.metrics[k] }}</dt><dd class="num">{{ money(v,2) }}</dd>
            </div>
            <div v-if="b.revenue_scenario"><dt>{{ t.estimate }}</dt><dd>{{ money(b.revenue_scenario,2) }}</dd></div>
        </dl>
        <div v-if="receipt" class="pay-receipt">
            <h3>{{ t.receipt }}</h3>
            <dl v-if="receipt.basis !== 'unknown'">
                <template v-if="receipt.basis === 'deposit'">
                    <div><dt>{{ t.paid }}</dt><dd>{{ money(receipt.amount,2) }}</dd></div>
                    <div v-for="k in paidDeductions" :key="k"><dt>{{ t[k] }}</dt><dd>− {{ money(receipt.deductions[k],2) }}</dd></div>
                </template>
                <div class="net"><dt>{{ t.net }}</dt><dd>{{ money(receipt.net,2) }}</dd></div>
            </dl>
            <p v-else class="sub">{{ t.excluded }}</p>
        </div>
        <div v-if="paidBenefits.length || (!compact && b.gross_cash_year)" class="values">
            <h3>{{ t.package }}</h3>
            <dl>
                <div v-for="key of paidBenefits" :key>
                    <dt>{{ pack.benefits[key].label }}</dt>
                    <dd>{{ b.components[key] !== undefined ? money(b.components[key],2) : b.unpriced.includes(key) ? t.unpriced : t.omitted }}</dd>
                </div>
                <div v-if="b.gross_cash_year"><dt>{{ t.cash }}</dt><dd>{{ money(b.gross_cash_year,2) }}</dd></div>
                <div v-if="b.known_tc_year && !entry.metrics.tc_year"><dt>{{ t.known }}</dt><dd>{{ money(b.known_tc_year,2) }}</dd></div>
            </dl>
        </div>
        <details>
            <summary><span>{{ t.details }}</span><ChevronDown :size="17" /></summary>
            <dl>
                <div v-if="amountLabel"><dt>{{ t.basis }}</dt><dd>{{ amountLabel }}</dd></div>
                <div v-for="[k,v] in extra" :key="k"><dt>{{ catalog.metrics[k] }}</dt><dd>{{ money(v,2) }}</dd></div>
                <div><dt>{{ t.country }}</dt><dd>{{ area.label }}</dd></div>
                <div v-if="d.region"><dt>{{ t.region }}</dt><dd>{{ area.regions[d.region] }}</dd></div>
                <div v-if="d.province && d.country !== 'NL'"><dt>{{ t.province }}</dt><dd>{{ area.provinces[d.province] }}</dd></div>
                <div v-if="d.city"><dt>{{ t.city }}</dt><dd>{{ area.cities[d.city]?.label }}</dd></div>
                <div><dt>{{ t.track }}</dt><dd>{{ catalog.tracks[d.track] }}</dd></div>
                <div v-if="d.raw_title"><dt>{{ t.role }} · {{ t.private }}</dt><dd>{{ d.raw_title }}</dd></div>
                <div v-if="d.role && d.role !== 'other'"><dt>{{ t.role }}</dt><dd>{{ catalog.roles[d.role]?.label }}</dd></div>
                <div v-if="d.experience"><dt>{{ t.experience }}</dt><dd>{{ catalog.experience_years['y'+d.experience_years] || catalog.experience[d.experience] }}</dd></div>
                <div v-if="d.age"><dt>{{ t.age }}</dt><dd>{{ catalog.age_years['y'+d.age_years] || catalog.age[d.age] }}</dd></div>
                <div v-if="d.education"><dt>{{ t.education }}</dt>
                    <dd>{{ [catalog.education[d.education],catalog.study[d.study || '']].filter(Boolean).join(' · ') }}</dd>
                </div>
                <div v-for="(degree,index) in d.additional_degrees" :key="index">
                    <dt>{{ t.education }} {{ index+2 }}</dt><dd>{{ [catalog.education[degree.education],catalog.study[degree.study || '']].filter(Boolean).join(' · ') }}</dd>
                </div>
                <template v-for="k in dimensions" :key="k">
                    <div v-if="d[k]"><dt>{{ t[k] }}</dt><dd>{{ catalog[k][d[k]!] }}</dd></div>
                </template>
                <div v-if="d.weekly_hours"><dt>{{ t.hours }}</dt><dd>{{ +d.weekly_hours }} / {{ Number(d.full_time_hours) }} h</dd></div>
                <div v-if="d.legal_form"><dt>{{ t.legal }}</dt><dd>{{ pack.legal_forms[d.track]?.[d.legal_form] }}</dd></div>
                <div v-if="d.hours_per_day"><dt>{{ t.perDay }}</dt><dd>{{ +d.hours_per_day }}</dd></div>
                <div v-if="d.billable_days"><dt>{{ t.rate }}</dt><dd>{{ +d.billable_days }}</dd></div>
                <div v-if="d.leave_days"><dt>{{ t.vacation }}</dt><dd>{{ +d.leave_days }}</dd></div>
                <div v-if="d.adv_days"><dt>{{ ['BE','NL'].includes(d.country) ? 'ADV / RTT' : t.compensatory }}</dt><dd>{{ +d.adv_days }}</dd></div>
                <div v-if="d.working_days"><dt>{{ t.working_days }}</dt><dd>{{ +d.working_days }}</dd></div>
                <div v-if="d.telework_days !== undefined">
                    <dt>{{ t.homeDays }} · {{ t.compared }}</dt><dd>{{ Number(d.telework_days).toLocaleString(locale) }}</dd>
                </div>
                <div v-else-if="d.remote_days !== undefined"><dt>{{ t.remote_days }} · {{ t.private }}</dt><dd>{{ Number(d.remote_days).toLocaleString(locale) }}</dd></div>
                <div v-if="d.work_life"><dt>{{ t.work_life }}</dt><dd>{{ d.work_life }} / 5</dd></div>
                <div v-if="d.director_gross_month !== undefined"><dt>{{ t.directorPay }}</dt><dd>{{ money(d.director_gross_month,2) }}</dd></div>
                <div v-if="d.agreement"><dt>{{ t.agreement }}</dt><dd>{{ d.agreement }}</dd></div>
                <div v-if="d.pay_scale"><dt>{{ t.pay_scale }}</dt><dd>{{ d.pay_scale }}</dd></div>
                <div v-if="d.commute_minutes !== undefined || d.commute_km"><dt>{{ t.commute }}</dt>
                    <dd>{{ [d.commute_km && +d.commute_km+' km',d.commute_minutes !== undefined && d.commute_minutes+' min'].filter(Boolean).join(' · ') }}</dd>
                </div>
                <template v-for="(line,k) in d.benefits" :key="k">
                    <div><dt>{{ pack.benefits[k].label }}</dt><dd>{{ line.present ? t.yes : t.no }}</dd></div>
                    <template v-for="(field,key) of pack.benefits[k].fields" :key>
                        <div v-if="line[key] !== undefined"><dt>{{ field.label }}</dt>
                            <dd>{{ field.type === 'money' ? money(String(line[key]),2) : field.options ? field.options[String(line[key])] : field.type === 'boolean' ? line[key] ? t.yes : t.no : line[key] }}</dd>
                        </div>
                    </template>
                </template>
                <div v-if="d.company_name"><dt>{{ t.employer }} · {{ t.private }}</dt><dd>{{ d.company_name }}</dd></div>
                <div v-if="d.notes"><dt>{{ t.notes }} · {{ t.private }}</dt><dd>{{ d.notes }}</dd></div>
            </dl>
        </details>
        <MarkdownExport v-if="allowExport && full && full.access.mode === 'owner'" :entry="full" />
    </div>
</template>
<style scoped>
.entry-summary { display: grid; gap: 18px; min-width: 0; align-content: start; }
dl > div { display: flex; justify-content: space-between; gap: 7px 16px; padding: 10px 0; font-size: 14px; align-items: baseline; }
dl > div + div { border-top: 1px solid var(--edge); }
dt { color: var(--muted); font-weight: 560; }
dd { font-weight: 705; font-variant-numeric: tabular-nums; text-align: right; overflow-wrap: anywhere; min-width: 0; }
.measures dd { font-size: 16px; letter-spacing: -.025em; white-space: nowrap; }
h3 { font-size: 16px; margin-bottom: 5px; }
.pay-receipt { background: var(--wash); padding: 20px; border-radius: 17px; }
.pay-receipt dl > div { padding: 6px 0; border-top: none; }
.pay-receipt dl > div.net { border-top: 1px dashed var(--line); margin-top: 8px; padding: 12px 0 0; }
.net dd,.net dt { color: var(--green); font-weight: 710; }
summary { display: flex; align-items: center; justify-content: space-between; padding-block: 10px; font-size: 15px; color: var(--violet); font-weight: 680; }
summary::-webkit-details-marker { display:none; }
details[open] > summary > svg { transform: rotate(180deg); }
.unusual { border-radius: 15px; padding: 2px 16px; background: var(--wash); }
.unusual summary { font-size: 13px; color: var(--copy); }
.unusual ul { font-size: 14px; padding-left: 17px; list-style: disc; margin-top: 6px; }
.unusual a { margin-block: 4px 8px; }
.entry-summary > button { justify-self: start; }
@media (max-width: 485px) { dl > div { font-size: 13px; flex-wrap: wrap; } .measures dd { font-size: 15px; } .pay-receipt { padding: 15px; } }
</style>
