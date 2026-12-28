<script setup lang="ts">
import { ArrowLeft, ArrowRight, Check, Copy, Globe2 } from '@lucide/vue'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import PrismShell from '@/components/PrismShell.vue'
import PostCard from '@/components/posts/PostCard.vue'
import { postsCopy } from '@/copy/posts'
import { postQuery, previousPosts, type PublicPost } from '@/lib/posts'
import { useUI } from '@/lib/ui'
import { usePublicPosts } from '@/lib/usePublicPosts'

const p = defineProps<{post:PublicPost}>()
const { t, path, props } = useUI(postsCopy)
const current = usePublicPosts()
const previous = ref('')
onMounted(() => { previous.value = previousPosts(p.post.slug) })
const market = computed(() => ({country:p.post.country,track:p.post.track}))
const url = computed(() => props.value.site + path('posts/' + p.post.slug))
const copied = ref(false)
const fallback = ref(false)
const field = ref<HTMLInputElement>()
watch(url, () => { copied.value = fallback.value = false })
async function copy() {
    try {
        await navigator.clipboard.writeText(url.value)
        copied.value = true
    } catch {
        fallback.value = true
        await nextTick()
        field.value?.select()
    }
}
</script>

<template>
    <PrismShell :title="t.detail" :description="t.individual" :market>
        <div v-if="current" class="detail">
            <div class="wrap">
                <a class="text-action" :href="path('posts') + previous"><ArrowLeft />{{ previous ? t.results : t.back }}</a>
                <div class="post-layout">
                    <header>
                        <p class="overline row"><Globe2 :size="16" />{{ t.public }}</p>
                        <h1>{{ t.detail }}</h1>
                        <p class="note">{{ t.individual }}</p>
                    </header>
                    <PostCard :post />
                    <div class="links">
                        <button type="button" class="btn outline" @click="copy">
                            <component :is="copied ? Check : Copy" :size="16" /><span aria-live="polite">{{ copied ? t.copied : t.copy }}</span>
                        </button>
                        <input v-if="fallback" ref="field" type="url" :aria-label="t.copy" readonly :value="url" @focus="field?.select()" />
                        <a class="text-action" :href="path('explore') + postQuery(market) + '#packages'">{{ t.grouped }}<ArrowRight /></a>
                    </div>
                </div>
            </div>
        </div>
    </PrismShell>
</template>

<style scoped>
.detail { padding-block: clamp(24px,3vw,44px) clamp(55px,7vw,100px); background: linear-gradient(165deg,var(--wash),var(--paper) 70%); }
.wrap { max-width: 1030px; }
.post-layout { display: grid; grid-template-columns: minmax(0,.84fr) minmax(0,1.16fr); gap: 25px clamp(36px,6vw,82px); margin-block: clamp(28px,4vw,48px); align-items: start; }
header { align-self: end; }
h1 { margin-block: 13px 15px; font-size: clamp(37px,4.7vw,58px); line-height: 1.1; overflow-wrap: anywhere; }
.note { font-size: 16px; color: var(--copy); line-height: 1.65; }
.post-card { grid-area: 1 / 2 / 3; box-shadow: var(--depth); }
.links { display: grid; gap: 18px; justify-items: start; min-width: 0; }
.links input { width: 100%; background: var(--paper); border-radius: 12px; border: 1px solid var(--line); padding: 10px 12px; font-size: 16px; }
@media (max-width: 830px) {
    .wrap { max-width: 580px; }
    .post-layout { grid-template-columns: minmax(0,1fr); margin-bottom: 0; }
    .post-card { grid-area: auto; }
    .note { font-size: 15px; }
    .links { justify-items: center; }
    .links .btn { max-width: 100%; width: 100%; white-space: normal; }
}
</style>
