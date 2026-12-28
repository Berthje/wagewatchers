<script setup lang="ts">
import { computed } from 'vue'
import { Award, Bike, BriefcaseMedical, CarFront, Coins, Gift, House, ShieldCheck, Ticket, TrainFront, Utensils } from '@lucide/vue'
import { useUI, shortBenefit } from '@/lib/ui'
import type { Summary } from '@/lib/types'
import { explore } from '@/copy/explore'
const p = defineProps<{ data: Summary, country: string, limit?: number }>()
const { t, catalog } = useUI(explore)
const icons: Record<string, typeof Award> = { meal_vouchers: Utensils, company_car: CarFront, pension: ShieldCheck, insurance: BriefcaseMedical, holiday_pay: Ticket, ikb: Gift, year_end: Award, employer_bike: Bike, commute: TrainFront, home_office: House }
const benefits = computed(() => Object.entries(p.data.benefits).sort((a,b) => b[1] - a[1]).slice(0, p.limit)
    .map(([k, percent]) => ({ k, percent, name: catalog.value.packs[p.country].benefits[k].label })))
</script>

<template>
    <p v-if="!benefits.length" class="sub py-4">{{ t.awaiting }}</p>
    <ul class="benefit-list">
        <li v-for="({k,name,percent},i) in benefits" :key="k">
            <span class="benefit-icon" :class="'v' + (i % 3)"><component :is="icons[k] || Coins" :size="20" /></span>
            <span class="benefit-name">{{ limit ? shortBenefit(name) : name }}
                <small v-if="!limit">{{ data.benefit_samples[k] }} {{ t.responses }}</small>
            </span>
            <b class="num">{{ percent }}%</b>
        </li>
    </ul>
</template>

<style scoped>
li { display: flex; align-items: center; gap: 15px; min-height: 65px; padding-block: 7px; font-size: 16px; font-weight: 610; letter-spacing: -.019em; }
li b { font-size: 18px; letter-spacing: -.027em; margin-left: auto; }
small { display: block; padding-top: 4px; font-size: 13px; font-weight: 510; color: var(--muted); }
.benefit-icon { flex-shrink: 0; width: 40px; height: 40px; display: grid; place-items: center; border-radius: 14px; }
.v0 { background: light-dark(#fff0e2,#432c23); color: light-dark(#ab5410,#ffc58b); }
.v1 { background: light-dark(#eaebff,#302b54); color: var(--violet); }
.v2 { background: light-dark(#e0f5f0,#163c3b); color: var(--green); }
@media (max-width: 640px) {li { font-size: 15px; gap: 12px; min-height: 58px; }}
</style>
