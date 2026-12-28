<script setup lang="ts">
import { computed } from 'vue'
import { Plus, X } from '@lucide/vue'
import { useUI } from '@/lib/ui'
import { filterLabels } from '@/copy/explore'
import { without } from '@/lib/filters'
import type { Input, Labels } from '@/lib/types'
import SelectBox from '../SelectBox.vue'
import FindOption from '../FindOption.vue'
import HelpTip from '../HelpTip.vue'

defineProps<{ errors: Labels }>()
const data = defineModel<Input>({ required: true })
const { t, catalog } = useUI({
    ...filterLabels,
    optional: ['Optional', 'Optioneel', 'Facultatif', 'Optional'],
    choose: ['Choose', 'Kies', 'Choisir', 'Wählen'],
    add: ['Add another qualification', 'Nog een diploma toevoegen', 'Ajouter un diplôme', 'Abschluss hinzufügen'],
    remove: ['Remove qualification', 'Diploma verwijderen', 'Supprimer le diplôme', 'Abschluss entfernen'],
    hint: [
        'Choose a qualification and its subject. You can add more, including two degrees at the same level. Each salary counts once in a matching group.',
        'Kies je diploma en de studierichting. Je kunt extra diploma’s toevoegen, ook van hetzelfde niveau. Elk loon telt één keer per groep mee.',
        'Choisissez un diplôme et sa spécialité. Ajoutez-en d’autres, même de niveau identique. Un salaire compte une fois par groupe.',
        'Wähle Abschluss und Fach. Du kannst auch mehrere Abschlüsse derselben Stufe hinzufügen. Dein Gehalt zählt einmal je Gruppe.',
    ],
})
const visible = computed(() => !!data.value.education && data.value.education !== 'withheld')
const levels = computed(() => without(catalog.value.education,'withheld'))
function level(key?: string) {
    data.value.education = key
    if (!visible.value) { delete data.value.additional_degrees; delete data.value.study }
}
function add() {
    if (!data.value.additional_degrees) data.value.additional_degrees = []
    data.value.additional_degrees.push({education:''})
}
</script>
<template>
    <div class="qualifications">
        <div :class="visible ? 'two-col' : ''">
            <div class="field" data-field="education">
                <div class="field-name">{{ t.education }} <HelpTip :label="t.education" :text="t.hint" /></div>
                <SelectBox :model-value="data.education" :options="catalog.education" :label="t.education" :empty="t.optional"
                    :aria-invalid="!!errors.education" @update:model-value="level" />
                <p v-if="errors.education" class="field-error">{{ errors.education }}</p>
            </div>
            <div v-if="visible" class="field" data-field="study">
                <span class="field-name">{{ t.study }}</span>
                <FindOption v-model="data.study" :label="t.study" :options="catalog.study" :placeholder="t.optional" allow-empty />
                <p v-if="errors.study" class="field-error">{{ errors.study }}</p>
            </div>
        </div>
        <div v-for="(degree,i) in data.additional_degrees" :key="i" class="degree">
            <div class="degree-head"><b>{{ t.education }} {{ i+2 }}</b>
                <button type="button" :aria-label="t.remove + ' ' + (i+2)" @click="data.additional_degrees?.splice(i,1)"><X :size="17" /></button>
            </div>
            <div class="two-col">
                <div class="field" :data-field="'additional_degrees.'+i+'.education'">
                    <SelectBox v-model="degree.education" :options="levels" :label="t.education + ' ' + (i+2)" :empty="t.choose"
                        :aria-invalid="!!errors['additional_degrees.'+i+'.education']" />
                    <p v-if="!degree.education && errors['additional_degrees.'+i+'.education']" class="field-error">{{ errors['additional_degrees.'+i+'.education'] }}</p>
                </div>
                <div class="field">
                    <FindOption v-model="degree.study" :label="t.study + ' ' + (i+2)" :options="catalog.study" :placeholder="t.study" allow-empty />
                </div>
            </div>
        </div>
        <button v-if="visible && (data.additional_degrees?.length || 0) < 12" type="button" class="text-action justify-self-start" @click="add">
            <Plus :size="16" />{{ t.add }}
        </button>
        <p v-if="errors.additional_degrees" class="field-error">{{ errors.additional_degrees }}</p>
    </div>
</template>
<style scoped>
.qualifications { display: grid; gap: 12px; }
.degree-head { display: flex; justify-content: space-between; align-items: center; font-size: 14px; margin-bottom: 6px; }
.degree-head button { color: var(--muted); padding: 6px; border-radius: 100%; }
.degree-head button:hover { color: var(--violet); background: var(--tint); }
.field-name { min-height: 23px; }
.text-action { font-size: 13px; }
</style>
