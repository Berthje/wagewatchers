<script setup lang="ts">
import { computed, useId } from 'vue'
import HelpTip from '../HelpTip.vue'
import { decimal } from '@/lib/entry'
import { useUI } from '@/lib/ui'
const p = defineProps<{
    label: string, unit?: string, hint?: string, tip?: string, error?: string, placeholder?: string, integer?: boolean,
    name?: string, required?: boolean, readonly?: boolean
}>()
const next = defineModel<string | number>()
const id = useId()
const { t, currency } = useUI({
    invalid: ['Use digits and up to 2 decimals, without thousands separators.', 'Gebruik cijfers en maximaal 2 decimalen, zonder duizendtallen te scheiden.', 'Saisissez des chiffres et 2 décimales au maximum, sans séparateur de milliers.', 'Ziffern und bis zu 2 Nachkommastellen ohne Tausendertrennzeichen.'],
    whole: ['Use a whole number.', 'Gebruik een geheel getal.', 'Saisissez un nombre entier.', 'Bitte eine ganze Zahl eingeben.'],
    mean: ['Did you mean', 'Bedoelde je', 'Voulez-vous dire', 'Meintest du'],
})
const issue = computed(() => {
    if (p.error) return p.error
    const normalized = decimal(next.value,currency.value)
    if (normalized === null && !/[.,]$/.test(String(next.value))) return t.value.invalid
    if (p.integer && normalized?.includes('.')) return t.value.whole
    return ''
})
const suggestion = computed(() => /^\s*\d{1,3}[.,]\d{3}\s*$/.test(String(next.value)) ? String(next.value).replace(/\D/g,'') : '')
</script>
<template>
    <div class="field" :data-field="name">
        <div class="field-name"><label :for="id">{{ label }}</label><HelpTip v-if="tip" :label :text="tip" /></div>
        <div class="row amount-row">
            <div class="amount field-input" :class="{ 'is-invalid': issue }">
                <span v-if="unit === 'money'">{{ currency === 'EUR' ? '€' : currency === 'GBP' ? '£' : currency }}</span>
                <input :id v-model="next" type="text" :inputmode="integer ? 'numeric':'decimal'" :readonly :aria-required="required || undefined"
                    :aria-describedby="issue || hint ? id+'-help' : undefined" :aria-invalid="issue ? true : undefined"
                    :placeholder autocomplete="off" spellcheck="false" maxlength="24" />
                <span v-if="unit && unit !== 'money'">{{ unit }}</span>
            </div>
            <slot />
        </div>
        <p v-if="issue" :id="id+'-help'" class="field-error" role="status">{{ issue }}
            <button v-if="suggestion" type="button" class="underline" @click="next = suggestion">{{ t.mean }} {{ suggestion }}?</button>
        </p>
        <p v-else-if="hint" :id="id+'-help'" class="sub">{{ hint }}</p>
    </div>
</template>
<style scoped>
.field-name { line-height: 1.45; }
.amount-row { min-width: 0; }
.amount { display: flex; align-items: center; gap: 10px; flex: 1; }
.amount span { font-size: 15px; color: var(--muted); font-weight: 630; white-space: nowrap; }
.amount input { font-size: 16px; height: 100%; min-width: 0; width: 100%; outline: none; font-weight: 625; font-variant-numeric: tabular-nums; }
.amount input::placeholder { font-size: 15px; font-weight: 490; color: var(--quiet); }
.amount.is-invalid { border-color: var(--warning); }
.sub { font-size: 13px; }
</style>
