<script setup lang="ts">
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import { ArrowUpRight, ChartNoAxesColumn, Fingerprint, HeartHandshake, KeyRound, ReceiptText, ScanLine, UsersRound } from '@lucide/vue'
import { useUI } from '@/lib/ui'
import PrismShell from '@/components/PrismShell.vue'

const { t, path, money, action } = useUI({
    title: ['How it works', 'Hoe het werkt', 'Comment ça marche', 'So funktioniert’s'],
    heading: ['What’s behind a salary?', 'Wat zit er achter een loon?', 'Que révèle un salaire ?', 'Was steckt hinter dem Gehalt?'],
    intro: ['See how a payslip becomes a fairer comparison and which details stay private.', 'Zo maken we van een loonfiche een betere vergelijking en houden we details privé.', 'Du bulletin de paie à la comparaison, découvrez ce qui reste privé.', 'Vom Lohnzettel zum Vergleich. Welche Angaben bleiben privat?'],
    sources: ['Where do the figures come from?', 'Waar komen de cijfers vandaan?', 'D’où viennent les chiffres ?', 'Woher stammen die Zahlen?'],
    voluntary: ['People enter their own pay here. Each comparison uses one work country, one work arrangement and one pay measure. Employee pay, invoices, stipends and student wages stay separate. We don’t collect salary posts from social media.', 'Iedereen deelt hier het eigen loon. Elke vergelijking gebruikt één werkland, werkvorm en maatstaf. Loon, facturen, beurzen en studentenloon blijven gescheiden. We halen geen loonberichten van sociale media.', 'Chacun saisit ses propres données ici. Une comparaison porte sur un pays de travail, un régime et un indicateur. Salaires, factures, bourses et jobs étudiants restent séparés. Aucune collecte de salaires sur les réseaux sociaux.', 'Alle geben ihre eigenen Beträge ein. Ein Vergleich bezieht sich auf ein Arbeitsland, eine Beschäftigungsform und eine Vergütungsart. Löhne, Rechnungen, Stipendien und Studentenjobs bleiben getrennt. Wir sammeln keine Gehaltsbeiträge aus sozialen Medien.'],
    population: ['Participation is voluntary. A median describes these contributions and can differ from the wider labour market. We take the latest eligible pay period per history within the last 12 pay months. The public list is rebuilt weekly. Wrapped compares January through November.', 'Deelname is vrijwillig. De mediaan van deze bijdragen kan verschillen van de arbeidsmarkt. Per historiek nemen we de laatste bruikbare periode uit de laatste 12 loonmaanden. De lijst wordt wekelijks vernieuwd. Wrapped vergelijkt januari tot en met november.', 'La participation est volontaire. La médiane peut différer du marché. Par historique, nous retenons la dernière période admissible des 12 derniers mois. La liste est actualisée chaque semaine. Wrapped couvre janvier à novembre.', 'Die Teilnahme ist freiwillig. Der Median kann vom Arbeitsmarkt abweichen. Je Verlauf zählt der letzte geeignete Zeitraum der letzten zwölf Lohnmonate. Die Liste wird wöchentlich aktualisiert. Wrapped vergleicht Januar bis November.'],
    net: ['Which amount counts as net?', 'Wat telt als nettoloon?', 'Quel montant compte comme net ?', 'Was zählt zum Nettolohn?'],
    receipt: ['Use your regular monthly salary after payroll deductions. If you enter the amount paid into your bank, subtract only money included in that very transfer. Leave out separate reimbursements, meal cards, car leases and unused budgets.', 'Neem het gewone maandloon na inhoudingen. Vertrek je van de bankstorting, trek dan alleen geld af dat in diezelfde storting zit. Aparte betalingen, maaltijdkaarten, leases en ongebruikte budgetten blijven erbuiten.', 'Prenez le salaire mensuel après retenues. Pour un virement bancaire, ne déduisez que les suppléments reçus dans ce même virement. Écartez remboursements séparés, cartes-repas, leasing et budgets inutilisés.', 'Verwende den Monatslohn nach Abzügen. Vom Kontoeingang nur die in derselben Überweisung enthaltenen Extras abziehen. Separate Erstattungen, Essenskarten, Leasing und ungenutzte Budgets bleiben außen vor.'],
    example: ['Worked example', 'Rekenvoorbeeld', 'Exemple de calcul', 'Rechenbeispiel'],
    deposit: ['Bank deposit', 'Bankstorting', 'Virement reçu', 'Kontoeingang'],
    expenses: ['Expenses in the deposit', 'Onkosten in de storting', 'Frais inclus dans le virement', 'Enthaltene Erstattung'],
    mobility: ['Mobility in the deposit', 'Mobiliteit in de storting', 'Mobilité incluse dans le virement', 'Enthaltene Mobilität'],
    salary: ['Ordinary net salary', 'Gewoon nettoloon', 'Salaire net ordinaire', 'Regulärer Nettolohn'],
    once: ['Already know your net salary without extras? Enter it directly. Benefits added later won’t be subtracted again. If you’re unsure, leave net pay out.', 'Ken je het nettoloon zonder extra’s? Vul dat direct in. Latere voordelen worden niet opnieuw afgetrokken. Bij twijfel kun je netto overslaan.', 'Vous connaissez le net sans suppléments ? Saisissez-le directement. Les avantages ne seront pas déduits à nouveau. En cas de doute, omettez le net.', 'Nettolohn ohne Extras schon bekannt? Direkt eingeben. Spätere Leistungen werden nicht erneut abgezogen. Bei Unsicherheit Netto auslassen.'],
    pay: ['What is the annual package?', 'Wat is het jaarpakket?', 'Que comprend le total annuel ?', 'Was umfasst das Jahrespaket?'],
    factor: ['Annual base equals 12 monthly, 13 four-week or 52 weekly payments. Hourly base uses weekly hours × 52. Full-time equivalents scale base by full-time hours divided by your hours. Regular net is never scaled to full time.', 'De jaarbasis is 12 maand-, 13 vierweekse of 52 weekbetalingen. Uurloon vermenigvuldigen we met weekuren × 52. Voor voltijds delen we de voltijdse uren door je eigen uren. We schalen gewoon netto nooit op.', 'La base annuelle compte 12 mois, 13 périodes de quatre semaines ou 52 semaines. Taux horaire multiplié par les heures hebdomadaires × 52. La base ETP utilise le ratio heures temps plein / heures prestées. Le net reste réel.', 'Jahresbasis sind 12 Monats-, 13 Vierwochen- oder 52 Wochenzahlungen. Stundenlohn mal Wochenstunden × 52. Die Vollzeitbasis nutzt das Verhältnis Vollzeitstunden zu eigenen Stunden. Der Nettolohn wird nicht hochgerechnet.'],
    price: ['We add known employer-funded extras once, including separate holiday or year-end payments. No preset bonus or tax estimate. Incomplete packages stay out of totals. The mobility switch changes valuation for the same eligible packages. Filtering for a car changes the group.', 'We tellen bekende werkgeversvoordelen één keer mee, zoals apart vakantiegeld of een eindejaarspremie. Geen vaste premie of belastingraming. Onvolledige pakketten tellen niet mee in totalen. De mobiliteitsknop wijzigt de waardering. Filteren op een wagen wijzigt de groep.', 'Les avantages patronaux connus, dont les primes de vacances et de fin d’année distinctes, comptent une fois. Aucune prime ni fiscalité présumée. Les totaux excluent les dossiers incomplets. La mobilité change la valeur à groupe constant. Le filtre voiture change le groupe.', 'Bekannte Arbeitgeberleistungen zählen einmal, inklusive separatem Urlaubs- oder Weihnachtsgeld. Keine Pauschalen oder Steuerschätzungen. Unvollständige Pakete bleiben außen vor. Der Mobilitätsschalter ändert die Bewertung derselben Gruppe. Der Autovergleich ändert die Gruppe.'],
    groups: ['How should I read the list?', 'Hoe lees ik de lijst?', 'Comment lire la liste ?', 'Wie lese ich die Liste?'],
    bands: ['Each row represents similar submissions. P50 is the median. P25 to P75 covers the middle half. Chart bars illustrate a smooth profile through rounded percentiles. Benefit percentages use only people who answered that question.', 'Elke rij toont vergelijkbare bijdragen. P50 is de mediaan. P25 tot P75 omvat de middelste helft. Balkjes tonen een geschat profiel door afgeronde percentielen. Voordelen tellen alleen wie antwoordde.', 'Chaque ligne regroupe des contributions similaires. P50 est la médiane. P25 à P75 couvre la moitié centrale. Les barres illustrent un profil estimé à partir de percentiles arrondis. Les avantages ne comptent que les réponses connues.', 'Jede Zeile fasst ähnliche Einträge zusammen. P50 ist der Median. P25 bis P75 zeigt die mittlere Hälfte. Die Balken illustrieren ein geglättetes Profil gerundeter Perzentile. Bei Leistungen zählen nur bekannte Antworten.'],
    thresholds: ['At least 10 eligible histories are needed for a broad median, 20 for named roles and quartiles, and 50 for outer deciles or city markers. Groups can remain hidden if pay is concentrated or overlapping filters might reveal a small difference. Blank means unavailable.', 'Minstens 10 bruikbare historieken voor een brede mediaan, 20 voor specifieke functies en kwartielen en 50 voor decielen of steden. Bij weinig spreiding of riskante overlap blijft de groep verborgen. Leeg betekent niet beschikbaar.', 'Au moins 10 historiques pour une médiane générale, 20 pour un métier ou les quartiles, 50 pour les déciles ou villes. Une faible dispersion ou des recoupements risqués peuvent bloquer la publication. Un blanc signifie indisponible.', 'Mindestens 10 Verläufe für einen breiten Median, 20 für Berufe und Quartile, 50 für Dezile oder Städte. Geringe Streuung oder riskante Überschneidungen können die Anzeige verhindern. Leer bedeutet nicht verfügbar.'],
    integrity: ['Why are some values excluded?', 'Waarom vallen bedragen weg?', 'Pourquoi certains montants sont-ils écartés ?', 'Warum werden Werte ausgelassen?'],
    outlier: ['We compare each amount with at least 30 other histories, starting with the same role and experience, then broader job families. An unusually distant value is kept and left out of the default calculation. You can include statistical outliers when both groups are safe to publish.', 'We vergelijken met minstens 30 andere historieken, eerst dezelfde functie en ervaring, dan bredere functiegroepen. Een uitzonderlijk bedrag blijft bewaard, buiten de standaardberekening. Je kunt uitschieters meenemen wanneer beide groepen veilig zijn.', 'Chaque montant est comparé à 30 autres historiques au moins, du métier et de l’expérience à la famille professionnelle. Les montants atypiques sont conservés hors calcul par défaut. Vous pouvez les inclure si les deux groupes sont publiables.', 'Vergleich mit mindestens 30 anderen Verläufen, zuerst gleicher Beruf und Erfahrung, dann Berufsfamilie. Auffällige Werte bleiben gespeichert, aber außerhalb der Standardberechnung. Du kannst sie bei sicheren Gruppen einschließen.'],
    mad: ['We use the median absolute deviation of log pay with a modified score above 3.5 in magnitude. If the spread is too small we try the outer interquartile fences. With too little evidence we make no judgment.', 'We gebruiken de mediane absolute afwijking van logloon met een absolute aangepaste score boven 3,5. Bij weinig spreiding testen we de buitenste kwartielgrenzen. Bij te weinig gegevens volgt geen oordeel.', 'Écart absolu médian du logarithme, score modifié supérieur à 3,5 en valeur absolue. Si la dispersion est trop faible, essai des bornes interquartiles externes. Sans données suffisantes, aucun jugement.', 'Median der absoluten Abweichungen des logarithmierten Betrags, modifizierter Wert über 3,5 im Betrag. Bei geringer Streuung prüfen wir die äußeren Quartilsgrenzen. Bei zu wenig Daten bleibt die Bewertung offen.'],
    privacy: ['What stays private?', 'Wat blijft privé?', 'Que gardons-nous privé ?', 'Was bleibt privat?'],
    privateCopy: ['The public list never shows an individual entry. Your employer name, precise job wording and notes are optional private fields. Avoid identifying details. Copying a post to a social account may link you to your figures. Nothing is posted on your behalf.', 'De openbare lijst toont nooit één bijdrage. Je werkgever, precieze titel en notities zijn privé. Laat herkenbare details weg. Als je een bericht post, kunnen mensen je gegevens aan jou koppelen. We posten niets voor jou.', 'La liste ne montre jamais de fiche individuelle. Employeur, intitulé précis et notes restent privés. Évitez les détails identifiants. Publier sur un réseau peut vous relier aux chiffres. Nous ne publions rien à votre place.', 'Die Liste zeigt keine Einzelbeiträge. Arbeitgebername, genaue Berufsbezeichnung und Notizen bleiben privat. Vermeide identifizierende Details. Ein Beitrag in sozialen Medien kann dich mit Zahlen verknüpfen. Wir posten nichts für dich.'],
    retention: ['Comparing alone creates no entry. Optional encrypted drafts expire after 24 hours. Submitted periods stay until you delete them. Earlier versions of a corrected period expire after 30 days. Feedback contact details are optional and expire after 90 days. We use short-lived, coarse network signals to limit spam.', 'Vergelijken maakt geen bijdrage aan. Versleutelde concepten vervallen na 24 uur. Inzendingen blijven tot je ze wist. Oude versies na correctie vervallen na 30 dagen. Vrijwillige contactgegevens bij feedback vervallen na 90 dagen. Tijdelijke grove netwerksignalen beperken spam.', 'Comparer ne crée aucune fiche. Les brouillons chiffrés expirent après 24 h. Les périodes restent jusqu’à suppression. Les anciennes versions corrigées expirent après 30 jours et les coordonnées facultatives des retours après 90 jours. Des signaux réseau temporaires limitent le spam.', 'Vergleichen speichert keinen Eintrag. Verschlüsselte Entwürfe verfallen nach 24 Stunden. Zeiträume bleiben bis zur Löschung. Korrigierte Vorversionen verfallen nach 30 Tagen, freiwillige Kontaktdaten zu Feedback nach 90 Tagen. Kurzlebige grobe Netzwerksignale begrenzen Spam.'],
    key: ['How can I edit from another device?', 'Hoe wijzig ik op een ander toestel?', 'Comment modifier depuis un autre appareil ?', 'Wie ändere ich Daten auf einem anderen Gerät?'],
    restore: ['Save the private key shown after submission. Anyone with it can control the whole history. Open My entries on another device and paste the key, or pair both browsers by confirming a short phrase. Remembering a device for 90 days is optional. Lock shared devices after use.', 'Bewaar je sleutel na het delen. Wie hem heeft, beheert je hele historiek. Plak hem op een ander toestel bij Mijn bijdragen of koppel browsers via een korte zin. Een toestel 90 dagen onthouden is optioneel. Vergrendel gedeelde toestellen na gebruik.', 'Gardez la clé après envoi. Elle donne le contrôle de tout l’historique. Collez-la dans Mes contributions ou associez les navigateurs en confirmant une phrase. Mémorisation facultative de 90 jours. Verrouillez les appareils partagés.', 'Bewahre den Schlüssel nach dem Senden auf. Damit lässt sich der gesamte Verlauf verwalten. Nutze Meine Einträge auf einem anderen Gerät oder kopple beide Browser per Bestätigung. Geräte können 90 Tage gespeichert werden. Gemeinsame Geräte danach sperren.'],
    lost: ['Lost access? Send a privacy request without keys, ID documents or payslips. We can review a deletion request but cannot reconstruct a lost key from personal details.', 'Toegang kwijt? Dien een privacyverzoek in zonder sleutels, identiteitsdocumenten of loonfiches. We bekijken verwijderverzoeken, maar herstellen geen sleutel via persoonlijke details.', 'Accès perdu ? Envoyez une demande sans clé, pièce d’identité ni fiche de paie. Nous pouvons examiner une suppression mais pas reconstituer une clé perdue.', 'Zugriff verloren? Datenschutzanfrage ohne Schlüssel, Ausweis oder Lohnzettel senden. Wir prüfen Löschanfragen. Verlorene Schlüssel können nicht aus persönlichen Angaben rekonstruiert werden.'],
    request: ['Send feedback or a privacy request', 'Feedback of privacyverzoek', 'Avis ou demande de confidentialité', 'Feedback oder Datenschutzanfrage'],
    manage: ['My entries', 'Mijn bijdragen', 'Mes contributions', 'Meine Einträge'],
})
const chapters = computed(() => [
    { key:'community', name:t.value.sources, icon:HeartHandshake, body:[t.value.voluntary,t.value.population] },
    { key:'net', name:t.value.net, icon:ReceiptText, body:[t.value.receipt] },
    { key:'annual', name:t.value.pay, icon:ScanLine, body:[t.value.factor,t.value.price] },
    { key:'percentiles', name:t.value.groups, icon:ChartNoAxesColumn, body:[t.value.bands,t.value.thresholds] },
    { key:'integrity', name:t.value.integrity, icon:UsersRound, body:[t.value.outlier,t.value.mad] },
    { key:'privacy', name:t.value.privacy, icon:Fingerprint, body:[t.value.privateCopy,t.value.retention] },
    { key:'ownership', name:t.value.key, icon:KeyRound, body:[t.value.restore,t.value.lost] },
])
</script>
<template>
    <PrismShell :title="t.title" :description="t.intro">
        <header class="method-lead"><div class="wrap">
            <p class="overline">{{ t.title }}</p>
            <h1 class="mt-4">{{ t.heading }}</h1>
            <p>{{ t.intro }}</p>
        </div></header>
        <div class="wrap chapters">
            <nav><a v-for="chapter in chapters" :key="chapter.key" :href="'#'+chapter.key">
                <component :is="chapter.icon" :size="17" />{{ chapter.name }}
            </a></nav>
            <article>
                <section v-for="c in chapters" :id="c.key" :key="c.key">
                    <h2>{{ c.name }}</h2>
                    <p v-for="line in c.body" :key="line">{{ line }}</p>
                    <template v-if="c.key === 'net'">
                        <figure>
                            <figcaption>{{ t.example }}</figcaption>
                            <dl>
                                <div v-for="[name, amount] of [[t.deposit,3100],[t.expenses,-100],[t.mobility,-300],[t.salary,2700]]" :key="name" class="between">
                                    <dt>{{ name }}</dt><dd class="num">{{ money(amount) }}</dd>
                                </div>
                            </dl>
                        </figure>
                        <p>{{ t.once }}</p>
                    </template>
                    <a v-if="c.key === 'privacy'" class="text-action" :href="action('feedback')">{{ t.request }}<ArrowUpRight /></a>
                    <a v-if="c.key === 'ownership'" class="text-action" :href="action('manage')">{{ t.manage }}<ArrowUpRight /></a>
                </section>
            </article>
        </div>
    </PrismShell>
</template>
<style scoped>
.wrap { max-width: 1032px; }
.method-lead { background: var(--air); padding-block: 57px 53px; border-bottom: 1px solid var(--edge); }
.method-lead p:last-child { color: var(--copy); font-size: 17px; margin-top: 15px; }
.chapters { display: grid; grid-template-columns: minmax(205px,.47fr) 1fr; gap: min(7vw,80px); padding-block: 48px 80px; align-items: start; }
nav { display: grid; gap: 5px; position: sticky; top: 28px; }
nav a { display: flex; padding: 10px 12px; gap: 12px; font-size: 14px; align-items: start; border-radius: 12px; line-height: 1.5; color: var(--copy); font-weight: 625; }
nav svg { color: var(--violet); margin-top: 3px; }
nav a:hover { background: var(--tint); color: var(--violet); }
section { scroll-margin-top: 28px; }
section + section { padding-top: 32px; border-top: 1px solid var(--edge); margin-top: 34px; }
section:target h2 { color: var(--violet); }
article p { margin-block: 13px; font-size: 16px; line-height: 1.8; color: var(--copy); font-weight: 510; }
figure { margin-block: 24px; padding: 22px 26px; border: 1px solid var(--edge); border-radius: 20px; background: var(--air); }
figcaption { font-size: 16px; font-weight: 700; margin-bottom: 13px; }
dl > div { padding: 6px 0; font-size: 15px; }
dd { font-weight: 675; }
dl > div:last-child { border-top: 1px dashed var(--line); margin-top: 9px; padding-top: 13px; font-weight: 710; color: var(--green); }
@media (max-width: 760px) {
    .chapters { grid-template-columns: minmax(0,1fr); gap: 29px; padding-top: 20px; }
    nav { position: static; gap: 2px; }
    nav a { padding: 8px 0; }
    article p { font-size: 15px; }
    figure { padding: 17px; }
    dl > div { font-size: 14px; }
    .method-lead { padding-block: 34px; }
}
</style>
