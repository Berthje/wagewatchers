<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Check, Copy } from '@lucide/vue'
import { api, describe } from '@/lib/api'
import { markdown } from '@/lib/markdown'
import { useUI } from '@/lib/ui'
import type { Catalog, Entry } from '@/lib/types'
import Sheet from './Sheet.vue'
import SelectBox from './SelectBox.vue'

const p = defineProps<{ entry: Entry }>()
const { t, catalog, locale } = useUI({
    share: ['Copy as Reddit Markdown', 'Kopieer als Reddit-Markdown', 'Copier au format Reddit', 'Als Reddit-Markdown kopieren'],
    language: ['Template language', 'Taal sjabloon', 'Langue du modèle', 'Vorlagensprache'],
    notice: ['Review the rounded figures. Posting from your own account can identify you. We never post or include private links.', 'Controleer de afgeronde bedragen. Via je account kunnen mensen je herkennen. We posten niets en delen geen privélinks.', 'Relisez les chiffres arrondis. Publier depuis votre compte peut vous identifier. Aucun envoi ni lien privé.', 'Prüfe die gerundeten Beträge. Ein Beitrag von deinem Konto kann dich identifizieren. Wir posten nichts und fügen keine privaten Links hinzu.'],
    age: ['Include my age band and education', 'Leeftijdsgroep en diploma toevoegen', 'Inclure ma tranche d’âge et mon diplôme', 'Altersgruppe und Abschluss angeben'],
    copy: ['Copy Markdown', 'Markdown kopiëren', 'Copier le Markdown', 'Markdown kopieren'],
    done: ['Copied', 'Gekopieerd', 'Copié', 'Kopiert'],
    fallback: ['Select and copy the text below.', 'Selecteer en kopieer de tekst hieronder.', 'Sélectionnez et copiez le texte.', 'Text unten auswählen und kopieren.'],
    review: ['Review your post', 'Controleer je bericht', 'Aperçu de la publication', 'Beitrag prüfen'],
})
const visible = ref(false)
const language = ref<'nl'|'en'>(p.entry.input.country === 'NL' && locale.value === 'nl' ? 'nl' : 'en')
const choices = computed<Record<string,string>>(() => p.entry.input.country === 'BE' ?
    { en: 'r/BESalary · English' } as Record<string,string> : { nl:'r/NLSalaris · Nederlands', en:'r/NLSalaris · English' })
const personal = ref(false)
const translated = ref<Catalog>()
const error = ref('')
const copied = ref(false)
const box = ref<HTMLTextAreaElement>()
const post = computed(() => translated.value && markdown(p.entry,translated.value,language.value,personal.value))
let version = 0
watch([visible, language], async ([show,lang]) => {
    const id = ++version
    error.value = ''
    translated.value = undefined
    copied.value = false
    if (!show) return
    try {
        const c = lang === locale.value ? catalog.value : await api<Catalog>(lang, 'vocabulary')
        if (id === version) translated.value = c
    } catch (e) { error.value = describe(e,locale.value) }
})
watch(personal, () => { copied.value = false })
async function copy() {
    if (!post.value) return
    try {
        await navigator.clipboard.writeText(post.value)
        copied.value = true
    } catch {
        error.value = t.value.fallback
        box.value?.focus()
        box.value?.select()
    }
}
</script>
<template>
    <button class="text-action" type="button" aria-haspopup="dialog" @click="visible = true"><Copy />{{ t.share }}</button>
    <Sheet v-model:open="visible" :title="t.review" :description="t.notice">
        <div class="stack">
            <SelectBox v-if="entry.input.country === 'NL'" v-model="language" :options="choices" :label="t.language" />
            <strong v-else>r/BESalary · English</strong>
            <label class="tick"><input v-model="personal" type="checkbox" />{{ t.age }}</label>
            <p v-if="error" class="field-error" role="status">{{ error }}</p>
            <textarea v-if="post" ref="box" class="field-input font-mono" readonly :value="post" :aria-label="t.review" />
        </div>
        <template #footer><button type="button" class="btn primary" :disabled="!post" @click="copy">
            <component :is="copied ? Check : Copy" :size="17" /> {{ copied ? t.done : t.copy }}
        </button></template>
    </Sheet>
</template>
<style scoped>
textarea { min-height: 48dvh; font-size: 13px; font-weight: 450; line-height: 1.65; }
</style>
