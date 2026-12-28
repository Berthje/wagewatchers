<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { BriefcaseBusiness, ChevronDown, MapPin, Search } from '@lucide/vue'
import { filterLabels } from '@/copy/explore'
import { useUI } from '@/lib/ui'
import { loadDirectory, ready } from '@/lib/directory'
import { changeMarket } from '@/lib/entry'
import type { Input, Labels, Track } from '@/lib/types'
import FindOption from '../FindOption.vue'
import HelpTip from '../HelpTip.vue'
import SelectBox from '../SelectBox.vue'
import Qualifications from './Qualifications.vue'
import YearsField from './YearsField.vue'

defineProps<{ errors: Labels }>()
const pending = defineModel<boolean>('pending', { default: false })
const data = defineModel<Input>({ required: true })
const { t, catalog, locale, month } = useUI({
    ...filterLabels,
    adjusted: [
        'The currency changed. Your pay date is now the first available month. Check it on the next step.',
        'De munt is gewijzigd. Je loondatum staat nu op de eerste beschikbare maand. Controleer die bij de volgende stap.',
        'La devise a changé. La date de paie passe au premier mois disponible. Vérifiez-la à l’étape suivante.',
        'Die Währung hat sich geändert. Der erste verfügbare Monat ist jetzt vorausgewählt. Prüfe ihn im nächsten Schritt.',
    ],
    choose: ['Choose', 'Kies', 'Choisir', 'Wählen'],
    search: ['Find your job title', 'Zoek je functie', 'Recherchez votre métier', 'Beruf suchen'],
    rawTitle: ['Your job title', 'Je functietitel', 'Intitulé de votre poste', 'Deine Berufsbezeichnung'],
    private: [
        'Your exact title stays private. Pick a matching role to include your salary in comparisons.',
        'Je exacte titel blijft privé. Kies een passende functie om je loon mee te laten tellen.',
        'Votre intitulé reste privé. Sélectionnez un métier proche pour inclure votre salaire dans les comparaisons.',
        'Deine genaue Bezeichnung bleibt privat. Wähle einen passenden Beruf, damit dein Gehalt in Vergleiche einfließt.',
    ],
    titleHint: [
        'Choose the role closest to your daily work. You can also keep your own title privately and select a general role for comparisons.',
        'Kies de functie die het best bij je taken past. Bewaar eventueel je exacte titel privé en kies een algemene functie voor vergelijkingen.',
        'Choisissez le métier le plus proche de votre travail. Vous pouvez aussi garder votre intitulé en privé et choisir un métier pour les comparaisons.',
        'Wähle die passendste Tätigkeit. Du kannst deinen genauen Titel privat speichern und einen allgemeinen Beruf für Vergleiche wählen.',
    ],
    regionHint: [
        'Choose where you usually work. Select country only to keep the location broad.',
        'Kies waar je gewoonlijk werkt. Kies alleen het land om je locatie algemeen te houden.',
        'Choisissez votre lieu de travail habituel ou uniquement le pays.',
        'Wähle deinen üblichen Arbeitsort. Du kannst auch nur das Land angeben.',
    ],
    closest: ['Compare as', 'Vergelijk als', 'Comparer en tant que', 'Vergleichen als'],
    town: ['Add a town or district', 'Stad of provincie toevoegen', 'Ajouter une ville ou un district', 'Ort oder Bezirk hinzufügen'],
    editPlace: ['Location details', 'Locatiegegevens', 'Détails du lieu', 'Ortsangaben'],
    optional: ['Optional', 'Optioneel', 'Facultatif', 'Optional'],
    waiting: ['Loading places…', 'Locaties laden…', 'Chargement des lieux…', 'Orte werden geladen…'],
    retry: ['Couldn’t load the list. Try again', 'Lijst niet geladen. Probeer opnieuw', 'Liste indisponible. Réessayer', 'Liste nicht verfügbar. Erneut versuchen'],
    reset: [
        'Changing country clears pay and local benefits. Continue?',
        'Als je van land verandert, worden loon en lokale voordelen gewist. Doorgaan?',
        'Changer de pays efface les montants et avantages locaux. Continuer ?',
        'Ein Länderwechsel löscht Beträge und lokale Leistungen. Fortfahren?',
    ],
    trackReset: [
        'Changing work type clears the pay, hours and benefits you entered. Continue?',
        'Als je van werkvorm verandert, worden loon, uren en voordelen gewist. Doorgaan?',
        'Changer de régime efface les montants, horaires et avantages. Continuer ?',
        'Ein Wechsel der Arbeitsform löscht Beträge, Stunden und Leistungen. Fortfahren?',
    ],
    trackConfirm: ['Change work type','Werkvorm wijzigen','Changer de régime','Arbeitsform wechseln'],
    confirm: ['Change country','Land wijzigen','Changer de pays','Land wechseln'],
    stay: ['Cancel','Annuleren','Annuler','Abbrechen'],
})
const countries = computed(() => Object.fromEntries(Object.entries(catalog.value.countries).map(([k,v]) => [k,v.label])))
const roles = computed(() => Object.fromEntries(Object.entries(catalog.value.roles).map(([k,v]) => [k,v.label])))
const standard = computed(() => Object.fromEntries(Object.entries(roles.value).filter(([k]) => k !== 'other')))
const custom = ref(data.value.role === 'other' || !!data.value.raw_title)
const places = computed(() => catalog.value.countries[data.value.country])
const area = ref(!!data.value.city || !!data.value.province)
const retry = ref('')
const loading = ref('')
const requested = ref('')
const adjusted = ref('')
const trackRequest = ref('')
watch([loading, requested, trackRequest], ([iso, country, track]) => {
    pending.value = !!(iso || country || track)
}, {flush: 'sync'})
const expanded = computed(() => area.value || !!data.value.city || !!data.value.province)
const hasMoney = computed(() => !!(data.value.gross || data.value.rate || data.value.net_amount || data.value.turnover || data.value.award ||
    data.value.director_gross_month || Object.keys(data.value.benefits).length))
const parent = computed(() => data.value.region !== 'country_only' ? data.value.region : '')
const provinces = computed(() => Object.fromEntries(Object.entries(places.value.provinces).filter(([key]) =>
    !parent.value || places.value.parents[key] === parent.value)))
const towns = computed(() => Object.fromEntries(Object.entries(places.value.cities).filter(([,v]) =>
    (!parent.value || parent.value === v.region) && (!data.value.province || data.value.province === v.province)).map(([key,v]) => [key,v.label])))
const details = computed(() => Object.fromEntries(Object.entries(places.value.cities).map(([key,v]) =>
    [key,[places.value.provinces[v.province || ''],places.value.regions[v.region]].filter((s,i,a) => s && a.indexOf(s) === i).join(' · ')])))
const provinceAliases = computed(() => Object.fromEntries(Object.entries(places.value.provinceAliases || {}).map(([k,aliases]) => [k,{aliases}])))
const regionAliases = computed(() => Object.fromEntries(Object.entries(places.value.regionAliases || {}).map(([k,aliases]) => [k,{aliases}])))
let revision = 0
async function selectCountry(iso: string, confirm = false) {
    if (!iso || loading.value) return
    const seq = ++revision
    trackRequest.value = ''
    if (!confirm && iso !== data.value.country && hasMoney.value) {
        requested.value = iso
        return
    }
    requested.value = retry.value = ''
    loading.value = iso
    try {
        const language = locale.value
        await loadDirectory(language,iso)
        if (seq !== revision || iso === data.value.country) return
        if (language !== locale.value) await loadDirectory(locale.value,iso)
        if (seq !== revision || !catalog.value.packs[iso]) return
        const { period, from } = catalog.value.packs[iso]
        const changed = changeMarket(data.value,iso,data.value.track,period)
        adjusted.value = changed.effective_month < from ? from : ''
        if (adjusted.value) changed.effective_month = from
        data.value = changed
        area.value = false
        const options = Object.keys(catalog.value.countries[iso].regions).filter(k => k !== 'country_only')
        if (options.length === 1) data.value.region = options[0]
    } catch { if (seq === revision) retry.value = iso }
    finally { if (seq === revision) loading.value = '' }
}
function selectTrack(key?: string, confirm = false) {
    if (!key || loading.value) return
    trackRequest.value = requested.value = ''
    if (key === data.value.track) return
    if (!confirm && (hasMoney.value || data.value.weekly_hours || data.value.full_time_hours || data.value.billable_days || data.value.leave_days)) {
        trackRequest.value = key
        return
    }
    data.value = changeMarket(data.value,data.value.country,key as Track,catalog.value.packs[data.value.country]?.period)
}
function selectPlace(key: 'region' | 'province' | 'city', code?: string) {
    if (key !== 'city') delete data.value.city
    if (key === 'region') delete data.value.province
    data.value[key] = code
    if (key === 'province' && code) data.value.region = places.value.parents[code]
    if (key === 'city' && code) {
        const city = places.value.cities[code]
        data.value.region = city.region
        data.value.province = city.province || undefined
    }
}
function selectRole(key?: string) {
    data.value.role = key
    custom.value = key === 'other'
    if (key !== 'other') delete data.value.raw_title
}
function useTitle(title: string) {
    custom.value = true
    if (title) data.value.raw_title = title
}
function toggleArea() {
    if (area.value) { area.value = false; return }
    area.value = true
    if (!ready(locale.value,data.value.country)) void selectCountry(data.value.country)
}
watch(data, item => { custom.value = item.role === 'other' || !!item.raw_title; area.value = !!item.city || !!item.province })
onMounted(() => {
    void loadDirectory(locale.value,'jobs').catch(() => undefined)
    if (expanded.value) void selectCountry(data.value.country)
})
</script>
<template>
    <div class="stack">
        <div class="two-col market">
            <div class="field" data-field="country">
                <span class="field-name">{{ t.country }}</span>
                <SelectBox kind="country" :disabled="!!loading" :label="t.country" :options="countries" :model-value="loading || data.country"
                    @update:model-value="key => key && selectCountry(key)" />
                <p v-if="errors.country" class="field-error">{{ errors.country }}</p>
            </div>
            <div class="field">
                <span class="field-name">{{ t.track }}</span>
                <SelectBox kind="track" :disabled="!!loading" :label="t.track" :options="catalog.tracks" :model-value="data.track"
                    @update:model-value="selectTrack"><BriefcaseBusiness :size="17" /></SelectBox>
            </div>
        </div>
        <p v-if="adjusted" class="info-note" role="status">{{ t.adjusted }} <b>{{ month(adjusted) }}</b></p>
        <div v-if="requested" class="info-note" role="status">
            <p>{{ t.reset }}</p>
            <div class="row mt-2"><button type="button" class="text-action" @click="selectCountry(requested,true)">{{ t.confirm }}</button>
                <button type="button" @click="requested = ''">{{ t.stay }}</button></div>
        </div>
        <div v-if="trackRequest" class="info-note" role="status">
            <p>{{ t.trackReset }}</p>
            <div class="row mt-2"><button type="button" class="text-action" @click="selectTrack(trackRequest,true)">{{ t.trackConfirm }}</button>
                <button type="button" @click="trackRequest = ''">{{ t.stay }}</button></div>
        </div>
        <p v-if="loading" class="sub" role="status">{{ t.waiting }}</p>
        <button v-else-if="retry" type="button" class="text-action" @click="selectCountry(retry)">{{ t.retry }}</button>
        <div class="two-col position">
            <div class="field" data-field="role">
                <span class="field-name">{{ t.role }}<HelpTip :label="t.role" :text="t.titleHint" /></span>
                <FindOption :jobs="data.country" allow-other :model-value="custom ? 'other' : data.role" :caption="custom ? data.raw_title : ''"
                    :invalid="!!errors.role" :options="roles" :aliases="catalog.roles" :label="t.role" :placeholder="t.search"
                    @other="useTitle" @update:model-value="selectRole"><Search :size="17" /></FindOption>
                <p v-if="errors.role" class="field-error">{{ errors.role }}</p>
            </div>
            <div class="field" data-field="region">
                <span class="field-name">{{ t.region }}<HelpTip :label="t.region" :text="t.regionHint" /></span>
                <FindOption v-if="Object.keys(places.regions).length > 14" :disabled="!!loading" :model-value="data.region" :options="places.regions" :label="t.region"
                    :aliases="regionAliases" :placeholder="t.choose" :invalid="!!errors.region" @update:model-value="v => selectPlace('region',v)">
                    <MapPin :size="17" />
                </FindOption>
                <SelectBox v-else :disabled="!!loading" :model-value="data.region" :options="places.regions" :label="t.region" :empty="t.choose"
                    :aria-invalid="!!errors.region" @update:model-value="v => selectPlace('region',v)"><MapPin :size="17" /></SelectBox>
                <p v-if="errors.region" class="field-error">{{ errors.region }}</p>
            </div>
        </div>
        <div v-if="custom" class="custom-title">
            <div class="two-col">
                <div class="field" data-field="raw_title">
                    <label for="job_title">{{ t.rawTitle }}</label>
                    <input id="job_title" v-model="data.raw_title" class="field-input" type="text" maxlength="120" autocomplete="off" :aria-invalid="!!errors.raw_title" />
                    <p v-if="errors.raw_title" class="field-error">{{ errors.raw_title }}</p>
                </div>
                <div class="field">
                    <span class="field-name">{{ t.closest }}</span>
                    <FindOption :jobs="data.country" :model-value="data.role === 'other' ? '' : data.role" :options="standard" :aliases="catalog.roles"
                        :label="t.closest" :placeholder="t.optional" allow-empty @update:model-value="role => data.role = role || 'other'" />
                </div>
            </div>
            <p class="sub mt-2">{{ t.private }}</p>
        </div>
        <div class="town-section">
            <button type="button" class="text-action" :disabled="!!loading" :aria-expanded="area" @click="toggleArea">{{ expanded ? t.editPlace : t.town }}
                <ChevronDown :size="15" :class="{ up:area }" /></button>
            <div v-if="area && !loading && !retry" class="two-col mt-3">
                <div v-if="Object.keys(provinces).length && data.country !== 'NL'" class="field" data-field="province">
                    <span class="field-name">{{ t.province }}</span>
                    <FindOption :model-value="data.province" :options="provinces" :aliases="provinceAliases" :label="t.province" :placeholder="t.optional"
                        allow-empty @update:model-value="key => selectPlace('province',key)" />
                    <p v-if="errors.province" class="field-error">{{ errors.province }}</p>
                </div>
                <div class="field" data-field="city">
                    <span class="field-name">{{ t.city }}</span>
                    <FindOption :model-value="data.city" :options="towns" :details :aliases="places.cities" :label="t.city" :placeholder="t.optional"
                        allow-empty @update:model-value="key => selectPlace('city',key)" />
                    <p v-if="errors.city" class="field-error">{{ errors.city }}</p>
                </div>
            </div>
        </div>
        <div class="two-col year-pair">
            <YearsField v-model="data" name="experience" :errors />
            <YearsField v-model="data" name="age" :errors />
        </div>
        <Qualifications v-model="data" :errors />
    </div>
</template>
<style scoped>
.market { grid-template-columns: minmax(0,.92fr) minmax(0,1.08fr); }
.sub { font-size: 13px; }
.custom-title { padding: 16px; border-radius: 17px; background: var(--wash); }
.town-section { margin-top: -11px; }
.town-section button { font-size: 13px; }
.up { transform: rotate(180deg); }
.position .field-name { min-height: 23px; }
@media (max-width: 555px) {
    .market,.position { grid-template-columns: minmax(0, 1fr); gap: 16px; }
}
</style>
