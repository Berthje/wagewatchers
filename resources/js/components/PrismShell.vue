<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { PopoverRoot, PopoverTrigger, PopoverPortal, PopoverContent } from 'reka-ui'
import { Check, ChevronDown, Globe2, KeyRound, Menu, Monitor, Moon, Plus, Sparkles, Sun } from '@lucide/vue'
import { asQuery, useUI } from '@/lib/ui'
import { api } from '@/lib/api'
import { languages, type Filters, type Locale } from '@/lib/types'
import { visibleEdition, watchExpiry } from '@/lib/wrapped/season'
import Sheet from './Sheet.vue'

const shell = defineProps<{ active?: 'explore' | 'compare' | 'wrapped' | 'share' | 'manage', title: string, description?: string, prepareLocale?: (code: Locale) => Promise<unknown>, market?: Pick<Filters, 'country' | 'track'>, localePending?: boolean }>()
const { props, locale, path, action, page, t } = useUI({
    explore: ['Explore', 'Verkennen', 'Explorer', 'Erkunden'],
    compare: ['Compare', 'Vergelijken', 'Comparer', 'Vergleichen'],
    manage: ['My entries', 'Mijn bijdragen', 'Mes contributions', 'Meine Einträge'],
    share: ['Share your salary', 'Deel je loon', 'Partager mon salaire', 'Gehalt teilen'],
    short: ['Share', 'Delen', 'Partager', 'Teilen'],
    donate: ['Donate', 'Steunen', 'Soutenir', 'Spenden'],
    feedback: ['Feedback', 'Feedback', 'Votre avis', 'Feedback'],
    method: ['How it works', 'Hoe het werkt', 'Comment ça marche', 'So funktioniert’s'],
    skip: ['Skip to content', 'Naar de inhoud', 'Aller au contenu', 'Zum Inhalt'],
    settings: ['Language & appearance', 'Taal en weergave', 'Langue et apparence', 'Sprache und Anzeige'],
    languageError: ['Couldn’t load that language. Your answers are safe. Please retry.', 'Taal niet geladen. Je antwoorden blijven bewaard. Probeer opnieuw.', 'Langue indisponible. Vos réponses sont préservées. Réessayez.', 'Sprache nicht geladen. Deine Antworten bleiben erhalten. Bitte versuche es erneut.'],
    reset: ['Reset preference', 'Voorkeur herstellen', 'Réinitialiser la préférence', 'Einstellung zurücksetzen'],
    menu: ['Menu', 'Menu', 'Menu', 'Menü'],
    footer: ['About WageWatchers', 'Over WageWatchers', 'À propos de WageWatchers', 'Über WageWatchers'],
    auto: ['System', 'Systeem', 'Système', 'System'],
    light: ['Light', 'Licht', 'Clair', 'Hell'],
    dark: ['Dark', 'Donker', 'Sombre', 'Dunkel'],
    demo: ['Preview · Fictional data', 'Voorbeeld · Fictieve data', 'Aperçu · Données fictives', 'Vorschau · Fiktive Daten'],
    mobileDemo: ['Preview', 'Voorbeeld', 'Aperçu', 'Vorschau'],
    notice: ['Browse fictional examples. Private actions open the separate local app.', 'Bekijk fictieve voorbeelden. Privéacties openen de aparte lokale app.', 'Exemples fictifs. Les actions privées ouvrent l’application locale séparée.', 'Fiktive Beispiele. Private Aktionen öffnen die separate lokale App.'],
    about: ['Compare pay and benefits shared anonymously by people across Europe.', 'Vergelijk lonen en voordelen die mensen in Europa anoniem delen.', 'Comparez les rémunérations partagées anonymement en Europe.', 'Vergleiche anonym geteilte Gehälter und Leistungen in Europa.'],
    local: ['Open local app', 'Lokale app openen', 'Ouvrir l’app locale', 'Lokale App öffnen'],
    saved: ['Preference reset', 'Voorkeur hersteld', 'Préférence réinitialisée', 'Einstellung zurückgesetzt'],
})
const mobile = ref(false)
const settings = ref(false)
const reset = ref(false)
const changing = ref(false)
const languageError = ref(false)
let mounted = true
onBeforeUnmount(() => { mounted = false })
const modes = { light: Sun, dark: Moon, auto: Monitor }
const theme = ref<keyof typeof modes>('auto')
const edition = ref(props.value.edition)
const stale = computed(() => shell.active === 'wrapped' && !edition.value)
// Carry only public market choices. Keep profile filters, private fields and ownership out of navigation.
const marketQuery = computed(() => {
    const market = shell.market
    if (!market || (market.country === 'BE' && market.track === 'employee')) return ''
    return asQuery({country:market.country,track:market.track})
})
const sections = computed(() => [
    ['explore', t.value.explore, path('explore') + marketQuery.value],
    ['compare', t.value.compare, path('compare') + marketQuery.value],
    ...(edition.value ? [['wrapped', 'Wrapped', path('wrapped/' + edition.value) + marketQuery.value]] : []),
])
const resource = computed(() => page.url.split(/[?#]/)[0].replace(/^\/(en|nl|fr|de)\//, '/'))
const canonical = computed(() => props.value.site + '/' + locale.value + resource.value)
function changeTheme(mode: keyof typeof modes) {
    theme.value = mode
    document.documentElement.dataset.appearance = mode
    try {
        if (mode === 'auto') localStorage.removeItem('ww_appearance')
        else localStorage.setItem('ww_appearance', mode)
    } catch { /* Apply the choice for this page only. */ }
}
async function setLocale(code: Locale | null) {
    if (changing.value || shell.localePending) return
    changing.value = true
    languageError.value = false
    const origin = page.url
    try {
        // Inertia keeps the current form, so its work country can be different
        // from the public URL. Load only public dictionaries in the target language.
        if (code && shell.prepareLocale) await shell.prepareLocale(code)
        if (!mounted || page.url !== origin) return
        try { await api(locale.value, 'preferences', 'POST', { locale: code }) }
        catch { /* The direct language URL works independently of preference storage. */ }
        if (!code) { reset.value = true; return }
        if (!mounted || page.url !== origin || (shell.active === 'wrapped' && !visibleEdition(props.value))) return
        settings.value = mobile.value = false
        const url = '/' + code + resource.value + location.search
        await new Promise<void>(resolve => router.visit(url, {
            preserveState: true, preserveScroll: true,
            onSuccess() { document.documentElement.lang = code },
            onFinish() { resolve() },
        }))
    } catch {
        languageError.value = true
    } finally { changing.value = false }
}
function expire() {
    edition.value = null
    router.flushAll()
    if (stale.value) window.location.replace(path('explore'))
}
onMounted(() => {
    const mode = document.documentElement.dataset.appearance
    if (mode === 'light' || mode === 'dark') theme.value = mode
    document.documentElement.lang = locale.value
    watch([() => props.value.edition, () => props.value.editionEndsAt], ([year, end], _, cleanup) => {
        edition.value = visibleEdition(props.value)
        if (stale.value || (year && !edition.value)) expire()
        else if (edition.value && end != null) cleanup(watchExpiry(end, expire))
    }, { immediate: true })
})
</script>

<template>
    <Head v-if="!stale" :title>
        <meta name="description" :content="description || t.about" />
        <link rel="canonical" :href="canonical" />
        <link v-for="(_, code) in languages" :key="code" rel="alternate" :hreflang="code" :href="props.site + '/' + code + resource" />
        <link rel="alternate" hreflang="x-default" :href="props.site + resource" />
        <meta property="og:title" :content="title + ' · WageWatchers'" />
        <meta property="og:description" :content="description || t.about" />
        <meta property="og:url" :content="canonical" />
        <meta property="og:type" content="website" />
        <meta property="og:site_name" content="WageWatchers" />
        <meta v-if="active === 'wrapped'" property="og:image" :content="canonical + '/card.png'" />
        <meta v-if="active === 'wrapped'" property="og:image:type" content="image/png" />
        <meta v-if="active === 'wrapped'" property="og:image:width" content="1200" />
        <meta v-if="active === 'wrapped'" property="og:image:height" content="630" />
        <meta v-if="active === 'wrapped'" property="og:image:alt" :content="title" />
        <meta v-if="active === 'wrapped'" name="twitter:card" content="summary_large_image" />
    </Head>
    <a v-if="!stale" class="skip" href="#content">{{ t.skip }}</a>
    <div v-if="!stale" class="app-shell">
        <header class="topbar">
            <div class="wrap bar">
                <Link class="brand" :href="path('explore') + marketQuery" aria-label="WageWatchers"><img alt="" src="/prism.webp" width="49" height="36" /><span>WageWatchers</span></Link>
                <nav class="tabs" :aria-label="t.menu">
                    <Link v-for="[key, text, url] in sections" :key :href="url" :aria-current="active === key ? 'page' : undefined">
                        {{ text }} <Sparkles v-if="key === 'wrapped'" :size="16" />
                    </Link>
                </nav>
                <div class="nav-actions">
                    <PopoverRoot v-model:open="settings">
                        <PopoverTrigger class="language" :disabled="localePending || changing" :aria-label="locale.toUpperCase() + ' · ' + t.settings">
                            <Globe2 :size="18" /><span>{{ locale.toUpperCase() }}</span><ChevronDown :size="14" />
                        </PopoverTrigger>
                        <PopoverPortal>
                            <PopoverContent class="flyout preferences" :aria-busy="changing" align="end" :side-offset="12" :collision-padding="12" :aria-label="t.settings">
                                <p class="flyout-label">{{ t.settings }}</p>
                                <p v-if="languageError" role="alert" class="field-error p-2">{{ t.languageError }}</p>
                                <a v-for="(name, code) in languages" :key="code" :href="'/' + code + resource" :lang="code" :aria-current="locale === code ? 'true' : undefined" @click.prevent="setLocale(code)">
                                    {{ name }}<Check v-if="locale === code" :size="16" />
                                </a>
                                <div class="modes">
                                    <button v-for="(icon, k) in modes" :key="k" :aria-pressed="theme === k" @click="changeTheme(k)"><component :is="icon" :size="17" />{{ t[k] }}</button>
                                </div>
                                <button class="reset" :disabled="reset" @click="setLocale(null)">{{ reset ? t.saved : t.reset }}</button>
                            </PopoverContent>
                        </PopoverPortal>
                    </PopoverRoot>
                    <a class="owner" :aria-label="t.manage" :href="action('manage')"><KeyRound :size="17" /><span>{{ t.manage }}</span></a>
                    <a class="btn primary" :href="action('share') + marketQuery"><Plus :size="18" /><span class="long-share">{{ t.share }}</span><span class="short-share">{{ t.short }}</span></a>
                    <button type="button" class="mobile-menu" :aria-label="t.menu" aria-haspopup="dialog" @click="mobile = true"><Menu :size="23" /></button>
                </div>
            </div>
        </header>
        <div v-if="props.preview" class="demo-strip" role="region" :aria-label="t.demo">
            <div class="wrap">
                <strong>{{ t.demo }}</strong>
                <span>{{ t.notice }}</span>
                <a :href="action('explore') + marketQuery">{{ t.local }} ↗</a>
            </div>
        </div>
        <main id="content" tabindex="-1" :inert="changing && !!prepareLocale" :aria-busy="changing || undefined"><slot /></main>
        <footer class="footer">
            <div class="wrap">
                <Link :href="path('explore') + marketQuery" class="footword"><img src="/prism.webp" width="32" height="24" alt="" />WageWatchers</Link>
                <nav :aria-label="t.footer">
                    <Link :href="path('method')">{{ t.method }}</Link>
                    <a :href="action('manage')">{{ t.manage }}</a>
                    <a :href="action('feedback')">{{ t.feedback }}</a>
                    <Link :href="path('donate')">{{ t.donate }}</Link>
                </nav>
            </div>
        </footer>
    </div>
    <Sheet v-if="!stale" v-model:open="mobile" :title="t.menu">
        <nav class="mobile-nav">
            <a v-for="[key,text,url] in sections" :key :href="url">{{ text }}</a>
            <a :href="action('manage')">{{ t.manage }}</a>
            <a :href="action('share') + marketQuery">{{ t.share }}</a>
            <a :href="path('method')">{{ t.method }}</a>
            <a :href="path('donate')">{{ t.donate }}</a>
            <a :href="action('feedback')">{{ t.feedback }}</a>
        </nav>
    </Sheet>
</template>
