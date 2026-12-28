<script setup lang="ts">
import { computed, watch } from 'vue'
import { Check, ChevronDown, CircleHelp, ReceiptText, Wallet } from '@lucide/vue'
import { decimal, deductions, netReceipt } from '@/lib/entry'
import { useUI } from '@/lib/ui'
import type { Input, Labels } from '@/lib/types'
import AmountField from './AmountField.vue'

const p = defineProps<{ errors: Labels }>()
const data = defineModel<Input>({ required: true })
const { t, money, currency, catalog } = useUI({
    title: ['Monthly net pay', 'Maandelijks nettoloon', 'Salaire net mensuel', 'Monatlicher Nettolohn'],
    optional: ['Optional with gross pay', 'Optioneel bij brutoloon', 'Facultatif si brut renseigné', 'Optional bei Bruttoangabe'],
    helper: ['Enter salary after tax and deductions. Keep net allowances, mobility and one-off extras separate.', 'Gebruik je loon na belastingen en inhoudingen. Hou nettovergoedingen, mobiliteit en eenmalige extra’s apart.', 'Indiquez le salaire après impôts et retenues. Séparez les indemnités nettes, la mobilité et les primes ponctuelles.', 'Lohn nach Steuern und Abzügen. Nettozulagen, Mobilität und Einmalzahlungen bitte getrennt angeben.'],
    salary_only: ['Salary only', 'Enkel loon', 'Salaire seul', 'Nur Gehalt'],
    deposit: ['Bank deposit', 'Bankstorting', 'Virement reçu', 'Überweisung'],
    unknown: ['Unsure', 'Ik twijfel', 'Pas sûr', 'Unsicher'],
    breakdown: ['Use only the amount already in this month’s transfer. Choose None if your employer paid it separately.',
        'Gebruik alleen het bedrag in deze storting. Kies Geen als je werkgever het apart betaalde.',
        'Ne comptez que le montant compris dans ce virement. Choisissez Aucun pour un paiement séparé.',
        'Nutze nur den Betrag in der aktuellen Überweisung. Wähle Keine, wenn er separat ausgezahlt wurde.'],
    choose: ['Which amount do you have?', 'Welk bedrag ken je?', 'De quel montant disposez-vous ?', 'Welchen Betrag kennst du?'],
    net: ['Net salary without extras', 'Nettoloon zonder extra’s', 'Salaire net hors compléments', 'Nettolohn ohne Extras'],
    full: ['Full monthly bank deposit', 'Totale maandelijkse storting', 'Virement mensuel total', 'Gesamter monatlicher Geldeingang'],
    receipt: ['Only subtract money inside this deposit', 'Trek alleen bedragen in deze storting af', 'Déduisez uniquement les montants inclus dans ce virement', 'Nur Beträge dieser Überweisung abziehen'],
    note: ['Leave out meal cards, leases, separate transfers and the full annual mobility budget. Enter the cash you received after deductions.', 'Laat maaltijdcheques, leases, aparte stortingen en het volledige jaarbudget weg. Vul alleen ontvangen geld na inhoudingen in.', 'Excluez les chèques-repas, le leasing, les virements séparés et le budget mobilité annuel. Saisissez le montant reçu après retenues.', 'Keine Essenskarten, Leasingkosten, separaten Zahlungen oder Jahresbudgets. Nur das tatsächlich erhaltene Geld nach Abzügen angeben.'],
    included_expenses: ['Net allowances & expenses', 'Netto- en onkostenvergoedingen', 'Indemnités nettes et frais', 'Nettozulagen und Auslagen'],
    included_mobility: ['Mobility budget paid to you', 'Uitbetaald mobiliteitsbudget', 'Budget mobilité versé', 'Ausgezahltes Mobilitätsbudget'],
    included_other: ['Other extras or one-off pay', 'Andere extra’s of eenmalig loon', 'Autres suppléments ponctuels', 'Weitere Extras oder Einmalzahlungen'],
    none: ['None', 'Geen', 'Aucun', 'Keine'],
    skipped: ['We’ll use gross pay only. An unclear deposit stays out of net comparisons.', 'We gebruiken alleen je brutoloon. Een onduidelijke storting telt niet mee voor nettovergelijkingen.', 'Seul le brut sera utilisé. Un virement incertain est exclu des comparaisons nettes.', 'Wir verwenden nur den Bruttolohn. Unklare Zahlungen bleiben aus Nettovergleichen heraus.'],
    keep: ['We’ll keep this amount exactly as entered. Adding benefits later won’t reduce it.', 'Dit bedrag blijft ongewijzigd, ook als je later voordelen toevoegt.', 'Ce montant reste tel quel. Les avantages ajoutés ensuite ne le réduiront pas.', 'Der Betrag bleibt unverändert. Später erfasste Leistungen mindern ihn nicht.'],
    detached: ['Your deposit deductions are set aside. They won’t be submitted in this mode.', 'De aftrekposten zijn apart gezet. Ze worden zo niet meegestuurd.', 'Les déductions sont mises de côté et ne seront pas envoyées dans ce mode.', 'Die Abzüge sind zurückgestellt. In diesem Modus werden sie nicht übermittelt.'],
    explain: ['The amount used for net comparisons', 'Bedrag voor de nettovergelijking', 'Montant utilisé pour comparer le net', 'Betrag für den Nettovergleich'],
    missing: ['Enter each amount or choose None.', 'Vul elk bedrag in of kies Geen.', 'Indiquez chaque montant ou choisissez Aucun.', 'Gib jeden Betrag ein oder wähle Keine.'],
    negative: ['Deductions must leave a positive salary. Check the amounts or choose Unsure.', 'Het resterende loon moet positief zijn. Controleer of kies Ik twijfel.', 'Le salaire restant doit être positif. Vérifiez ou choisissez Pas sûr.', 'Der Restlohn muss positiv sein. Bitte prüfen oder Unsicher wählen.'],
})
const choices = { salary_only: ReceiptText, deposit: Wallet, unknown: CircleHelp }
const net = computed(() => netReceipt(data.value,currency.value))
const open = defineModel<boolean>('open', { required: true })
watch(() => p.errors, issues => {
    if (['net_basis','net_amount', ...deductions].some(k => issues[k])) open.value = true
})
function switchBasis(basis: string) {
    if (basis === data.value.net_basis) return
    const old = data.value.net_basis
    if (old === 'salary_only') prior.salary_only = data.value.net_amount
    if (old === 'deposit') prior.deposit = data.value.net_amount
    data.value.net_basis = basis
    data.value.net_amount = prior[basis] || ''
}
const prior: Record<string, string | undefined> = {}
</script>
<template>
    <section class="net-panel" :class="{ expanded: open }" data-field="net_basis">
        <button type="button" class="net-head" :aria-expanded="open" @click="open = !open">
            <span><b>{{ t.title }}</b><small>{{ net && net > 0 ? money(net, 2) : t.optional }}</small></span><ChevronDown :size="19" />
        </button>
        <div v-if="open" class="net-content">
            <p class="sub">{{ t.helper }}</p>
            <fieldset>
                <legend class="field-name">{{ t.choose }}</legend>
                <div class="net-bases">
                    <button v-for="(icon, key) in choices" :key="key" type="button" :aria-pressed="data.net_basis === key" @click="switchBasis(key)">
                        <component :is="icon" :size="18" />{{ t[key] }}
                    </button>
                </div>
            </fieldset>
            <div v-if="data.net_basis === 'unknown'" class="info-note">{{ t.skipped }}</div>
            <AmountField v-else-if="data.net_basis" v-model="data.net_amount" name="net_amount" :error="errors.net_amount" required
                :label="data.net_basis === 'deposit' ? t.full : t.net" unit="money" :tip="data.net_basis === 'deposit' ? t.note : t.helper" :placeholder="String((data.net_basis === 'deposit' ? 3100 : 2700) * catalog.packs[data.country].scale)" />
            <template v-if="data.net_basis === 'salary_only'">
                <p class="net-good"><Check :size="17" /> {{ t.keep }}</p>
                <p v-if="deductions.some(k => data[k])" class="sub">{{ t.detached }}</p>
            </template>
            <div v-if="data.net_basis === 'deposit'" class="stack deductions">
                <div>
                    <h3>{{ t.receipt }}</h3>
                    <p class="sub mt-2">{{ t.note }}</p>
                </div>
                <AmountField v-for="key in deductions" :key v-model="data[key]" :name="key" :error="errors[key]" required :label="t[key]" unit="money" :tip="key === 'included_mobility' ? t.note : t.breakdown">
                    <button type="button" class="zero" :aria-label="t[key] + ' · ' + t.none"
                        :aria-pressed="Boolean(data[key] && +data[key]! === 0)" @click="data[key] = '0'">{{ t.none }}</button>
                </AmountField>
                <div class="receipt" aria-live="polite">
                    <p v-if="net === null" class="sub">{{ t.missing }}</p>
                    <p v-else-if="net <= 0" class="field-error">{{ t.negative }}</p>
                    <template v-else>
                        <p class="sub num">{{ money(decimal(data.net_amount,currency),2) }}
                            <template v-for="key in deductions" :key><span v-if="Number(decimal(data[key],currency))"> − {{ money(decimal(data[key],currency),2) }}</span></template>
                        </p>
                        <div class="between"><b>{{ t.net }}</b><strong class="num">{{ money(net,2) }}</strong></div>
                        <p class="sub">{{ t.explain }}</p>
                    </template>
                </div>
            </div>
        </div>
    </section>
</template>
<style scoped>
.net-panel { border: 1px solid var(--edge); border-radius: 19px; background: var(--wash); color: var(--ink); }
.net-panel.expanded { background: color-mix(in srgb,var(--wash) 60%,var(--surface)); }
.net-head { display: flex; padding: 18px 20px; align-items: center; justify-content: space-between; gap: 8px; width: 100%; text-align: left; border-radius: inherit; }
.net-head:hover, .net-head svg { color: var(--violet); }
.net-head span { display: flex; align-items: baseline; flex-wrap: wrap; gap: 3px 12px; }
.net-head small { color: var(--muted); font-size: 13px; font-weight: 575; }
.expanded .net-head { padding-bottom: 6px; }
.expanded .net-head svg { transform: rotate(180deg); }
.net-content { display: grid; min-width: 0; gap: 19px; padding: 0 20px 21px; }
.net-bases { display: grid; margin-top: 9px; gap: 7px; grid-template-columns: repeat(3,minmax(0,1fr)); }
.net-bases button, .zero { background: var(--surface); display: flex; color: var(--copy); border: 1px solid var(--line); font-size: 13px; font-weight: 655; letter-spacing: -.012em; border-radius: 12px; flex-direction: column; justify-content: center; align-items: center; min-height: 47px; padding: 11px 6px; gap: 6px; }
.net-bases button:hover, .zero:hover { border-color: var(--active); }
.net-bases [aria-pressed=true], .zero[aria-pressed=true] { color: var(--violet); background: var(--tint); border-color: var(--violet); }
.deductions h3 { font-size: 16px; }
.zero { min-width: 76px; }
.net-good { display: flex; align-items: start; gap: 8px; color: var(--green); font-size: 13px; }
.receipt { border-top: 1px dashed var(--line); padding-top: 17px; }
.receipt strong { color: var(--green); font-size: 23px; letter-spacing: -.04em; }
.receipt .between { flex-wrap: wrap; gap: 3px 12px; margin-block: 4px; }
@media (max-width: 520px) {
    .net-head { padding-inline: 14px; }
    .net-content { padding-inline: 14px; }
    .net-bases button { font-size: 12px; overflow-wrap: anywhere; }
    .net-bases { gap: 5px; }
}
</style>
