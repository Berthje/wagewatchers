<script setup lang="ts">
import { computed, nextTick, ref, useId, watch } from 'vue'
import { Check, ChevronDown, Search } from '@lucide/vue'
import { PopoverRoot, PopoverTrigger, PopoverPortal, PopoverContent } from 'reka-ui'
import { normalize, useUI } from '@/lib/ui'
import type { Labels } from '@/lib/types'

const p = defineProps<{ options: Labels, aliases?: Record<string, { aliases?: string[] }>, label: string, placeholder: string, allowEmpty?: boolean, allowOther?: boolean, title?: boolean, invalid?: boolean }>()
const emit = defineEmits<{ other: [title: string] }>()
const value = defineModel<string>()
const { t } = useUI({
    no: ['No match. Try another spelling.', 'Geen resultaat. Probeer een andere spelling.', 'Aucun résultat. Essayez une autre orthographe.', 'Kein Treffer. Probiere eine andere Schreibweise.'],
    other: ['Use my own title privately', 'Mijn eigen titel privé gebruiken', 'Utiliser mon intitulé en privé', 'Eigenen Titel privat verwenden'],
})
const list = useId()
const input = ref<HTMLInputElement>()
const open = ref(false)
const term = ref('')
const position = ref(0)
const options = computed(() => {
    const words = normalize(term.value).split(/\s+/)
    const result = Object.entries(p.options).filter(([k, label]) => {
        if (p.allowOther && k === 'other') return false
        const text = normalize([label, ...(p.aliases?.[k]?.aliases || [])].join(' '))
        return words.every((word) => text.includes(word))
    })
    if (p.allowEmpty && !term.value) result.unshift(['', p.placeholder])
    if (p.allowOther && p.options.other) result.push(['other', term.value.trim() ? t.value.other : p.options.other])
    return result
})
watch(term, () => { position.value = 0; void nextTick(reveal) })
watch(open, (show) => {
    if (show) {
        term.value = ''
        position.value = Math.max(0, options.value.findIndex(([k]) => k === value.value))
        void nextTick(() => reveal())
    }
})
function reveal() {
    document.getElementById(list + '-' + position.value)?.scrollIntoView({ block: 'nearest' })
}
function move(direction: number) {
    if (!options.value.length) return
    position.value = (position.value + direction + options.value.length) % options.value.length
    reveal()
}
function choose(index: number) {
    const item = options.value[index]
    if (!item) return
    value.value = item[0]
    if (p.allowOther && item[0] === 'other' && term.value.trim()) emit('other', term.value.trim())
    open.value = false
}
</script>

<template>
    <PopoverRoot v-model:open="open">
        <PopoverTrigger type="button" :class="title ? 'title-select' : 'select-box'" :aria-invalid="invalid || undefined" :aria-label="label + ' · ' + (p.options[value || ''] || placeholder)">
            <slot />
            <span>{{ p.options[value || ''] || placeholder }}</span>
            <ChevronDown class="select-chevron" :size="title ? 27 : 17" />
        </PopoverTrigger>
        <PopoverPortal>
            <PopoverContent class="flyout find" align="start" :side-offset="9" :collision-padding="14" :aria-label="label" @open-auto-focus="(e) => { e.preventDefault(); input?.focus() }">
                <div class="find-input">
                    <Search :size="17" />
                    <input ref="input" v-model="term" type="text" autocomplete="off" spellcheck="false" :maxlength="allowOther ? 120 : 150" :aria-label="label" :placeholder="label"
                        role="combobox" aria-expanded="true" aria-autocomplete="list" :aria-controls="list"
                        :aria-activedescendant="options.length ? list + '-' + position : undefined"
                        @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter.prevent="choose(position)" />
                </div>
                <div :id="list" role="listbox" class="option-list" :aria-label="label">
                    <div v-for="([k, text], idx) in options" :id="list + '-' + idx" :key="k" role="option"
                        :aria-selected="(value || '') === k" :class="{ 'is-hot': idx === position }"
                        @pointermove="position = idx" @mousedown.prevent @click="choose(idx)">
                        {{ text }} <Check v-if="(value || '') === k" :size="16" />
                    </div>
                </div>
                <p v-if="!options.length" role="status" class="p-3 text-sm">{{ t.no }}</p>
            </PopoverContent>
        </PopoverPortal>
    </PopoverRoot>
</template>
