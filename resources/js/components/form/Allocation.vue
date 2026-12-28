<script setup lang="ts">
import { CheckCircle2 } from '@lucide/vue'
import { computed } from 'vue'
import { useUI } from '@/lib/ui'
import { decimal } from '@/lib/entry'
import type { BenefitAnswer } from '@/lib/types'
const p = defineProps<{code: 'ikb'|'mobility_budget', answer: BenefitAnswer}>()
const emit = defineEmits<{zero:[fields:string[]]}>()
const { t, money } = useUI({
    split: ['Unallocated', 'Nog te verdelen', 'À répartir', 'Noch zu verteilen'],
    over: ['Over budget by', 'Boven het budget', 'Dépassement', 'Über dem Budget'],
    balanced: ['Budget fully allocated', 'Budget volledig verdeeld', 'Budget réparti', 'Budget aufgeteilt'],
    zeros: ['The remaining uses are all €0', 'De overige bedragen zijn €0', 'Tous les autres montants sont de 0 €', 'Alle weiteren Beträge sind 0 €'],
    unknown: ['Leave unknown amounts blank. We can only value a fully allocated budget.', 'Laat onbekende bedragen leeg. Enkel een volledig verdeeld budget kan meetellen.', 'Laissez vides les montants inconnus. Le budget doit être ventilé pour être valorisé.', 'Unbekannte Beträge leer lassen. Nur vollständig aufgeteilte Budgets zählen.'],
    ikb: ['Cash and other delivered benefits count once. We leave purchased time off and the unused balance out of the euro total.', 'Geld en andere ontvangen voordelen tellen één keer. Gekocht verlof en ongebruikt saldo blijven buiten het geldbedrag.', 'Le montant comprend les espèces et avantages reçus une seule fois. Congés achetés et solde inutilisé sont exclus du total en euros.', 'Geld und andere erhaltene Leistungen zählen einmal. Gekaufter Urlaub und Restguthaben bleiben außerhalb des Eurobetrags.'],
    mobility: ['The three pillars count once together. A car funded by this budget adds no second value. Net salary stays unchanged.', 'De drie pijlers tellen samen één keer. Een wagen uit dit budget telt geen tweede keer. Het nettoloon blijft gelijk.', 'Les trois piliers comptent ensemble une fois. Le véhicule financé par le budget ne s’ajoute pas une deuxième fois. Le net reste inchangé.', 'Die drei Säulen zählen insgesamt einmal. Ein daraus bezahltes Auto wird nicht zusätzlich angerechnet. Der Nettolohn bleibt gleich.'],
})
function cents(key:string) {
    const raw = decimal(String(p.answer[key] ?? ''))
    return !raw ? null : Math.round(Number(raw)*100)
}
const keys = computed(() => p.code === 'ikb' ? ['cash','leave','other','unspent'] : ['pillar_1','pillar_2','pillar_3'])
const blanks = computed(() => keys.value.filter(k => p.answer[k] == null || p.answer[k] === ''))
const total = computed(() => cents('annual_budget'))
const delta = computed(() => {
    if (total.value === null) return null
    let remaining = total.value
    for (const key of keys.value) {
        if (blanks.value.includes(key)) continue
        const part = cents(key)
        if (part === null) return null
        remaining -= part
    }
    return remaining
})
const fill = computed(() => {
    if (!total.value || delta.value === null) return 0
    return Math.max(0, Math.min(1, (total.value-delta.value)/total.value))*100
})
</script>
<template>
    <div class="allocation">
        <div v-if="delta !== null" class="summary" :class="{ excessive: delta < 0, matched: delta === 0 && !blanks.length }">
            <div class="between" role="status">
                <template v-if="delta === 0 && !blanks.length"><strong>{{ t.balanced }}</strong><CheckCircle2 :size="17" /></template>
                <template v-else><span>{{ delta < 0 ? t.over : t.split }}</span><strong class="num">{{ money(Math.abs(delta) / 100,2) }}</strong></template>
            </div>
            <div v-if="total" class="track" aria-hidden="true"><i :style="{width:fill+'%'}"></i></div>
            <button v-if="delta === 0 && blanks.length" type="button" class="text-action" @click="emit('zero',blanks)">{{ t.zeros }}</button>
        </div>
        <p v-if="delta === null || blanks.length" class="sub">{{ t.unknown }}</p>
        <p class="sub">{{ code === 'ikb' ? t.ikb : t.mobility }}</p>
    </div>
</template>
<style scoped>
.allocation { display: grid; min-width: 0; gap: 8px; }
.summary { font-size: 13px; font-weight: 635; color: var(--violet); padding-block: 4px; }
.between { flex-wrap: wrap; gap: 4px 8px; }
.track { width: 100%; margin-top: 9px; height: 5px; background: var(--edge); border-radius: 6px; }
.track i { display: block; height: 100%; background: currentColor; border-radius: inherit; transition: width .18s ease-out; }
.matched { color: var(--green); }
.excessive { color: var(--warning); }
.text-action { margin-top: 6px; font-size: 13px; }
.sub { font-size: 13px; }
</style>
