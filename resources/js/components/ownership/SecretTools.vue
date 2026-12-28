<script setup lang="ts">
import { Check, Copy, Download, Link, Printer } from '@lucide/vue'
import { nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { recovery } from '@/copy/ownership'
import { useUI } from '@/lib/ui'

const p = defineProps<{ secret: string, ticket?: boolean }>()
const { t, path } = useUI(recovery)
const copied = ref<'key' | 'url' | null>(null)
const manual = ref('')
const manualField = ref<HTMLTextAreaElement>()
const printOrigin = ref('')
let reset: ReturnType<typeof setTimeout>
let alive = true
watch(() => p.secret, () => {
    manual.value = ''
    copied.value = null
    if (printOrigin.value) finishPrint()
})

async function copy(kind: 'key' | 'url') {
    manual.value = ''
    const value = kind === 'key' ? p.secret : location.origin + '/manage#key=' + p.secret
    try {
        await navigator.clipboard.writeText(value)
        if (!alive) return
        copied.value = kind
        clearTimeout(reset)
        reset = setTimeout(() => { copied.value = null }, 2000)
    } catch {
        if (!alive) return
        manual.value = value
        await nextTick()
        manualField.value?.focus()
        manualField.value?.select()
    }
}

function download() {
    const url = location.origin + (p.ticket ? path('feedback') : '/manage')
    const blob = new Blob([url + '\n\n' + p.secret + '\n'], { type: 'text/plain;charset=utf-8' })
    const anchor = document.createElement('a')
    anchor.href = URL.createObjectURL(blob)
    anchor.download = p.ticket ? 'WageWatchers-status.txt' : 'WageWatchers-private-key.txt'
    document.body.appendChild(anchor)
    anchor.click()
    anchor.remove()
    setTimeout(() => URL.revokeObjectURL(anchor.href), 5000)
}

function finishPrint() {
    document.body.classList.remove('ww-printing')
    printOrigin.value = ''
    window.removeEventListener('afterprint', finishPrint)
}

async function print() {
    printOrigin.value = location.origin + '/manage'
    await nextTick()
    if (!alive) return
    document.body.classList.add('ww-printing')
    window.addEventListener('afterprint', finishPrint, { once: true })
    window.print()
}

onBeforeUnmount(() => {
    alive = false
    clearTimeout(reset)
    if (printOrigin.value) finishPrint()
})
</script>

<template>
    <div class="secret-tools">
        <code class="private-code" dir="ltr" translate="no">{{ secret }}</code>
        <div class="save-actions">
            <button type="button" class="btn solid small" @click="download"><Download :size="16" />{{ ticket ? t.save : t.backup }}</button>
            <button type="button" class="btn outline small" @click="copy('key')">
                <Check v-if="copied === 'key'" :size="16" /><Copy v-else :size="16" />
                {{ copied === 'key' ? t.copied : ticket ? t.copy : t.copyKey }}
            </button>
            <button v-if="!ticket" type="button" class="text-action" @click="print"><Printer />{{ t.print }}</button>
        </div>
        <div v-if="!ticket" class="private-link">
            <button type="button" class="text-action" @click="copy('url')">
                <Check v-if="copied === 'url'" /><Link v-else />{{ copied === 'url' ? t.copied : t.link }}
            </button>
            <p class="sub">{{ t.linkRisk }}</p>
        </div>
        <label v-if="manual" class="field">
            <span class="field-name">{{ t.manualCopy }}</span>
            <textarea ref="manualField" dir="ltr" readonly autocomplete="off" spellcheck="false" class="field-input" :value="manual" />
        </label>
        <span class="sr-only" role="status">{{ copied ? t.copied : '' }}</span>
        <Teleport v-if="printOrigin" to="body">
            <div class="ww-recovery-print" dir="ltr" translate="no">
                <p>{{ printOrigin }}</p><code>{{ secret }}</code>
            </div>
        </Teleport>
    </div>
</template>

<style scoped>
.secret-tools { min-width: 0; display: grid; gap: 16px; }
.private-code { border: 1px solid var(--line); color: var(--ink); background: var(--surface); padding: 14px 16px; border-radius: 14px; letter-spacing: .035em; font-size: 15px; line-height: 1.65; user-select: all; overflow-wrap: anywhere; }
.save-actions { display: flex; align-items: center; gap: 9px 13px; flex-wrap: wrap; }
.save-actions button { min-height: 42px; }
.private-link { display: grid; justify-items: start; gap: 3px; }
.private-link p { font-size: 13px; }
.ww-recovery-print { display: none; }
@media print {
    :global(body.ww-printing > *:not(.ww-recovery-print)) { display: none !important; }
    .ww-recovery-print { display: block; padding: 28pt; background: white; color: black; font-size: 16pt; line-height: 1.7; overflow-wrap: anywhere; }
    .ww-recovery-print p { margin-bottom: 12pt; }
    .secret-tools { display: none !important; }
}
</style>
