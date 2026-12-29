<script setup lang="ts">
import { computed } from 'vue'
import { Award, Bike, BriefcaseMedical, CarFront, Coins, Gift, House, Leaf, ShieldCheck, Ticket, TrainFront, Utensils } from '@lucide/vue'
import { useUI, shortBenefit } from '@/lib/ui'
import type { Summary } from '@/lib/types'
import { benefitRates } from '@/lib/groupBenefits'
import { explore } from '@/copy/explore'
const p = defineProps<{ data: Summary, country: string, limit?: number, wide?: boolean }>()
const { t, catalog, sampleText } = useUI(explore)
const icons: Record<string, typeof Award> = { meal_vouchers: Utensils, eco_vouchers: Leaf, company_car: CarFront, pension: ShieldCheck, insurance: BriefcaseMedical, holiday_pay: Ticket, ikb: Gift, year_end: Award, employer_bike: Bike, commute: TrainFront, home_office: House }
const benefits = computed(() => benefitRates(p.data).slice(0, p.limit)
    .map(row => ({ ...row, name: catalog.value.packs[p.country].benefits[row.key].label })))
const ranges = computed(() => benefits.value.some(row => row.protected))
</script>

<template>
    <p v-if="!benefits.length" class="sub py-4">{{ t.awaiting }}</p>
    <ul class="benefit-list" :class="{ wide }">
        <li v-for="({key:k,name,rate,protected:band},i) in benefits" :key="k">
            <span class="benefit-icon" :class="k === 'meal_vouchers' ? 'v0' : k === 'eco_vouchers' ? 'v2' : 'v' + (i % 3)"><component :is="icons[k] || Coins" :size="20" /></span>
            <span class="benefit-name">{{ limit ? shortBenefit(name) : name }}
                <small v-if="!limit">{{ band ? "50+" : sampleText(data.benefit_samples[k]) }} {{ t.responses }}</small>
            </span>
            <b class="num">{{ rate }}</b>
        </li>
    </ul>
    <p v-if="!limit && ranges" class="sub mt-3">{{ t.benefitBandHelp }}</p>
</template>

<style scoped>
li { display: flex; align-items: center; gap: 15px; min-height: 65px; padding-block: 7px; font-size: 16px; font-weight: 610; letter-spacing: -.019em; }
li b { font-size: 18px; letter-spacing: -.027em; margin-left: auto; }
small { display: block; padding-top: 4px; font-size: 13px; font-weight: 510; color: var(--muted); }
.benefit-name { overflow-wrap: anywhere; min-width: 0; }
li b.num { white-space: nowrap; }
.benefit-icon { flex-shrink: 0; width: 40px; height: 40px; display: grid; place-items: center; border-radius: 14px; }
.v0 { background: light-dark(#fff0e2,#432c23); color: light-dark(#ab5410,#ffc58b); }
.v1 { background: light-dark(#eaebff,#302b54); color: var(--violet); }
.v2 { background: light-dark(#e0f5f0,#163c3b); color: var(--green); }
@media (min-width: 720px) {
    .wide { display: grid; grid-template-columns: repeat(auto-fit,minmax(min(100%,290px),1fr)); gap: 14px; margin-top: 21px; }
    .wide li { background: var(--wash); border-radius: 17px; padding: 18px 22px; gap: 12px; }
    .wide li:only-child { max-width: 610px; }
    .wide b { color: var(--ink); font-size: clamp(17px,1.8vw,22px); letter-spacing: -.042em; }
}
@media (max-width: 640px) {li { font-size: 15px; gap: 12px; min-height: 58px; }}
</style>
