<script setup lang="ts">
import { router } from '@inertiajs/vue3'
import { ArrowLeft, ArrowRight, BriefcaseBusiness, ChevronDown, Gift, KeyRound, Search, SlidersHorizontal, X } from '@lucide/vue'
import { computed, onMounted, ref, useId } from 'vue'
import FindOption from '@/components/FindOption.vue'
import PrismShell from '@/components/PrismShell.vue'
import SelectBox from '@/components/SelectBox.vue'
import PostCard from '@/components/posts/PostCard.vue'
import { postsCopy } from '@/copy/posts'
import { postFacets, postQuery, rememberPosts, type PostFilters, type PostOptions, type PublicPost } from '@/lib/posts'
import type { Labels, Track } from '@/lib/types'
import { useUI } from '@/lib/ui'
import { usePublicPosts } from '@/lib/usePublicPosts'

const p = defineProps<{ posts: PublicPost[], filters: PostFilters, next_cursor: string | null, post_options: PostOptions, has_public_posts: boolean }>()
const { t, catalog, path, action, page } = useUI(postsCopy)
const current = usePublicPosts()
const busy = ref(false)
const ready = ref(false)
const locked = computed(() => !ready.value || busy.value)
onMounted(() => { ready.value = true })
const filtered = computed(() => postFacets.some(key => !!p.filters[key]))
const secondary = ['family','sector','experience','hours_band'] as const
const extraCount = computed(() => secondary.filter(key => p.filters[key]).length)
const more = ref(extraCount.value > 0)
const panel = useId()
const market = computed(() => p.filters.country && p.filters.track ? {country:p.filters.country,track:p.filters.track} : undefined)
const cursor = computed(() => new URLSearchParams(page.url.split('?')[1]).get('cursor'))
const countryOptions = computed(() => Object.fromEntries(Object.entries(catalog.value.countries).map(([iso,c]) => [iso,c.label])))
const labels = computed<Record<keyof PostOptions,Labels>>(() => ({
    track:catalog.value.tracks, family:catalog.value.families, sector:catalog.value.sector,
    experience:catalog.value.experience, hours_band:catalog.value.hours_band,
    role:Object.fromEntries(Object.entries(catalog.value.roles).map(([key,item]) => [key,item.label])),
    benefit:Object.fromEntries(Object.entries(catalog.value.packs[p.filters.country || '']?.benefits || {}).map(([key,item]) => [key,item.label])),
}))
const options = computed(() => {
    const result = {} as Record<keyof PostOptions,Labels>
    for (const key of Object.keys(labels.value) as (keyof PostOptions)[]) {
        const published = new Set(p.post_options[key] || [])
        result[key] = Object.fromEntries(Object.entries(labels.value[key]).filter(([code]) => published.has(code)))
    }
    return result
})
const has = (key:keyof PostOptions) => !!Object.keys(options.value[key]).length
// An inherited filter may have no posts. Keep it removable without offering
// unpublished choices as options in the dropdown.
const unmatched = computed(() => (Object.keys(labels.value) as (keyof PostOptions)[]).flatMap(key => {
    const code = p.filters[key]
    return code && !options.value[key][code] ? [{key,label:labels.value[key][code] || t.value[key]}] : []
}))

function visit(patch?: PostFilters) {
    if (busy.value) return
    const next = patch ? {...p.filters,...patch} : {}
    if (patch?.track && patch.track !== 'employee') delete next.hours_band
    if (patch && 'country' in patch && patch.country !== p.filters.country) delete next.benefit
    busy.value = true
    router.get(path('posts') + postQuery(next),{},{
        preserveState:true, preserveScroll:true,
        onFinish() { busy.value = false },
    })
}
</script>

<template>
    <PrismShell :title="t.title" :description="t.intro" :market :locale-pending="busy">
        <div v-if="current" class="posts">
            <header class="post-hero">
                <div class="wrap">
                    <a class="text-action" :href="path('explore') + postQuery({country:filters.country,track:filters.track}) + '#packages'">
                        <ArrowLeft />{{ t.grouped }}
                    </a>
                    <h1>{{ t.title }}</h1>
                    <p>{{ t.intro }}</p>
                </div>
            </header>
            <div class="wrap post-content">
                <div class="post-filters">
                    <FindOption :model-value="filters.country || ''" country compact allow-empty :options="countryOptions" :disabled="locked"
                        :label="t.country" :placeholder="t.allCountries" @update:model-value="country => visit({country})" />
                    <SelectBox v-if="has('track')" kind="track" compact :model-value="filters.track" :options="options.track" :disabled="locked"
                        :empty="t.allTracks" :label="t.track" @update:model-value="value => visit({track:value as Track})">
                        <BriefcaseBusiness :size="16" />
                    </SelectBox>
                    <FindOption v-if="has('role')" compact allow-empty :model-value="filters.role || undefined" :options="options.role" :disabled="locked"
                        :label="t.role" :placeholder="t.allRoles" :aliases="catalog.roles" @update:model-value="role => visit({role})">
                        <Search :size="16" />
                    </FindOption>
                    <FindOption v-if="filters.country && has('benefit')" compact allow-empty :model-value="filters.benefit" :options="options.benefit"
                        :label="t.benefit" :placeholder="t.allBenefits" :disabled="locked" @update:model-value="benefit => visit({benefit})">
                        <Gift :size="16" />
                    </FindOption>
                    <button v-if="secondary.some(has)" class="btn outline small more" type="button" :disabled="locked" :aria-expanded="more" :aria-controls="panel" @click="more = !more">
                        <SlidersHorizontal :size="15" />{{ t.more }}<span v-if="extraCount">({{ extraCount }})</span><ChevronDown :size="14" />
                    </button>
                    <button v-if="filtered" type="button" class="text-action clear" :disabled="locked" @click="visit()"><X />{{ t.reset }}</button>
                </div>
                <div v-show="more" :id="panel" class="post-filters additional">
                    <FindOption v-if="has('family')" compact allow-empty :model-value="filters.family || undefined" :options="options.family" :disabled="locked"
                        :label="t.family" :placeholder="t.allFamilies" @update:model-value="family => visit({family})" />
                    <SelectBox v-if="has('sector')" compact :model-value="filters.sector || undefined" :options="options.sector" :disabled="locked" :empty="t.allSectors"
                        :label="t.sector" @update:model-value="sector => visit({sector})" />
                    <SelectBox v-if="has('experience')" compact :model-value="filters.experience || undefined" :options="options.experience" :disabled="locked"
                        :empty="t.allExperience" :label="t.experience" @update:model-value="experience => visit({experience})" />
                    <SelectBox v-if="has('hours_band')" compact :model-value="filters.hours_band || undefined"
                        :options="options.hours_band" :disabled="locked" :empty="t.allHours" :label="t.hours_band"
                        @update:model-value="hours_band => visit({hours_band})" />
                </div>
                <p v-if="!filters.country && posts.length" class="sub country-note">{{ t.needCountry }}</p>
                <div v-if="unmatched.length" class="post-filters additional">
                    <button v-for="item in unmatched" :key="item.key" type="button" class="btn outline small"
                        :disabled="locked" @click="visit({[item.key]:undefined})">{{ item.label }}<X :size="15" /></button>
                </div>
                <p v-if="busy" role="status" class="sub loading">{{ t.loading }}</p>
                <div v-else-if="posts.length" class="post-grid">
                    <PostCard v-for="post in posts" :key="post.slug" :post compact :highlight="filters.benefit"
                        @open="slug => rememberPosts(slug,filters,cursor)" />
                </div>
                <div v-else class="no-posts" role="status">
                    <img src="/prism.webp" width="70" height="51" alt="" />
                    <h2>{{ has_public_posts ? t.none : t.empty }}</h2>
                    <p class="sub">{{ t.emptyNote }}</p>
                    <div class="links">
                        <a v-if="has_public_posts" class="btn primary" :href="path('posts')">{{ t.back }}<ArrowRight :size="17" /></a>
                        <a v-else class="btn primary" :href="action('share') + postQuery({country:filters.country, track:filters.track})">{{ t.share }}<ArrowRight :size="17" /></a>
                        <a class="btn outline" :href="action('manage')"><KeyRound :size="16" />{{ t.mine }}</a>
                    </div>
                </div>
                <div v-if="!busy && (cursor || next_cursor)" class="links paging">
                    <a v-if="cursor" class="text-action" :href="path('posts') + postQuery(filters)"><ArrowLeft />{{ t.first }}</a>
                    <a v-if="next_cursor" class="btn solid" :href="path('posts') + postQuery(filters,next_cursor)">{{ t.next }}<ArrowRight :size="17" /></a>
                </div>
            </div>
        </div>
    </PrismShell>
</template>

<style scoped>
.post-hero { background: var(--air); border-bottom: 1px solid var(--edge); padding-block: clamp(24px,3vw,42px) clamp(32px,4vw,56px); }
.post-hero h1 { margin-block: 18px 10px; font-size: clamp(34px,4.5vw,58px); }
.post-hero p { color: var(--copy); max-width: 650px; line-height: 1.6; font-size: clamp(15px,1.4vw,17px); }
.post-content { padding-block: 28px clamp(48px,6vw,82px); }
.post-filters, .links { display: flex; align-items: center; flex-wrap: wrap; gap: 10px; }
.post-filters :deep(.select-box) { flex: 0 1 auto; max-width: min(250px,100%); }
.post-filters :deep(.flag-) { display: none; }
.post-filters :deep(.is-empty) { color: var(--copy); }
.clear { margin-inline-start: auto; }
.additional, .country-note { margin-top: 12px; }
.additional .btn { max-width: 100%; white-space: normal; overflow-wrap: anywhere; }
.more[aria-expanded=true] { border-color: var(--active); background: var(--tint); color: var(--violet); }
.more[aria-expanded=true] svg:last-child { transform: rotate(180deg); }
.post-grid { display: grid; grid-template-columns: repeat(auto-fill,minmax(min(345px,100%),1fr)); gap: 22px; margin-top: 28px; }
.links { justify-content: center; gap: 14px; }
.paging { margin-top: 32px; }
.no-posts, .loading { margin-top: 30px; border-radius: 24px; padding: clamp(30px,5vw,65px) 18px; text-align: center; background: var(--wash); }
.no-posts img { margin-inline: auto; }
.no-posts h2 { margin: 20px 0 8px; }
.no-posts p { max-width: 490px; margin: 0 auto 22px; }
.links .btn { max-width: 100%; white-space: normal; text-align: center; }
@media (max-width: 720px) {
    .post-filters { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 9px; }
    .post-filters :deep(.select-box), .more { width: 100%; max-width: 100%; padding-inline: 12px; font-size: 13px; }
    .post-filters :deep(.select-box > svg:first-child), .more svg:first-child { display: none; }
    .more { padding-inline: 7px; gap: 5px; }
    .clear { grid-column: 1 / -1; margin: 0; justify-self: start; }
    .post-content { padding-top: 20px; }
    .post-grid { margin-top: 20px; gap: 15px; }
}
@media (max-width: 385px) { .post-filters { grid-template-columns: minmax(0,1fr); } }
</style>
