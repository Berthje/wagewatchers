<script setup lang="ts">
import { ArrowUpRight, Check, Clock3, Layers, Timer } from '@lucide/vue'
import { computed } from 'vue'
import { postsCopy } from '@/copy/posts'
import { unit } from '@/lib/filters'
import { benefitRange, publicSlug, type SalaryPost } from '@/lib/posts'
import { useUI } from '@/lib/ui'

const p = defineProps<{ post: SalaryPost, compact?: boolean, preview?: boolean, highlight?: string }>()
const emit = defineEmits<{open:[slug:string]}>()
const { t, path, catalog, money } = useUI(postsCopy)
const family = computed(() => p.post.family && catalog.value.families[p.post.family])
const role = computed(() => p.post.role && catalog.value.roles[p.post.role]?.label)
const heading = computed(() => role.value || family.value || catalog.value.tracks[p.post.track])
const context = computed(() => [
    {label:t.value.sector, icon:Layers, text:p.post.sector && catalog.value.sector[p.post.sector]},
    {label:t.value.experience, icon:Timer, text:p.post.experience && catalog.value.experience[p.post.experience]},
    {label:t.value.hours_band, icon:Clock3, text:p.post.hours_band && catalog.value.hours_band[p.post.hours_band]},
].filter(item => item.text))
const amounts = computed(() => Object.entries(p.post.metrics).map(([metric,value]) => ({
    metric, label:catalog.value.metrics[metric],
    value:money(value,unit(metric) === 'hour' ? 2 : 0,p.post.currency),
})))
const perks = computed(() => p.post.benefits.flatMap(code => {
    const label = catalog.value.packs[p.post.country]?.benefits[code]?.label
    const raw = p.post.benefit_values?.[code]
    return label ? [{code,label,value:raw ? benefitRange(raw,n => money(n,0,p.post.currency)) : null}] : []
}))
const highlights = computed(() => perks.value.slice().sort((a,b) => Number(b.code === p.highlight) - Number(a.code === p.highlight)).slice(0,2))
</script>

<template>
    <article class="post-card" :class="{ compact }">
        <div class="post-face">
            <header>
                <span><i class="flag" :class="'flag-' + post.country" aria-hidden="true"></i>{{ catalog.countries[post.country].label }}</span>
                <img v-if="!compact" src="/prism.webp" width="43" height="32" alt="" />
                <small v-else>{{ post.currency }}</small>
            </header>
            <component :is="preview ? 'h3' : 'h2'">{{ heading }}</component>
            <p v-if="role || family" class="track">{{ catalog.tracks[post.track] }}<template v-if="role && family && role !== family"> · {{ family }}</template></p>
            <ul v-if="context.length" class="profile" role="list">
                <li v-for="item in context" :key="item.label">
                    <component :is="item.icon" :size="15" aria-hidden="true" />
                    <span><span class="sr-only">{{ item.label }} · </span>{{ item.text }}</span>
                </li>
            </ul>
        </div>
        <dl class="post-metrics">
            <div v-for="amount in amounts" :key="amount.metric">
                <dt>{{ amount.label }}</dt>
                <dd class="num">{{ amount.value }}</dd>
            </div>
        </dl>
        <div v-if="perks.length && !compact" class="perks">
            <p>{{ t.benefits }}</p>
            <p v-if="perks.some(item => item.value)" class="sub">{{ t.annual }}</p>
            <dl class="benefit-values">
                <div v-for="perk in perks" :key="perk.code">
                    <dt><Check :size="15" aria-hidden="true" />{{ perk.label }}</dt>
                    <dd class="num" :class="{ unpriced: !perk.value }">{{ perk.value || t.unpriced }}</dd>
                </div>
            </dl>
        </div>
        <div v-if="perks.length && compact" class="perks">
            <ul role="list" :aria-label="t.benefits">
                <li v-for="perk in highlights" :key="perk.code"><Check :size="15" aria-hidden="true" />{{ perk.label }}</li>
                <li v-if="perks.length > 2">+{{ perks.length - 2 }}</li>
            </ul>
        </div>
        <a v-if="compact && !preview && publicSlug(post.slug)" class="post-open" :href="path('posts/' + post.slug)" @click="emit('open',post.slug)">
            {{ t.open }}<span class="sr-only"> · {{ heading }} · {{ catalog.countries[post.country].label }}</span>
            <ArrowUpRight :size="17" aria-hidden="true" />
        </a>
    </article>
</template>

<style scoped>
.post-card { --inset: clamp(20px,3vw,32px); position: relative; min-width: 0; display: flex; flex-direction: column; border: 1px solid var(--edge); border-radius: 24px; background: var(--surface); overflow-wrap: anywhere; }
.post-face { background: var(--air); border-radius: 23px 23px 0 0; padding: var(--inset); }
header, header span, .profile, li, .post-open, .post-metrics > div, .perks ul { display: flex; align-items: center; gap: 8px; }
header { justify-content: space-between; font-size: 14px; font-weight: 690; color: var(--copy); }
header img { width: 43px; height: auto; }
header small { color: var(--muted); font-weight: 700; font-size: 12px; letter-spacing: .05em; }
h2, h3 { font-size: clamp(24px,3.2vw,33px); margin-top: 16px; }
.track { color: var(--copy); font-weight: 625; font-size: 15px; margin-top: 4px; }
.profile { flex-wrap: wrap; gap: 7px 17px; margin-top: 18px; font-size: 13px; font-weight: 590; color: var(--copy); }
.profile svg { color: var(--violet); }
li { gap: 6px; min-width: 0; }
.post-metrics { padding: 6px var(--inset); }
.post-metrics > div { padding: 15px 0; justify-content: space-between; flex-wrap: wrap; gap: 5px 16px; }
.post-metrics > div + div, .perks { border-top: 1px solid var(--edge); }
dt, .perks p { font-size: 14px; color: var(--copy); font-weight: 640; }
dd { font-size: 20px; letter-spacing: -.035em; font-weight: 740; }
.post-metrics > div:first-child dd { color: var(--violet); font-size: 27px; letter-spacing: -.045em; }
.perks { padding: 20px 0 25px; margin-inline: var(--inset); }
.perks .sub { margin-top: 5px; font-size: 13px; font-weight: 525; color: var(--muted); }
.benefit-values { margin-top: 10px; }
.benefit-values > div, .benefit-values dt { display: flex; align-items: center; gap: 7px; }
.benefit-values > div { justify-content: space-between; flex-wrap: wrap; padding-block: 10px; }
.benefit-values > div + div { border-top: 1px solid var(--edge); }
.benefit-values dd { font-size: 14px; letter-spacing: -.01em; }
.benefit-values .unpriced { font-size: 13px; color: var(--muted); font-weight: 540; }
.compact .perks { padding-block: 14px 5px; }
.perks ul { flex-wrap: wrap; gap: 7px; }
.perks li { border-radius: 12px; padding: 7px 10px; font-size: 13px; color: var(--copy); background: var(--wash); font-weight: 590; }
.perks svg { color: var(--green); }
.compact { --inset: 22px; transition: box-shadow .2s, border-color .2s; }
.compact:hover, .compact:focus-within { border-color: var(--handle); box-shadow: var(--depth); }
.compact h2 { font-size: 23px; }
.compact .profile { margin-top: 14px; }
.compact .post-metrics > div { padding-block: 11px; }
.compact .post-metrics dt { font-size: 13px; }
.compact dd { font-size: 17px; }
.compact .post-metrics > div:first-child dd { font-size: 23px; }
.post-open { justify-content: space-between; padding: 14px var(--inset) 17px; color: var(--violet); font-weight: 680; font-size: 14px; margin-top: auto; }
.post-open::after { content: ''; position: absolute; inset: 0; border-radius: 24px; }
.post-open:focus-visible { outline: none; }
.post-open:focus-visible::after { outline: 3px solid var(--active); outline-offset: 3px; }
@media (max-width: 460px) {
    .post-card { --inset: 17px; }
    .post-metrics > div { align-items: flex-start; flex-direction: column; gap: 2px; }
}
</style>
