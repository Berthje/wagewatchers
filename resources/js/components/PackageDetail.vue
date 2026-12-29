<script setup lang="ts">
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import { ArrowUpRight, ArrowRight, BriefcaseBusiness, Clock3, House, ShieldCheck, UsersRound } from '@lucide/vue'
import { asQuery, useUI } from '@/lib/ui'
import { explore } from '@/copy/explore'
import { percentiles } from '@/lib/distribution'
import { medianText } from '@/lib/median'
import { benefitRates } from '@/lib/groupBenefits'
import { postsForGroup } from '@/lib/posts'
import { choices, facets } from '@/lib/filters'
import type { Filters, Summary } from '@/lib/types'
import BenefitList from './BenefitList.vue'
import Sheet from './Sheet.vue'

const p = defineProps<{ digits: number, current: Filters, period: {from:string,to:string} | null }>()
const detail = defineModel<(Summary & { title: string, filters: Filters }) | null>('detail', { required: true })
const emit = defineEmits<{ explore: [value: Filters] }>()
const { t, path, catalog, money, month, props, sampleText } = useUI({
    ...explore,
    protectedBenefits: [
        'This group has no published benefit rates yet. We show them when enough people answer and the results pass our privacy checks.',
        'Voor deze groep zijn nog geen percentages beschikbaar. We tonen ze zodra er genoeg antwoorden zijn en de privacycontroles slagen.',
        'Les taux de cette catégorie seront publiés lorsque les réponses seront assez nombreuses et les critères de confidentialité remplis.',
        'Für diese Gruppe liegen noch keine veröffentlichten Anteile vor. Wir zeigen sie, sobald genügend Antworten die Datenschutzprüfung bestehen.',
    ],
    optIn: [
        'See pay and benefits together for people who chose to post. Only filters shown on public posts carry over.',
        'Bekijk loon en voordelen samen voor wie zelf een bericht deelde. Alleen filters die op openbare berichten staan, gaan mee.',
        'Consultez la rémunération et les avantages des personnes qui ont choisi de les publier. Seuls les filtres visibles sur les publications sont conservés.',
        'Sieh dir Gehalt und Leistungen von Personen an, die ihr Paket selbst veröffentlicht haben. Nur in Beiträgen sichtbare Filter werden übernommen.',
    ],
    focus: ['Explore group', 'Groep bekijken', 'Explorer le groupe', 'Gruppe ansehen'],
    package: ['Group profile', 'Groepsprofiel', 'Profil du groupe', 'Gruppenprofil'],
    typical: ['Typical working profile', 'Typisch werkprofiel', 'Profil professionnel type', 'Typisches Arbeitsprofil'],
    typicalHelp: ['Each bracket contains the median for that question. The answers can come from different people.',
        'Elk bereik bevat de mediaan van die vraag. De antwoorden kunnen van verschillende mensen komen.',
        'Chaque tranche contient la médiane de la question. Les réponses peuvent venir de personnes différentes.',
        'Jede Spanne enthält den Median der jeweiligen Frage. Die Antworten können von verschiedenen Personen stammen.'],
    spread: ['Pay distribution','Loonverdeling','Répartition des salaires','Gehaltsverteilung'],
    spreadHelp: ['At P25, one in four earns this amount or less. At P75, it’s three in four.',
        'Bij P25 verdient een kwart dit bedrag of minder. Bij P75 is dat drie kwart.',
        'Au P25, un quart gagne ce montant ou moins. Au P75, c’est le cas de trois quarts.',
        'Bei P25 verdient ein Viertel diesen Betrag oder weniger. Bei P75 sind es drei Viertel.'],
    caution: ['Each percentage includes only people who answered that question.',
        'Elk percentage telt alleen mensen mee die op die vraag antwoordden.',
        'Chaque pourcentage ne tient compte que des personnes qui ont répondu à la question.',
        'Für jeden Anteil zählen nur die Antworten auf die jeweilige Frage.'],
    matching: ['Who’s included', 'Wie telt mee?', 'Qui est inclus ?', 'Wer gehört zur Gruppe?'],
    independent: ['Anonymous group', 'Anonieme groep', 'Groupe anonyme', 'Anonyme Gruppe'],
})
const filters = computed(() => detail.value?.filters)
const description = computed(() => filters.value ? [catalog.value.countries[filters.value.country].label,
    catalog.value.tracks[filters.value.track], catalog.value.metrics[filters.value.metric]].join(' · ') : '')
const value = computed(() => detail.value && medianText(detail.value,money,p.digits))
const hasBenefits = computed(() => detail.value && benefitRates(detail.value).length)
const different = computed(() => facets.some(key => filters.value?.[key] !== p.current[key]))
const dimensions = computed(() => facets.filter(key => !!filters.value?.[key]))
const typical = computed(() => {
    const profile = detail.value?.typical, selection = filters.value
    if (!profile || !selection) return []
    return (['experience','weekly_hours','age','telework_days'] as const).flatMap(key => {
        const code = profile[key]
        if (!code || selection[key] || (key === 'age' && selection.age_years)
            || (key === 'experience' && selection.experience_years) || !catalog.value[key][code]) return []
        const icon = { experience:BriefcaseBusiness, weekly_hours:Clock3, age:UsersRound, telework_days:House }[key]
        return [{ key, icon, name:t.value[key], value:catalog.value[key][code] }]
    })
})
</script>
<template>
    <Sheet :open="Boolean(detail)" :title="detail?.title || t.package" :description @update:open="state => { if (!state) detail = null }">
        <div v-if="detail && filters" class="profile-body">
            <section class="summary">
                <div class="overline"><ShieldCheck :size="16" />{{ t.independent }}</div>
                <p>{{ detail.median_band ? t.medianRange : t.median }}</p>
                <strong class="num" :class="{ wide: (value?.length || 0) > 10 }">{{ value }}</strong>
                <div class="summary-evidence">
                    <span><UsersRound :size="15" />{{ sampleText(detail.sample) }} {{ t.packages }}</span>
                    <span v-if="period">{{ month(period.from) }} – {{ month(period.to) }}</span>
                </div>
            </section>
            <p v-if="detail.median_band" class="sub">{{ t.medianRangeHelp }}</p>
            <section v-if="dimensions.length" class="selected">
                <h3>{{ t.matching }}</h3>
                <dl>
                    <div v-for="k in dimensions" :key="k" class="between stat-line">
                        <dt>{{ t[k] }}</dt><dd>{{ choices(catalog,filters,k)[filters[k]!] }}</dd>
                    </div>
                </dl>
            </section>
            <section v-if="hasBenefits">
                <h3>{{ t.common }}</h3>
                <p class="sub mt-2 mb-3">{{ t.caution }}</p>
                <BenefitList :data="detail" :country="filters.country" />
            </section>
            <section v-if="typical.length">
                <h3>{{ t.typical }}</h3>
                <p class="sub mt-2">{{ t.typicalHelp }}</p>
                <dl class="typical">
                    <div v-for="item in typical" :key="item.key">
                        <dt><component :is="item.icon" :size="16" />{{ item.name }}</dt><dd>{{ item.value }}</dd>
                    </div>
                </dl>
            </section>
            <section v-if="detail.p25 !== null">
                <h3>{{ t.spread }}</h3>
                <p class="sub mt-2">{{ t.spreadHelp }}</p>
                <dl>
                    <template v-for="key in percentiles" :key>
                        <div v-if="detail[key] !== null" class="between stat-line" :class="{ mid:key === 'p50' }">
                            <dt>{{ key.toUpperCase() }} {{ key === 'p50' ? ' · ' + t.median : '' }}</dt>
                            <dd class="num">{{ money(detail[key],digits) }}</dd>
                        </div>
                    </template>
                </dl>
            </section>
            <section v-if="!hasBenefits && filters.track === 'employee'">
                <h3>{{ t.common }}</h3>
                <p class="sub mt-2">{{ t.protectedBenefits }}</p>
            </section>
            <div class="individual">
                <a class="text-action" :href="path('posts') + postsForGroup(filters, props.post_benefits)">{{ t.posts }} <ArrowRight :size="17" /></a>
                <p class="sub mt-2">{{ t.optIn }}</p>
            </div>
        </div>
        <template #footer>
            <template v-if="filters">
                <button v-if="different" class="text-action" type="button" @click="emit('explore',filters)">{{ t.focus }} <ArrowRight /></button>
                <Link class="btn primary" :href="path('compare') + asQuery(filters)">{{ t.compare }} <ArrowUpRight :size="17" /></Link>
            </template>
        </template>
    </Sheet>
</template>
<style scoped>
.profile-body { display:grid; gap:26px; }
.individual { border-top:1px solid var(--edge); padding-top:18px; }
.individual a { text-align:left; white-space:normal; }
.individual a svg { flex:none; }
.summary { position:relative; isolation:isolate; overflow:hidden; background:var(--air); border:1px solid var(--edge); border-radius:21px; padding:21px 23px; }
.summary::after { content:''; width:180px; height:180px; border-radius:50%; position:absolute; z-index:-1; right:-74px; top:-104px; background:linear-gradient(125deg,#77deff4f,#8c73ff99 40%,#ffc3f655); box-shadow:0 10px 44px #9381ff4f; }
.summary .overline, .summary-evidence, .summary-evidence span, .typical dt { display:flex; align-items:center; gap:7px; }
.summary .overline { color:var(--violet); margin-bottom:15px; }
.summary strong { font-size:clamp(29px,7vw,41px); font-weight:765; letter-spacing:-.055em; line-height:1.28; overflow-wrap:anywhere; }
.summary strong.wide { font-size:clamp(20px,5.9vw,31px); text-wrap:balance; }
.summary p, .summary-evidence { color:var(--muted); font-size:14px; }
.summary-evidence { flex-wrap:wrap; justify-content:space-between; margin-top:14px; font-size:13px; }
.profile-body h3 { font-size:20px; letter-spacing:-.03em; }
.profile-body dl { margin-top:12px; }
.stat-line { flex-wrap:wrap; }
.stat-line dd { font-size:15px; text-align:right; margin-left:auto; overflow-wrap:anywhere; }
.mid, .mid dt { color:var(--violet); font-weight:740; }
.typical { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(158px,100%),1fr)); gap:9px; }
.typical div { padding:15px; border-radius:16px; background:var(--wash); }
.typical dt { font-size:13px; color:var(--muted); }
.typical dt svg { flex:none; color:var(--violet); }
.typical dd { margin-top:8px; font-size:17px; font-weight:720; letter-spacing:-.03em; }
</style>
