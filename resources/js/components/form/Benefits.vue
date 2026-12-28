<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Check, ChevronDown, Minus, Plus, Search } from '@lucide/vue'
import { normalize, useUI } from '@/lib/ui'
import { decimal } from '@/lib/entry'
import HelpTip from '../HelpTip.vue'
import Allocation from './Allocation.vue'
import type { BenefitAnswer, Input, Labels } from '@/lib/types'
import SelectBox from '../SelectBox.vue'
import AmountField from './AmountField.vue'

const data = defineModel<Input>({ required: true })
const p = defineProps<{ errors: Labels }>()
const { t, catalog, money, currency } = useUI({
    payYear: ['Pay year', 'Loonjaar', 'Année de paie', 'Gehaltsjahr'],
    yearHelp: [
        'Use the year of your pay date. Count shares when they vest and option gains when you exercise. Keep outstanding grants separate.',
        'Gebruik het jaar van je loondatum. Tel aandelen mee bij verwerving en optiewinst bij uitoefening. Houd openstaande toekenningen apart.',
        'Utilisez l’année de paie. Comptez les actions acquises et les gains à la levée des options. Séparez les attributions en attente.',
        'Nutze das Gehaltsjahr. Zähle Aktien bei der Übertragung und Optionsgewinne bei Ausübung. Offene Zusagen bleiben separat.',
    ],
    shares: ['Stock & shares', 'Aandelen & opties', 'Actions et options', 'Aktien und Optionen'],
    excluded: ['For context only. Excluded from total compensation.', 'Alleen ter informatie. Telt niet mee voor het totaalpakket.', 'À titre indicatif. Exclu de la rémunération totale.', 'Nur zur Information. Zählt nicht zur Gesamtvergütung.'],
    yes: ['I have this', 'Ik krijg dit', 'Je le reçois', 'Erhalte ich'],
    no: ['No', 'Nee', 'Non', 'Nein'],
    unknown: ['Skip', 'Overslaan', 'Passer', 'Auslassen'],
    optional: ['Optional', 'Optioneel', 'Facultatif', 'Optional'],
    allowance: ['Report only regular reimbursements outside home working, commuting and mobility. These do not change ordinary net salary.', 'Vul alleen vaste vergoedingen in buiten thuiswerk, woon-werkverkeer en mobiliteit. Je gewone nettoloon blijft gelijk.', 'Indiquez les remboursements réguliers hors télétravail, trajets et mobilité. Le salaire net reste inchangé.', 'Nur regelmäßige Erstattungen abseits von Heimarbeit, Pendeln und Mobilität. Der Nettolohn bleibt gleich.'],
    deposit: ['Already separated from your bank deposit', 'Al afgesplitst van je storting', 'Déjà déduit du virement', 'Bereits von der Überweisung getrennt'],
    find: ['Find a benefit', 'Zoek een voordeel', 'Chercher un avantage', 'Leistung suchen'],
    more: ['Show all benefits', 'Alle voordelen', 'Tous les avantages', 'Alle Leistungen anzeigen'],
    none: ['No matching benefits', 'Geen passende voordelen', 'Aucun avantage trouvé', 'Keine Treffer'],
    complete: ['I’ve listed every extra in my package, including any annual payments.', 'Ik heb alle extra’s in mijn pakket ingevuld, ook jaarlijkse uitkeringen.', 'J’ai indiqué tous les compléments, y compris les versements annuels.', 'Ich habe alle Extras einschließlich der jährlichen Zahlungen aufgeführt.'],
    completeStock: [
        'I’ve listed all extras, including annual payments. I’ve counted each stock award and employer match only once.',
        'Ik heb alle extra’s ingevuld, ook jaarlijkse uitkeringen. Ik heb elke aandelentoekenning en werkgeversbijdrage maar één keer geteld.',
        'J’ai indiqué tous les compléments, y compris les versements annuels. J’ai compté chaque attribution d’actions et chaque abondement une seule fois.',
        'Ich habe alle Extras einschließlich der jährlichen Zahlungen erfasst. Jede Aktienzuteilung und jeder Arbeitgeberzuschuss zählt nur einmal.',
    ],
    confirm: ['My salary is my entire package. I receive no extras.', 'Mijn loon is mijn volledige pakket. Ik ontvang geen extra’s.', 'Mon salaire constitue toute ma rémunération, sans complément.', 'Mein Gehalt ist mein ganzes Paket. Ich erhalte keine Extras.'],
    safe: ['Only confirm if you know. Unpriced benefits can still be shared, but we’ll leave the total open.', 'Bevestig alleen als je zeker bent. Je kunt voordelen zonder bedrag delen. Dan blijft het totaal open.', 'Confirmez si vous en êtes sûr. Un avantage sans montant reste partageable, mais le total sera incomplet.', 'Nur bestätigen, wenn du sicher bist. Leistungen ohne Betrag bleiben möglich. Die Summe bleibt dann offen.'],
    help: ['Leave any amount you don’t know blank. A zero means you know it was zero.', 'Laat onbekende bedragen leeg. Nul betekent dat je zeker bent.', 'Laissez vide tout montant inconnu. Zéro signifie que le montant est bien nul.', 'Unbekannte Beträge leer lassen. Null bedeutet, dass es wirklich null war.'],
    budget: ['Split the annual employer budget across the destinations below. Include zero for unused lines. A monthly deposit belongs in the net pay step.', 'Verdeel het jaarlijkse werkgeversbudget hieronder. Vul nul in waar nodig. Een maandelijkse storting hoort bij het nettoloon.', 'Ventilez le budget annuel de l’employeur. Mettez zéro pour les postes non utilisés. Le virement mensuel relève du salaire net.', 'Jahresbudget aufteilen. Unbenutzte Posten mit null angeben. Monatliche Auszahlungen gehören zum Nettolohn.'],
    vouchers: ['Give the employer share or the face value and your own share. Use the actual number awarded per year.', 'Vul de werkgeversbijdrage in of de waarde en je eigen bijdrage. Gebruik het aantal cheques per jaar.', 'Indiquez la part patronale ou la valeur et votre part. Utilisez le nombre de chèques par an.', 'Arbeitgeberanteil oder Nennwert und Eigenanteil angeben. Nutze die tatsächliche Jahresanzahl.'],
    car: ['Use the employer’s monthly cost for private use, including the card, after your contribution. Leave blank if you only know the taxable benefit.', 'Gebruik de werkgeverskost voor privégebruik inclusief kaart, na je eigen bijdrage. Laat leeg als je enkel het VAA kent.', 'Coût mensuel privé pour l’employeur, carte comprise, après votre contribution. Si vous connaissez seulement l’avantage imposable, laissez vide.', 'Monatliche Arbeitgeberkosten für private Nutzung inklusive Karte nach Eigenanteil. Bei unbekannten Kosten leer lassen.'],
    context: ['This is context only. It won’t change ordinary net pay or annual compensation.', 'Dit is enkel context. Het verandert je gewone nettoloon of jaarpakket niet.', 'Contexte uniquement, sans changement du net ni du total annuel.', 'Nur Kontext. Ändert weder Nettolohn noch Jahresvergütung.'],
    extra: ['Count only the extra amount outside base pay and other budgets.', 'Tel alleen het extra bedrag buiten basisloon en andere budgetten.', 'Uniquement le supplément hors salaire de base et autres budgets.', 'Nur Beträge außerhalb des Grundlohns und anderer Budgets.'],
})
const query = ref('')
const expanded = ref(false)
const shares = ref(false)
const deliveredStock = ['equity','share_purchase','stock_options']
const stock = [...deliveredStock,'future_equity']
const awardFields = [...deliveredStock,'savings_plan','bonus','performance_share','profit_share']
const active = ref<string | null>(null)
const pack = computed(() => catalog.value.packs[data.value.country])
const list = computed(() => Object.entries(pack.value.benefits).filter(([, b]) => b.tracks.includes(data.value.track)))
const visible = computed(() => list.value.filter(([code,b],i) =>
    query.value ? normalize([b.label, b.local || '', code.replaceAll('_',' '),
        stock.includes(code) ? t.value.shares + ' stock equity aandelen actions aktien' : ''].join(' ')).includes(normalize(query.value)) :
        shares.value ? stock.includes(code) :
        expanded.value || i < 5 || code === 'expenses' || code in data.value.benefits))
const hasExtras = computed(() => Object.values(data.value.benefits).some(v => v.present))
function line(code: string): BenefitAnswer | undefined { return data.value.benefits[code] }
// A savings match can fund a share purchase. Equal amounts can also be
// unrelated awards, so ask the contributor to confirm the distinction.
const checkAwards = computed(() => deliveredStock.some(code => line(code)?.present)
    && awardFields.filter(code => line(code)?.present).length > 1)
function answer(code: string, value: 'yes' | 'no' | 'unknown') {
    if (value === 'unknown') delete data.value.benefits[code]
    else if (value === 'no') data.value.benefits[code] = { present:false }
    else if (!line(code)?.present) data.value.benefits[code] = { present: true }
    data.value.package_complete = false
}
function note(code: string) {
    const benefit = pack.value.benefits[code]
    if (benefit.help) return benefit.help
    if (['ikb','mobility_budget'].includes(code)) return t.value.budget
    if (code === 'meal_vouchers') return t.value.vouchers
    if (code === 'company_car') return t.value.car
    if (code === 'expenses') return t.value.allowance
    if (['commute','home_office','expat_allowance'].includes(code)) return t.value.context
    return t.value.extra
}
function deposited(code: string) {
    if (data.value.net_basis !== 'deposit') return null
    const raw = code === 'expenses' ? data.value.included_expenses : code === 'mobility_budget' ? data.value.included_mobility : undefined
    const amount = decimal(raw,currency.value)
    return amount && Number(amount) > 0 ? money(amount, 2) : null
}
function keyFor(code:string, name:string) { return 'benefits.'+code+'.'+name }
function set(code: string, name: string, v: string | number | boolean | undefined) {
    if (name === 'annual_amount' && checkAwards.value && awardFields.includes(code)) data.value.package_complete = false
    if (v === '' || v === undefined) delete data.value.benefits[code][name]
    else data.value.benefits[code][name] = v
}
function value(code: string, name: string) {
    const v = line(code)?.[name]
    return v === undefined ? '' : String(v)
}
const actions = ['yes','no','unknown'] as const
const state = (k: string) => !line(k) ? 'unknown' : line(k)?.present ? 'yes' : 'no'
watch(() => p.errors, (issues) => {
    const key = Object.keys(issues).find(k => k.startsWith('benefits.'))
    if (key) { query.value = ''; expanded.value = true; shares.value = false; active.value = key.split('.')[1] }
})
</script>
<template>
    <div class="stack">
        <label class="field-input benefit-search"><Search :size="17" />
            <input v-model="query" type="search" :aria-label="t.find" :placeholder="t.find" autocomplete="off" />
        </label>
        <div v-if="!query" class="stock-tools">
            <button type="button" class="choice-key stock-filter" :aria-pressed="shares" @click="shares = !shares; active = null">
                <Check v-if="shares" :size="15" />{{ t.shares }}
            </button>
            <span class="sub">{{ t.payYear }} · {{ data.effective_month.slice(0,4) }} <HelpTip :label="t.payYear" :text="t.yearHelp" /></span>
        </div>
        <div class="benefit-choices">
            <section v-for="[code, benefit] in visible" :key="code" :class="{ editing: active === code }">
                <button class="benefit-toggle" type="button" :aria-expanded="active === code" @click="active = active === code ? null : code">
                    <span class="benefit-state" :class="state(code)">
                        <component :is="!line(code) ? Plus : line(code)?.present ? Check : Minus" :size="16" />
                    </span>
                    <span>{{ benefit.label }}<small v-if="benefit.local && normalize(benefit.local) !== normalize(benefit.label)">{{ benefit.local }}</small></span><ChevronDown :size="17" />
                </button>
                <div v-if="active === code" class="benefit-form">
                    <div class="segments" role="group" :aria-label="benefit.label">
                        <button v-for="k in actions" :key="k" type="button" :aria-pressed="state(code) === k" @click="answer(code,k)">{{ t[k] }}</button>
                    </div>
                    <p class="sub">{{ note(code) }}
                        <HelpTip v-if="benefit.excluded" :label="benefit.label" :text="t.excluded" />
                    </p>
                    <template v-if="line(code)?.present">
                        <p v-if="deposited(code)" class="sub deposit"><Check :size="16" />{{ t.deposit }} · {{ deposited(code) }}</p>
                        <template v-for="(field, name) in benefit.fields" :key="name">
                            <label v-if="field.type === 'boolean'" class="tick">
                                <input type="checkbox" :checked="!!line(code)?.[name]" @change="set(code,name,($event.target as HTMLInputElement).checked)" />
                                {{ field.label }}
                            </label>
                            <div v-else-if="field.type === 'choice'" class="field">
                                <span class="field-name">{{ field.label }}</span>
                                <SelectBox :model-value="value(code,name)" :label="field.label" :options="field.options || {}" :empty="t.optional"
                                    @update:model-value="v => set(code,name,v)" />
                            </div>
                            <AmountField v-else :label="field.label" :model-value="value(code,name)" :name="keyFor(code,name)" :error="errors[keyFor(code,name)]"
                                :integer="field.type === 'integer'" :unit="field.type === 'money' ? 'money' : ''" :placeholder="t.optional"
                                @update:model-value="v => set(code,name,v)" />
                        </template>
                        <Allocation v-if="code === 'ikb' || code === 'mobility_budget'" :code :answer="line(code)!"
                            @zero="fields => fields.forEach(name => set(code,name,'0'))" />
                        <p v-else-if="Object.keys(benefit.fields).length" class="sub">{{ t.help }}</p>
                        <p v-if="benefit.excluded" class="sub">{{ t.excluded }}</p>
                    </template>
                </div>
            </section>
            <p v-if="!visible.length" class="sub text-center">{{ t.none }}</p>
        </div>
        <button v-if="!query && !shares && !expanded && visible.length < list.length" class="text-action justify-self-start" type="button" @click="expanded = true">
            <Plus />{{ t.more }} ({{ list.length }})
        </button>
        <div class="confirm-extra">
            <label class="tick">
                <input v-model="data.package_complete" type="checkbox" />
                <b aria-live="polite">{{ checkAwards ? t.completeStock : hasExtras ? t.complete : t.confirm }}</b>
            </label>
            <p class="sub mt-2 ml-7">{{ t.safe }}</p>
        </div>
    </div>
</template>
<style scoped>
.benefit-toggle small { color: var(--muted); font-size: 13px; font-weight: 490; display: block; margin-top: 2px; }
.stock-tools { display:flex; flex-wrap:wrap; gap:9px; align-items:center; justify-content:space-between; margin-block:-6px; }
.stock-tools > span { display:inline-flex; align-items:center; gap:5px; }
.stock-filter { display: inline-flex; gap: 5px; align-items: center; justify-self: start; font-size: 13px; padding: 5px 13px; min-height: 36px; }
.benefit-search { display: flex; align-items: center; gap: 10px; color: var(--muted); }
.benefit-search input { font-size: 16px; width: 100%; height: 100%; outline: none; color: var(--ink); }
.benefit-choices { display: grid; gap: 9px; }
.benefit-choices section { border-radius: 17px; border: 1px solid var(--edge); }
.benefit-choices section:hover, .benefit-choices .editing { border-color: var(--line); background: var(--wash); }
.benefit-toggle { min-height: 58px; width: 100%; display: grid; grid-template-columns: auto 1fr auto; text-align: left; align-items: center; gap: 12px; font-size: 14.5px; font-weight: 665; line-height: 1.45; padding: 11px 15px; border-radius: inherit; }
.benefit-toggle > svg { color: var(--muted); }
.editing .benefit-toggle > svg { transform: rotate(180deg); }
.benefit-state { display: grid; place-items: center; background: var(--tint); color: var(--violet); width: 30px; height: 30px; border-radius: 10px; }
.benefit-state.yes { background: light-dark(#daf8ef,#1e4845); color: var(--green); }
.benefit-state.no { background: var(--edge); color: var(--muted); }
.benefit-form { display: grid; gap: 15px; padding: 6px 16px 19px; }
.benefit-form .segments { width: fit-content; }
.benefit-form .segments button { font-size: 13px; padding-inline: 12px; }
.sub { font-size: 13px; }
.deposit { display: flex; align-items: flex-start; gap: 7px; color: var(--green); font-weight: 630; }
.deposit svg { margin-top: 2px; }
.confirm-extra { padding-block: 18px 0; border-top: 1px solid var(--edge); }
@media (max-width: 470px) { .benefit-form .segments button { padding-inline: 8px; font-size: 12px; } }
</style>
