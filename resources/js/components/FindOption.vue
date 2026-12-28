<script setup lang="ts">
import { computed, nextTick, ref, useId, watch } from 'vue'
import { Check, ChevronDown, Plus, Search } from '@lucide/vue'
import { PopoverRoot, PopoverTrigger, PopoverPortal, PopoverContent } from 'reka-ui'
import { normalize, useUI } from '@/lib/ui'
import { titleFamilies } from '@/lib/publishedFilters'
import { loadDirectory, termsFor } from '@/lib/directory'
import type { Labels } from '@/lib/types'
defineOptions({ inheritAttrs: false })
const p = defineProps<{
    options: Labels, aliases?: Record<string, { aliases?: string[] }>, label: string, placeholder: string,
    allowEmpty?: boolean, allowOther?: boolean, title?: boolean, invalid?: boolean, disabled?: boolean,
    country?: boolean, jobs?: string, plain?: boolean, compact?: boolean, caption?: string, details?: Labels, emptyMessage?: string, familyOptions?: Labels,
}>()
const emit = defineEmits<{ other: [title: string], family: [id: string] }>()
const value = defineModel<string>()
const { t, locale, catalog } = useUI({
    wider: ['No separate result for this title. You can compare the wider job family.',
        'Geen apart resultaat voor deze functie. Je kunt wel de hele functiegroep vergelijken.',
        'Aucun résultat distinct pour ce métier. Vous pouvez comparer la famille de métiers.',
        'Für diesen Beruf gibt es keinen eigenen Vergleich. Du kannst die Berufsgruppe vergleichen.'],
    no: ['No match. Try another spelling.', 'Geen resultaat. Probeer een andere spelling.', 'Aucun résultat. Essayez une autre orthographe.', 'Kein Treffer. Probiere eine andere Schreibweise.'],
    other: ['Use my own title', 'Eigen functietitel gebruiken', 'Saisir mon intitulé', 'Eigene Bezeichnung verwenden'],
    loading: ['Loading titles…', 'Functies laden…', 'Chargement des métiers…', 'Berufe werden geladen…'],
    retry: ['Load more titles', 'Meer functies laden', 'Charger les métiers', 'Weitere Berufe laden'],
})
const list = useId()
const input = ref<HTMLInputElement>()
const open = ref(false)
const term = ref('')
const position = ref(0)
const limit = ref(65)
const retry = ref(false)
let searchReady: Promise<void> | null = null
let gesture = 0
const waiting = ref(false)
let requestId = 0
const caption = computed(() => p.caption || p.options[value.value || ''] || p.placeholder)
const index = computed(() => {
    const collator = new Intl.Collator(locale.value,{sensitivity:'base',numeric:true})
    const items = Object.entries(p.options).filter(([k]) => k !== 'other' || !p.allowOther).map(([k,label]) => {
        const aliases = (p.country ? catalog.value.countries[k]?.aliases : p.aliases?.[k]?.aliases) || []
        const names = [label, ...aliases].map(normalize)
        return {k, label, names, text:names.join(' ')}
    })
    if (p.country) items.sort((a,b) => collator.compare(a.label,b.label))
    return items
})
const matches = computed(() => {
    const q = normalize(term.value)
    if (!q) return index.value
    const words = q.split(/\s+/)
    const supplemental = p.jobs ? termsFor(locale.value,p.jobs) : undefined
    const result = []
    for (const item of index.value) {
        const more = supplemental?.[item.k]
        if (!words.every(word => item.text.includes(word) || more?.includes(word))) continue
        const score = item.names[0] === q ? 0 : item.names.includes(q) ? 1 :
            !q.includes('|') && more?.includes('|' + q + '|') ? 2 :
            item.names[0].startsWith(q) ? 3 : item.names.some(n => n.startsWith(q)) ? 4 :
            item.names[0].includes(q) ? 5 : item.names.some(n => n.includes(q)) ? 6 :
            more?.includes('|' + q) ? 7 : more?.includes(q) ? 8 : 9
        result.push({...item,score})
    }
    return result.sort((a,b) => a.score - b.score)
})
const familyFor = computed(() => titleFamilies(catalog.value.roles))
const wider = computed(() => !waiting.value && !retry.value && p.familyOptions && term.value
    && !matches.value.length ? familyFor.value(term.value,p.familyOptions) : null)
function pickFamily(id: string) {
    emit('family', id)
    open.value = false
}
const options = computed(() => {
    const result: [string,string][] = matches.value.slice(0,limit.value).map(({k,label}) => [k,label])
    if (!term.value && value.value && value.value !== 'other' && p.options[value.value] && !result.some(([k]) => k === value.value)) {
        result.unshift([value.value,p.options[value.value]])
    }
    if (p.allowEmpty && !term.value) result.unshift(['', p.placeholder])
    if (p.allowOther && p.options.other && !waiting.value) result.push(['other',t.value.other])
    return result
})
async function titles() {
    const id = ++requestId
    retry.value = false
    waiting.value = true
    const terms = p.jobs ? loadDirectory(locale.value,'terms-' + p.jobs) : Promise.resolve()
    const result = await Promise.allSettled([loadDirectory(locale.value,'jobs'),terms])
    if (requestId !== id) return
    retry.value = result.some(r => r.status === 'rejected')
    waiting.value = false
}
function requestTitles() {
    searchReady = titles()
}
async function enter(event: KeyboardEvent) {
    if (event.isComposing) return
    const action = ++gesture
    // A fast typist can press Enter before the extended catalogue arrives.
    // Wait only on an empty set. Never apply a stale choice to a later query.
    if (!options.value.length && waiting.value) {
        await searchReady
        await nextTick()
        if (gesture !== action || !open.value || !input.value?.isConnected) return
    }
    choose(position.value)
}
watch(term, () => { gesture++; limit.value = 65; position.value = 0; void nextTick(reveal) })
watch([locale, () => p.jobs], () => {
    gesture++
    if (open.value && p.jobs) requestTitles()
})
watch(open, (show) => {
    gesture++
    if (show) {
        if (p.jobs) requestTitles()
        term.value = ''
        limit.value = 65
        position.value = Math.max(0, options.value.findIndex(([k]) => k === value.value))
        void nextTick(reveal)
    }
})
function reveal() {
    document.getElementById(list + '-' + position.value)?.scrollIntoView({ block: 'nearest' })
}
function more(e: Event) {
    const target = e.currentTarget as HTMLElement
    if (target.scrollTop + target.clientHeight >= target.scrollHeight - 80 && limit.value < matches.value.length) limit.value += 65
}
function move(direction: number) {
    gesture++
    if (!options.value.length) return
    if (direction > 0 && position.value >= limit.value - 2 && limit.value < matches.value.length) limit.value += 65
    position.value = (position.value + direction + options.value.length) % options.value.length
    void nextTick(reveal)
}
function choose(index: number) {
    const item = options.value[index]
    if (!item) return
    value.value = item[0]
    if (p.allowOther && item[0] === 'other') emit('other', term.value.trim())
    open.value = false
}
</script>
<template>
    <PopoverRoot v-model:open="open">
        <PopoverTrigger v-bind="$attrs" type="button" :disabled :role="country ? 'combobox' : undefined"
            :class="[title ? 'title-select' : plain ? 'text-select' : 'select-box', { 'select-compact': compact, 'is-empty': !value && !title, 'is-disabled': disabled }]"
            :aria-invalid="invalid || undefined" :aria-label="country ? label : label + ' · ' + caption" @keydown.down.prevent="open = true">
            <slot />
            <i v-if="country" class="flag" :class="'flag-' + value" aria-hidden="true"></i>
            <span class="select-caption">{{ caption }}</span>
            <ChevronDown class="select-chevron" :size="title ? 27 : plain || compact ? 14 : 17" />
        </PopoverTrigger>
        <PopoverPortal>
            <PopoverContent class="flyout find" align="start" :side-offset="9" :collision-padding="14" :aria-label="label" @open-auto-focus="(e) => { e.preventDefault(); input?.focus() }">
                <div class="find-input">
                    <Search :size="17" />
                    <input ref="input" v-model="term" type="text" autocomplete="off" spellcheck="false" :maxlength="allowOther ? 120 : 150" :aria-label="label" :placeholder="label"
                        role="combobox" aria-expanded="true" aria-autocomplete="list" :aria-controls="list"
                        :aria-activedescendant="options.length ? list + '-' + position : undefined"
                        @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter.prevent="enter" />
                </div>
                <div :id="list" role="listbox" class="option-list" :aria-label="label" @scroll.passive="more">
                    <div v-for="([k, text], idx) in options" :id="list + '-' + idx" :key="k" role="option"
                        :aria-selected="(value || '') === k" :class="{ 'is-hot': idx === position, 'own-title': allowOther && k === 'other' }"
                        @pointermove="position = idx" @mousedown.prevent @click="choose(idx)">
                        <i v-if="country" class="flag" :class="'flag-' + k" aria-hidden="true"></i>
                        <Plus v-if="allowOther && k === 'other'" :size="16" />
                        <span class="find-label">{{ text }}<small v-if="details?.[k]">{{ details[k] }}</small></span>
                        <Check v-if="(value || '') === k" :size="16" />
                    </div>
                </div>
                <p v-if="waiting" role="status" class="p-3 text-sm">{{ t.loading }}</p>
                <button v-else-if="retry" type="button" class="text-action p-3" @click="requestTitles">{{ t.retry }}</button>
                <div v-else-if="wider" class="wider">
                    <p role="status">{{ t.wider }}</p>
                    <button class="text-action" type="button" @click="pickFamily(wider)">{{ familyOptions?.[wider] }}</button>
                </div>
                <p v-else-if="!options.length" role="status" class="p-3 text-sm">{{ emptyMessage || t.no }}</p>
            </PopoverContent>
        </PopoverPortal>
    </PopoverRoot>
</template>
<style>
.flyout.find { z-index: 88; max-width: min(410px, 100vw - 28px); max-height: min(68dvh,var(--reka-popover-content-available-height)); }
.flyout.find .wider { padding: 8px 13px 10px; font-size: 14px; max-width: 290px; color: var(--copy); line-height: 1.55; }
.flyout.find .wider button { padding-block: 9px; font-size: 15px; }
.find-label { flex: 1; min-width: 0; overflow-wrap: anywhere; }
.find-label small { display: block; color: var(--muted); font-weight: 510; margin-top: 2px; }
.option-list [role=option] { min-height: 42px; }
.option-list [aria-selected=true] { background: var(--tint); }
.option-list svg { flex-shrink: 0; }
.own-title { position: sticky; bottom: 0; background-color: var(--surface); color: var(--violet); border-top: 1px solid var(--edge); }
</style>
