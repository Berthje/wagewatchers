<script setup lang="ts">
import FindOption from './FindOption.vue'
import { releaseFocus } from '@/lib/modalFocus'
import { computed } from 'vue'
import {
    SelectContent, SelectItem, SelectItemIndicator, SelectItemText, SelectPortal, SelectRoot,
    SelectTrigger, SelectViewport,
} from 'reka-ui'
import { Building2, BriefcaseBusiness, Check, ChevronDown, GraduationCap, Laptop, NotebookPen, Scale } from '@lucide/vue'
import type { Labels } from '@/lib/types'
defineOptions({ inheritAttrs: false })
const p = defineProps<{
    options: Labels, label: string, empty?: string, placeholder?: string, id?: string, disabled?: boolean, compact?: boolean,
    kind?: 'country' | 'track' | 'period', plain?: boolean, order?: 'ascending' | 'descending'
}>()
const value = defineModel<string>()
const clear = '__empty__'
const items = computed(() => {
    const list = Object.entries(p.options)
    if (p.order) list.sort(([a], [b]) => (Number(a) - Number(b)) * (p.order === 'descending' ? -1 : 1))
    if (p.empty !== undefined) list.unshift([clear, p.empty])
    return list
})
const trackIcons: Record<string, typeof Building2> = {
    employee: BriefcaseBusiness, freelance_sole_trader: Laptop, freelance_company: Building2,
    stipend_fellowship: GraduationCap, regulated_fee: Scale, student: NotebookPen,
}
const current = computed(() => value.value && Object.hasOwn(p.options, value.value) ? value.value : (p.empty !== undefined ? clear : undefined))
</script>

<template>
    <FindOption v-if="kind === 'country'" v-model="value" v-bind="$attrs" :id country :label :options :plain :compact :disabled :placeholder="empty || ''" />
    <SelectRoot v-else :model-value="current" :disabled @update:model-value="key => value = key === clear || !key ? '' : String(key)">
        <SelectTrigger v-bind="$attrs" :id :aria-label="label" :class="[plain ? 'text-select' : 'select-box', { 'select-compact': compact, 'is-disabled': disabled, 'is-empty': !value }]">
            <slot />
            <span class="select-caption">{{ current && current !== clear ? options[current] : empty ?? placeholder }}</span>
            <ChevronDown class="select-chevron" :size="compact || plain ? 14 : 17" />
        </SelectTrigger>
        <SelectPortal>
            <SelectContent @close-auto-focus="releaseFocus" class="prism-select" :class="{ 'track-list': kind === 'track', 'period-list': kind === 'period' }"
                position="popper" align="start" :collision-padding="14" :side-offset="9" :aria-label="label">
                <SelectViewport class="prism-options">
                    <SelectItem v-for="[key, text] in items" :key="key" :value="key" :text-value="text" class="prism-choice">
                        <span v-if="kind === 'track' && trackIcons[key]" class="choice-symbol">
                            <component :is="trackIcons[key]" :size="17" />
                        </span>
                        <SelectItemText class="choice-text">{{ text }}</SelectItemText>
                        <SelectItemIndicator class="choice-check"><Check :size="16" :stroke-width="2.6" /></SelectItemIndicator>
                    </SelectItem>
                </SelectViewport>
            </SelectContent>
        </SelectPortal>
    </SelectRoot>
</template>
