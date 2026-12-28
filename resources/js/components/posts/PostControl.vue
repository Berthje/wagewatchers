<script setup lang="ts">
import { ArrowUpRight, Check, Eye, Globe2, ShieldCheck } from '@lucide/vue'
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
import { postOwnerCopy, postsCopy } from '@/copy/posts'
import { api, describe, Problem } from '@/lib/api'
import { listenOwnerChanges, notifyOwnerChange } from '@/lib/ownerEdit'
import { canReview, matchesEntry, publicSlug, type PostPreview, type PostStatus, type PublicPost } from '@/lib/posts'
import type { Entry } from '@/lib/types'
import { useUI } from '@/lib/ui'
import Sheet from '../Sheet.vue'
import KeyGate from '../ownership/KeyGate.vue'
import PostCard from './PostCard.vue'

const p = defineProps<{ entry: Pick<Entry,'series_id' | 'observation_id' | 'revision'>, disabled?: boolean }>()
const { t, catalog, locale, path, action: destination } = useUI({...postOwnerCopy,mine:postsCopy.mine})
const status = shallowRef<PostStatus>()
const preview = shallowRef<PostPreview>()
const dialog = ref<'review' | 'verify' | 'withdraw' | null>(null)
const heading = computed(() => dialog.value ? t.value[dialog.value] : '')
const busy = ref(false)
const adult = ref(false)
const consent = ref(false)
const failure = ref('')
const removed = ref(false)
const endpoint = computed(() => 'entries/' + p.entry.series_id + '/post')
const snapshot = () => ({observation_id:p.entry.observation_id, expected_revision:p.entry.revision})
let controller: AbortController | undefined
let expiry: ReturnType<typeof setTimeout> | undefined
let stop: (() => void) | undefined

function close() {
    clearTimeout(expiry)
    preview.value = undefined
    dialog.value = null
    adult.value = consent.value = false
    failure.value = ''
}
function dismiss() {
    if (busy.value) {
        if (dialog.value !== 'review' || preview.value) return
        controller?.abort()
        busy.value = false
    }
    close()
}
function clear() {
    controller?.abort()
    busy.value = removed.value = false
    status.value = undefined
    close()
}
function stale() {
    close()
    failure.value = t.value.stale
}
async function perform(action: 'status' | 'preview' | 'publish' | 'withdraw') {
    if (busy.value) return
    const current = status.value
    if ((action === 'preview' || action === 'publish') && (!current || !matchesEntry(current,p.entry))) return stale()
    busy.value = true
    failure.value = ''
    const {signal} = controller = new AbortController()
    try {
        if (action === 'status') {
            const state = await api<PostStatus>(locale.value,endpoint.value,'GET',{},true,signal)
            if (signal.aborted) return
            // Withdrawal is bound to the exact public slug and remains available
            // even if this history no longer qualifies for a new publication.
            if (state.eligible && !state.slug && !matchesEntry(state,p.entry)) return stale()
            status.value = state
        } else if (action === 'preview') {
            const result = await api<PostPreview>(locale.value,endpoint.value + '/preview','POST',snapshot(),true,signal)
            if (signal.aborted) return
            if (!result.preview_token || !canReview(result.post,catalog.value)) return stale()
            preview.value = result
            expiry = setTimeout(stale, 5 * 60 * 1000)
        } else if (action === 'publish') {
            if (!preview.value || !adult.value || !consent.value || dialog.value !== 'review') return
            clearTimeout(expiry)
            const {post} = await api<{post:PublicPost}>(locale.value,endpoint.value,'POST',{
                ...snapshot(), preview_token:preview.value.preview_token, confirm:true, adult:true, consent:true,
            },true,signal)
            if (signal.aborted) return
            if (!publicSlug(post.slug)) return stale()
            status.value = {...current!, slug:post.slug}
            close()
            notifyOwnerChange()
        } else {
            if (!current?.slug || dialog.value !== 'withdraw') return
            await api(locale.value,endpoint.value + '/withdraw','POST',{confirm:true,slug:current.slug},true,signal)
            if (signal.aborted) return
            close()
            status.value = {...current,slug:null}
            removed.value = true
            notifyOwnerChange()
        }
    } catch (reason) {
        if (signal.aborted) return
        close()
        if (action !== 'status' && reason instanceof Problem && reason.payload.code === 'fresh_proof_required') {
            dialog.value = 'verify'
        } else {
            failure.value = reason instanceof Problem && reason.status === 409 ? t.value.stale : describe(reason,locale.value)
        }
    } finally {
        if (!signal.aborted) busy.value = false
    }
}
function load() {
    clear()
    void perform('status')
}
function open() {
    if (!status.value || busy.value || p.disabled) return
    close()
    removed.value = false
    if (status.value.slug) dialog.value = 'withdraw'
    else if (status.value.eligible) {
        dialog.value = 'review'
        void perform('preview')
    }
}
function restored(item: Entry) {
    if (item.series_id !== p.entry.series_id) { failure.value = t.value.wrong; return }
    // Fresh proof only reopens the review. Consent is never retained or replayed.
    open()
}
function returned(e: PageTransitionEvent) { if (e.persisted) load() }
watch(() => [p.entry.series_id,p.entry.observation_id,p.entry.revision,locale.value].join('|'),load)
onMounted(() => {
    load()
    stop = listenOwnerChanges(event => event === 'locked' ? clear() : load())
    window.addEventListener('pagehide',clear)
    window.addEventListener('pageshow',returned)
})
onBeforeUnmount(() => {
    stop?.()
    window.removeEventListener('pagehide',clear)
    window.removeEventListener('pageshow',returned)
    clear()
})
</script>

<template>
    <section v-if="status?.eligible || status?.slug || failure || removed" class="post-control" :class="{ live: status?.slug }">
        <p v-if="removed" role="status" class="removed"><Check :size="17" />{{ t.removed }}</p>
        <template v-if="failure && !dialog">
            <p class="field-error" role="alert">{{ failure }}</p>
            <div class="post-actions">
                <button type="button" class="text-action" :disabled="busy || disabled" @click="load">{{ t.retry }}</button>
                <a class="text-action" :href="destination('manage')">{{ t.mine }}<ArrowUpRight :size="16" /></a>
            </div>
        </template>
        <template v-else-if="status && (status.eligible || status.slug)">
            <h3 aria-live="polite"><Globe2 :size="19" />{{ status.slug ? t.live : t.offer }}</h3>
            <p class="sub">{{ status.slug ? t.liveNote : t.optional }}</p>
            <div class="post-actions">
                <a v-if="publicSlug(status.slug)" :href="path('posts/' + status.slug)" class="btn outline small">
                    {{ t.view }}<ArrowUpRight :size="16" />
                </a>
                <button type="button" :class="status.slug ? 'text-action' : 'btn outline small'" :disabled="busy || disabled"
                    aria-haspopup="dialog" @click="open">
                    <Eye v-if="!status.slug" :size="16" />{{ status.slug ? t.withdraw : t.preview }}
                </button>
            </div>
        </template>
    </section>
    <Sheet :open="!!dialog" :compact="dialog !== 'review'" :title="heading"
        @update:open="visible => { if (!visible) dismiss() }">
        <div v-if="dialog === 'verify'" class="stack">
            <p class="sub">{{ t.proof }}</p>
            <p v-if="failure" role="alert" class="field-error">{{ failure }}</p>
            <KeyGate verify @restored="restored" />
        </div>
        <div v-else-if="dialog === 'withdraw'" class="stack">
            <p class="sub">{{ t.withdrawNote }}</p>
            <div class="post-actions">
                <button type="button" class="btn outline" :disabled="busy" @click="close">{{ t.cancel }}</button>
                <button type="button" class="btn danger" :disabled="busy" @click="perform('withdraw')">{{ busy ? t.loading : t.withdraw }}</button>
            </div>
        </div>
        <div v-else-if="preview" class="stack post-review">
            <p class="sub">{{ t.exact }}</p>
            <PostCard :post="preview.post" preview />
            <p class="risk"><ShieldCheck :size="18" />{{ t.risk }}</p>
            <label class="tick"><input v-model="adult" type="checkbox" autocomplete="off" :disabled="busy" />{{ t.adult }}</label>
            <label class="tick"><input v-model="consent" type="checkbox" autocomplete="off" :disabled="busy" />{{ t.consent }}</label>
            <div class="post-actions">
                <button type="button" class="btn outline" :disabled="busy" @click="close">{{ t.cancel }}</button>
                <button type="button" class="btn primary" :disabled="busy || !consent || !adult" @click="perform('publish')">
                    <Globe2 :size="17" />{{ busy ? t.loading : t.publish }}
                </button>
            </div>
        </div>
        <p v-else-if="busy" role="status" class="sub">{{ t.loading }}</p>
    </Sheet>
</template>

<style scoped>
.post-control { display: grid; gap: 8px; padding: clamp(17px,2.4vw,25px); border-radius: 20px; border: 1px solid var(--edge); background: var(--air); }
.post-control h3, .removed, .risk, .post-actions { display: flex; align-items: center; gap: 9px; }
.post-control h3 svg { color: var(--violet); }
.post-control.live h3 svg, .removed { color: var(--green); }
.post-actions { gap: 10px 18px; flex-wrap: wrap; margin-top: 5px; }
.post-actions :is(a,button) { max-width: 100%; height: auto; white-space: normal; text-align: center; }
.live .text-action { color: var(--warning); }
.risk { color: var(--copy); align-items: flex-start; background: var(--wash); padding: 14px; border-radius: 14px; font-size: 14px; line-height: 1.55; }
.risk svg { margin-top: 2px; color: var(--violet); }
.post-review { gap: 16px; }
@media (max-width: 490px) { .post-actions > * { width: 100%; justify-content: center; } }
</style>
