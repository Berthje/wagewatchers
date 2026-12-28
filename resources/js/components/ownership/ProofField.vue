<script setup lang="ts">
import { Eye, EyeOff, KeyRound } from '@lucide/vue'
import { ref, useId } from 'vue'
import { recovery } from '@/copy/ownership'
import { useUI } from '@/lib/ui'

const value = defineModel<string>({ required: true })
defineProps<{ label: string, invalid?: boolean, ticket?: boolean, disabled?: boolean }>()
const { t } = useUI(recovery)
const revealed = ref(false)
const field = ref<HTMLInputElement>()
const id = useId()
defineExpose({ focus: () => field.value?.focus() })
</script>

<template>
    <div class="field">
        <label :for="id">{{ label }}</label>
        <div class="field-input proof" :class="{ invalid }">
            <KeyRound :size="18" aria-hidden="true" />
            <input ref="field" :id v-model="value" :type="revealed ? 'text' : 'password'" :disabled
                :aria-invalid="invalid" :placeholder="ticket ? 'FB1-…' : 'WW1-…'" dir="ltr" spellcheck="false"
                autocomplete="off" autocapitalize="off" autocorrect="off" maxlength="480" required
                data-1p-ignore data-lpignore="true" />
            <button type="button" :aria-label="(revealed ? t.hide : t.show) + ' · ' + label" :disabled
                :aria-pressed="revealed" @click="revealed = !revealed">
                <EyeOff v-if="revealed" :size="19" /><Eye v-else :size="19" />
            </button>
        </div>
    </div>
</template>

<style scoped>
.proof { height: 53px; display: flex; align-items: center; gap: 11px; color: var(--muted); padding-right: 4px; }
.proof.invalid { border-color: var(--warning); }
.proof input { outline: none; height: 100%; min-width: 0; flex: 1; font-family: ui-monospace, monospace; font-size: 16px; color: var(--ink); }
.proof button { width: 43px; height: 43px; flex-shrink: 0; display: grid; place-items: center; border-radius: 10px; }
.proof button:hover { color: var(--violet); background: var(--wash); }
</style>
