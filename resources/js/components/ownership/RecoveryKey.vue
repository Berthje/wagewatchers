<script setup lang="ts">
import { Check, KeyRound } from '@lucide/vue'
import { ref, watch } from 'vue'
import { recovery } from '@/copy/ownership'
import { api, describe } from '@/lib/api'
import { useUI } from '@/lib/ui'
import SecretTools from './SecretTools.vue'

const p = defineProps<{ secret: string, series: string, readonly?: boolean }>()
const emit = defineEmits<{ acknowledged: [] }>()
const { locale, t } = useUI(recovery)
const busy = ref(false)
const error = ref('')
const saved = ref(false)
const remember = ref(false)
watch(() => p.secret, () => {
    remember.value = saved.value = false
    error.value = ''
})

async function acknowledge() {
    if (busy.value || saved.value) return
    busy.value = true
    error.value = ''
    try {
        if (!p.readonly) {
            // Explicit device enrolment also acknowledges the receipt in its transaction.
            if (remember.value) await api(locale.value, 'entries/' + p.series + '/remember', 'POST', { confirm: true })
            else await api(locale.value, 'entries/' + p.series + '/ack', 'POST')
        }
        saved.value = true
        emit('acknowledged')
    } catch (reason) {
        error.value = describe(reason, locale.value)
    } finally {
        busy.value = false
    }
}
</script>

<template>
    <section class="recovery-key">
        <p v-if="saved" role="status" class="row"><Check :size="18" />{{ t.done }}</p>
        <template v-else>
            <div class="row">
                <KeyRound :size="22" />
                <h3>{{ t.title }}</h3>
            </div>
            <p class="sub">{{ t.warning }}</p>
            <SecretTools :secret />
            <label v-if="!readonly" class="tick remember">
                <input v-model="remember" type="checkbox" autocomplete="off" :disabled="busy" @change="error = ''" />
                <span><strong>{{ t.remember }}</strong><small>{{ t.personal }}</small></span>
            </label>
            <p v-if="error" class="field-error" role="alert">{{ error }}</p>
            <div class="ack">
                <p class="sub">{{ t.once }}</p>
                <button class="btn primary" type="button" :disabled="busy" @click="acknowledge">
                    <Check :size="17" />{{ busy ? t.busy : t.saved }}
                </button>
            </div>
        </template>
    </section>
</template>

<style scoped>
.recovery-key { display: grid; gap: 15px; min-width: 0; padding: clamp(17px, 3vw, 25px); background: var(--air); border: 1px solid var(--handle); border-radius: 21px; }
.recovery-key .row { color: var(--violet); }
.recovery-key .sub { color: var(--copy); }
.remember { padding-top: 5px; }
.remember small { display: block; font-size: 13px; margin-top: 3px; }
.ack { border-top: 1px solid var(--line); padding-top: 17px; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
.ack p { flex: 1 1 160px; font-size: 13px; }
.ack button { max-width: 100%; }
@media print { .recovery-key { display: none !important; } }
</style>
