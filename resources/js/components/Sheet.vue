<script setup lang="ts">
import { releaseFocus } from '@/lib/modalFocus'
import { DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'reka-ui'
import { X } from '@lucide/vue'
import { useUI } from '@/lib/ui'
defineProps<{ title: string, description?: string, compact?: boolean }>()
const open = defineModel<boolean>('open', { required: true })
const { t } = useUI({ close: ['Close', 'Sluiten', 'Fermer', 'Schließen'] })
</script>

<template>
    <DialogRoot v-model:open="open">
        <DialogPortal>
            <DialogOverlay class="scrim" />
            <DialogContent @close-auto-focus="releaseFocus" class="sheet" :class="{ compact }" @open-auto-focus="(e) => {
                if (compact) return
                e.preventDefault()
                const title = (e.currentTarget as HTMLElement)?.querySelector('h2')
                title?.focus()
            }">
                <header class="sheet-title">
                    <DialogTitle tabindex="-1">{{ title }}</DialogTitle>
                    <button class="icon-button" type="button" :aria-label="t.close" @click="open = false"><X /></button>
                </header>
                <DialogDescription :class="description ? 'sheet-sub' : 'sr-only'">{{ description || title }}</DialogDescription>
                <div class="sheet-body" tabindex="0" role="region" :aria-label="title"><slot /></div>
                <div v-if="$slots.footer" class="sheet-actions"><slot name="footer" /></div>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
