<script setup lang="ts">
import { ArrowRight, ShieldCheck } from '@lucide/vue'
import { onBeforeUnmount, ref, watch } from 'vue'
import { ownership } from '@/copy/ownership'
import { api, describe } from '@/lib/api'
import { pastedProof } from '@/lib/ownerEdit'
import { useUI } from '@/lib/ui'
import type { Entry } from '@/lib/types'
import ProofField from './ProofField.vue'

const p = defineProps<{ initial?: string, verify?: boolean }>()
const emit = defineEmits<{ restored: [entry: Entry] }>()
const { t, locale } = useUI(ownership)
const value = ref(p.initial ?? '')
const busy = ref(false)
const error = ref('')
const input = ref<InstanceType<typeof ProofField>>()
const request = new AbortController()
watch(() => p.initial, incoming => {
    if (busy.value) return
    value.value = incoming ?? ''
    error.value = ''
})

async function restore() {
    if (busy.value) return
    const key = pastedProof(value.value, 'key', location.origin)
    if (!key) {
        error.value = t.value.invalid
        input.value?.focus()
        return
    }
    busy.value = true
    error.value = ''
    try {
        const response = await api<{ entries: Entry[] }>(locale.value, 'restore', 'POST', { key }, true, request.signal)
        if (!request.signal.aborted) {
            value.value = ''
            emit('restored', response.entries[0])
        }
    } catch (reason) {
        if (request.signal.aborted) return
        error.value = describe(reason, locale.value)
        input.value?.focus()
    } finally {
        busy.value = false
    }
}

onBeforeUnmount(() => {
    request.abort()
    value.value = ''
})
</script>

<template>
    <form class="key-gate" autocomplete="off" @submit.prevent="restore">
        <p v-if="initial" class="sub row"><ShieldCheck :size="18" />{{ t.keyReady }}</p>
        <ProofField ref="input" v-model="value" :label="t.key" :disabled="busy" :invalid="!!error" @update:model-value="error = ''" />
        <p v-if="error" class="field-error" role="alert">{{ error }}</p>
        <button type="submit" class="btn primary large" :disabled="busy">
            {{ busy ? t.busy : verify ? t.verify : t.unlock }} <ArrowRight :size="18" />
        </button>
    </form>
</template>

<style scoped>
.key-gate { display: grid; gap: 16px; }
.key-gate button { justify-self: start; max-width: 100%; }
.key-gate .sub { color: var(--violet); }
@media (max-width: 480px) { .key-gate button { width: 100%; } }
</style>
