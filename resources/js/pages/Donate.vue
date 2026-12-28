<script setup lang="ts">
import { ref } from 'vue'
import { ArrowUpRight, Check, ChevronDown, Coffee, Copy, CreditCard, GitFork, Heart, Wallet } from '@lucide/vue'
import PrismShell from '@/components/PrismShell.vue'
import { useUI } from '@/lib/ui'

const { t } = useUI({
    title: ['Support WageWatchers', 'Steun WageWatchers', 'Soutenir WageWatchers', 'WageWatchers unterstützen'],
    heading: ['Help keep it free.', 'Help het gratis te houden.', 'Pour que ce service reste gratuit.', 'Hilf, dass es kostenlos bleibt.'],
    note: ['WageWatchers is a community project. I cover the hosting costs myself. If this helped you understand your pay, you can chip in here.', 'WageWatchers is een gemeenschapsproject. Ik betaal de hosting zelf. Heeft de site je geholpen je loon beter te begrijpen? Dan kun je hier bijdragen.', 'WageWatchers est un projet communautaire. Je paie moi-même l’hébergement. Si ce site vous a aidé à comprendre votre salaire, vous pouvez contribuer ici.', 'WageWatchers ist ein Gemeinschaftsprojekt. Ich bezahle das Hosting selbst. Wenn dir die Seite geholfen hat, dein Gehalt einzuordnen, kannst du dich hier beteiligen.'],
    link: ['Choose a service', 'Kies een dienst', 'Choisissez un service', 'Dienst wählen'],
    payment: ['Opens the provider’s site. Your pay and entries stay here.', 'Opent de website van de aanbieder. Je loon en bijdragen blijven hier.', 'Ouvre le site du prestataire. Vos données de salaire restent ici.', 'Öffnet die Website des Anbieters. Deine Gehaltsdaten bleiben hier.'],
    crypto: ['Wallet addresses', 'Walletadressen', 'Adresses de portefeuille', 'Wallet-Adressen'],
    copy: ['Copy address', 'Kopieer adres', 'Copier l’adresse', 'Adresse kopieren'],
    copied: ['Copied', 'Gekopieerd', 'Copié', 'Kopiert'],
    manual: ['Select and copy the address manually.', 'Selecteer en kopieer het adres.', 'Sélectionnez et copiez l’adresse.', 'Adresse auswählen und kopieren.'],
    verify: ['Check both the network and full address before sending.', 'Controleer het netwerk en het volledige adres voor je verzendt.', 'Vérifiez le réseau et l’adresse complète avant l’envoi.', 'Netzwerk und vollständige Adresse vor dem Senden prüfen.'],
    thanks: ['Thank you for sharing, comparing and keeping this project running.', 'Bedankt om te delen, te vergelijken en dit project te steunen.', 'Merci de partager, de comparer et de faire vivre ce projet.', 'Danke fürs Teilen, Vergleichen und Unterstützen dieses Projekts.'],
})
const services = [
    { name:'Buy Me a Coffee', link:'https://buymeacoffee.com/laytonberth', icon:Coffee },
    { name:'PayPal', link:'https://paypal.me/berthje', icon:CreditCard },
    { name:'Ko-fi', link:'https://ko-fi.com/berthje', icon:Heart },
    { name:'GitHub Sponsors', link:'https://github.com/sponsors/berthje', icon:GitFork },
] as const
const wallets = {
    Ethereum: '0xA7D90734fB2B0aa3769DbCa79d496ec1939cd272',
    Bitcoin: 'bc1q0w2prmyzzfed985pwausvuktaya5gq0f88cevh',
    Solana: '64Vp7Qr3ibBRznvWAvgxkVstipSouYwRwxEQs8GcZrg9',
}
const status = ref('')
const error = ref('')
async function copy(name: keyof typeof wallets) {
    status.value = ''
    error.value = ''
    try {
        await navigator.clipboard.writeText(wallets[name])
        status.value = name
    } catch { error.value = t.value.manual }
}
</script>
<template>
    <PrismShell :title="t.title" :description="t.note">
        <header class="support">
            <div class="wrap support-lead">
                <div>
                    <p class="overline">{{ t.title }}</p>
                    <h1>{{ t.heading }}</h1>
                    <p class="about">{{ t.note }}</p>
                </div>
                <div class="art"><img src="/support.webp" width="600" height="546" alt="" /></div>
            </div>
        </header>
        <div class="wrap support-body">
            <h2>{{ t.link }}</h2>
            <p class="sub mt-2">{{ t.payment }}</p>
            <div class="services">
                <a v-for="({ name, icon, link },i) of services" :key="name" :href="link" target="_blank" rel="noopener noreferrer" :class="'v'+i">
                    <span><component :is="icon" :size="21" /></span>
                    {{ name }}<ArrowUpRight :size="18" />
                </a>
            </div>
            <details>
                <summary><Wallet :size="20" />{{ t.crypto }}<ChevronDown :size="18" /></summary>
                <p class="sub pt-2 pb-4">{{ t.verify }}</p>
                <section v-for="(addr, name) in wallets" :key="name">
                    <div class="between">
                        <h3>{{ name }}</h3>
                        <button class="text-action" type="button" @click="copy(name)">
                            <component :is="status === name ? Check : Copy" />
                            {{ status === name ? t.copied : t.copy }}
                        </button>
                    </div>
                    <code>{{ addr }}</code>
                </section>
                <p v-if="error" class="field-error" role="alert">{{ error }}</p>
            </details>
            <p class="sub thanks">{{ t.thanks }}</p>
        </div>
    </PrismShell>
</template>
<style scoped>
.support { background: var(--air); border-bottom: 1px solid var(--edge); }
.support-lead, .support-body { max-width: 930px; }
.support-lead { display: grid; grid-template-columns: minmax(0,1.9fr) 1fr; gap: 48px; align-items: center; padding-block: 56px 58px; }
.support-lead h1 { font-size: clamp(40px,4.2vw,58px); margin-block: 12px 19px; line-height: 1.12; }
.about { font-size: 17px; color: var(--copy); line-height: 1.7; max-width: 54ch; }
.art { width: min(100%,235px); position: relative; justify-self: center; }
.art img { width: 100%; filter: drop-shadow(0 18px 22px #553cf22b); }
.art::after { content: ''; width: 90%; height: 24px; background: radial-gradient(ellipse,#4438cd47,transparent 71%); filter: blur(7px); display: block; margin: 20px auto -18px; }
.support-body { padding-block: 43px 70px; }
.services { display: grid; grid-template-columns: 1fr 1fr; gap: 13px 18px; margin-block: 23px 34px; }
.services a { display: flex; align-items: center; gap: 15px; padding: 18px 22px 18px 18px; border-radius: 20px; font-size: 17px; letter-spacing: -.025em; font-weight: 690; border: 1px solid var(--edge); box-shadow: 0 2px 6px #17173205; }
.services a:hover { color: var(--violet); border-color: var(--active); transform: translateY(-2px); }
.services span { display: grid; place-items: center; width: 43px; height: 43px; border-radius: 15px; color: var(--violet); background: var(--tint); }
.services .v0 span { color: var(--gold); background: light-dark(#fff0db,#432c23); }
.services .v2 span { color: var(--warning); background: light-dark(#ffebf0,#462435); }
.services .v3 span { color: var(--copy); background: var(--wash); }
.services a > svg, summary svg:last-child { margin-left: auto; color: var(--muted); }
details { border-block: 1px solid var(--edge); }
summary { display: flex; align-items: center; gap: 12px; font-weight: 655; font-size: 17px; padding-block: 22px; }
summary::-webkit-details-marker { display:none; }
details[open] summary svg:last-child { transform: rotate(180deg); }
section { padding: 17px 20px; border-radius: 15px; background: var(--wash); margin-bottom: 15px; }
section h3 { font-size: 16px; }
code { display: block; user-select: all; overflow-wrap: anywhere; font-size: 14px; color: var(--copy); padding-block: 6px; }
.thanks { margin-top: 23px; }
@media (max-width: 670px) {
    .support-lead { grid-template-columns: 1fr; gap: 19px; padding-block: 25px 31px; }
    .art { width: 105px; grid-row: 1; justify-self: start; }
    .art::after { margin-top: 0; }
    .support-lead h1 { font-size: 35px; }
    .about { font-size: 15px; }
    .services { grid-template-columns: 1fr; gap: 11px; }
    .services a { padding: 13px; font-size: 16px; }
    .support-body { padding-block: 27px 48px; }
}
</style>
