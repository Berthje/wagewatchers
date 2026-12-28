<script setup lang="ts">
import { onBeforeUnmount, ref, useId } from 'vue'
import { useUI } from '@/lib/ui'
import { Info } from '@lucide/vue'
import { PopoverRoot, PopoverTrigger, PopoverPortal, PopoverContent, PopoverArrow } from 'reka-ui'

defineProps<{ label: string, text: string }>()
const { t } = useUI({ help: ['Help', 'Uitleg', 'Aide', 'Hilfe'] })
const id = useId()
const open = ref(false)
let byHover = false
let pin = false
let timeout: ReturnType<typeof setTimeout> | null = null
function cancel() {
    if (timeout !== null) clearTimeout(timeout)
    timeout = null
}
function show(e: PointerEvent) {
    if (e.pointerType !== 'mouse') return
    cancel()
    if (!open.value) timeout = setTimeout(() => { open.value = true; byHover = true }, 340)
}
function leave() {
    cancel()
    if (byHover) timeout = setTimeout(() => set(false),180)
}
function trigger() {
    cancel()
    pin = byHover
}
function set(value: boolean) {
    cancel()
    if (pin && byHover && !value) {
        byHover = pin = false
        return
    }
    pin = false
    byHover = false
    open.value = value
}
onBeforeUnmount(cancel)
</script>
<template>
    <PopoverRoot :open @update:open="set">
        <PopoverTrigger type="button" class="tip-trigger" :aria-label="t.help + ' · ' + label" :aria-describedby="id"
            @pointerenter="show" @pointerleave="leave" @click.capture="trigger" @pointerdown="cancel">
            <Info :size="15" :stroke-width="1.85" aria-hidden="true" />
        </PopoverTrigger>
        <span :id class="sr-only">{{ text }}</span>
        <PopoverPortal>
            <PopoverContent class="tip-panel" side="top" :collision-padding="14" :side-offset="5" :aria-label="label"
                @pointerenter="cancel" @pointerleave="leave" @open-auto-focus.prevent @close-auto-focus.prevent>
                <span class="tip-body">{{ text }}</span><PopoverArrow class="tip-arrow" :width="14" :height="7" />
            </PopoverContent>
        </PopoverPortal>
    </PopoverRoot>
</template>
<style>
.tip-trigger { display: inline-grid; place-items: center; flex-shrink: 0; width: 28px; height: 28px; border-radius: 50%; color: var(--muted); vertical-align: middle; margin: -4px 0; }
.tip-trigger:hover,.tip-trigger[data-state=open] { color: var(--violet); background: var(--tint); }
.tip-panel { position: relative; z-index: 108; width: max-content; max-width: min(310px,100vw - 28px); background: light-dark(#191835,#f1efff); color: light-dark(#fafaff,#1e1b3d); font-size: 14px; font-weight: 500; line-height: 1.53; text-wrap: pretty; border-radius: 15px; box-shadow: var(--depth); animation: choose-in .14s ease; }
.tip-body { display: block; white-space: normal; padding: 14px 17px; border-radius: inherit; max-height: min(320px, var(--reka-popover-content-available-height)); overflow: auto; overflow-wrap: anywhere; overscroll-behavior: contain; }
.tip-arrow { fill: light-dark(#191835,#f1efff); }
@media (pointer:coarse) { .tip-trigger { width: 33px; height: 33px; margin-block: -6px; } }
</style>
