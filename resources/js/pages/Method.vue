<script setup lang="ts">
import { computed } from 'vue'
import flagLicense from '../../flags/LICENSE.txt?raw'
import { ArrowUpRight, BookOpen, ChartNoAxesColumn, Fingerprint, HeartHandshake, KeyRound, ReceiptText, ScanLine, UsersRound } from '@lucide/vue'
import { useUI } from '@/lib/ui'
import PrismShell from '@/components/PrismShell.vue'

const { t, money, action } = useUI({
    title: ['How it works', 'Hoe het werkt', 'Comment ça marche', 'So funktioniert’s'],
    heading: ['What’s behind a salary?', 'Wat zit er achter een loon?', 'Que révèle un salaire ?', 'Was steckt hinter dem Gehalt?'],
    intro: ['See how a payslip becomes a fairer comparison and which details stay private.', 'Zo maken we van een loonfiche een betere vergelijking en houden we details privé.', 'Du bulletin de paie à la comparaison, découvrez ce qui reste privé.', 'Vom Lohnzettel zum Vergleich. Welche Angaben bleiben privat?'],
    sources: ['Where do the figures come from?', 'Waar komen de cijfers vandaan?', 'D’où viennent les chiffres ?', 'Woher stammen die Zahlen?'],
    voluntary: ['People enter their own pay here. Each comparison uses one work country, one work arrangement and one pay measure. Employee pay, invoices, stipends and student wages stay separate. We don’t collect salary posts from social media.', 'Iedereen deelt hier het eigen loon. Elke vergelijking gebruikt één werkland, werkvorm en maatstaf. Loon, facturen, beurzen en studentenloon blijven gescheiden. We halen geen loonberichten van sociale media.', 'Chacun saisit ses propres données ici. Une comparaison porte sur un pays de travail, un régime et un indicateur. Salaires, factures, bourses et jobs étudiants restent séparés. Aucune collecte de salaires sur les réseaux sociaux.', 'Alle geben ihre eigenen Beträge ein. Ein Vergleich bezieht sich auf ein Arbeitsland, eine Beschäftigungsform und eine Vergütungsart. Löhne, Rechnungen, Stipendien und Studentenjobs bleiben getrennt. Wir sammeln keine Gehaltsbeiträge aus sozialen Medien.'],
    population: [
        'People choose to share, so these medians can differ from the wider market. Each salary history counts once, using its latest eligible pay month within the last 24 months. We use the submission month when no pay month was supplied. The list updates weekly.',
        'Deelname is vrijwillig. De mediaan kan dus afwijken van de arbeidsmarkt. Elke historiek telt één keer, met de recentste bruikbare loonmaand van de voorbije 24 maanden. Bij een onbekende loonmaand gebruiken we de maand van inzending. De lijst wordt wekelijks vernieuwd.',
        'La participation est volontaire. La médiane peut donc différer du marché. Chaque historique compte une fois, pour le dernier mois de paie admissible sur 24 mois. À défaut, nous utilisons le mois de saisie. La liste est actualisée chaque semaine.',
        'Die Teilnahme ist freiwillig. Der Median kann daher vom Arbeitsmarkt abweichen. Je Verlauf zählt der letzte geeignete Lohnmonat der letzten 24 Monate. Fehlt der Lohnmonat, zählt der Monat der Eingabe. Die Liste wird wöchentlich aktualisiert.',
    ],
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
    shares: [
        'Shares count at the value you received when they vested, after your contribution. For options, we use the gain at exercise. Future awards, expense repayments and later changes in share price stay out of the annual package.',
        'Voor aandelen telt de waarde bij verwerving na je eigen bijdrage. Voor opties telt de winst bij uitoefening. Toekomstige toekenningen, onkosten en latere koerswijzigingen tellen niet mee.',
        'Les actions comptent à leur valeur lors de l’acquisition, déduction faite de votre apport. Pour les options, nous utilisons le gain à la levée. Les attributions futures, frais et variations de cours ultérieures sont exclus.',
        'Aktien zählen mit ihrem Wert bei Übertragung abzüglich deines Eigenanteils. Bei Optionen zählt der Gewinn bei Ausübung. Künftige Zusagen, Auslagenerstattungen und spätere Kursänderungen bleiben außen vor.',
    ],
    groups: ['How should I read the list?', 'Hoe lees ik de lijst?', 'Comment lire la liste ?', 'Wie lese ich die Liste?'],
    bands: ['Each row represents similar submissions. P50 is the median. P25 to P75 covers the middle half. Chart bars illustrate a smooth profile through rounded percentiles. Benefit percentages use only people who answered that question.', 'Elke rij toont vergelijkbare bijdragen. P50 is de mediaan. P25 tot P75 omvat de middelste helft. Balkjes tonen een geschat profiel door afgeronde percentielen. Voordelen tellen alleen wie antwoordde.', 'Chaque ligne regroupe des contributions similaires. P50 est la médiane. P25 à P75 couvre la moitié centrale. Les barres illustrent un profil estimé à partir de percentiles arrondis. Les avantages ne comptent que les réponses connues.', 'Jede Zeile fasst ähnliche Einträge zusammen. P50 ist der Median. P25 bis P75 zeigt die mittlere Hälfte. Die Balken illustrieren ein geglättetes Profil gerundeter Perzentile. Bei Leistungen zählen nur bekannte Antworten.'],
    thresholds: ['At least 10 eligible histories are needed for a broad median, 20 for named roles and quartiles, and 50 for outer deciles or city markers. Groups can remain hidden if pay is concentrated or overlapping filters might reveal a small difference. Blank means unavailable.', 'Minstens 10 bruikbare historieken voor een brede mediaan, 20 voor specifieke functies en kwartielen en 50 voor decielen of steden. Bij weinig spreiding of riskante overlap blijft de groep verborgen. Leeg betekent niet beschikbaar.', 'Au moins 10 historiques pour une médiane générale, 20 pour un métier ou les quartiles, 50 pour les déciles ou villes. Une faible dispersion ou des recoupements risqués peuvent bloquer la publication. Un blanc signifie indisponible.', 'Mindestens 10 Verläufe für einen breiten Median, 20 für Berufe und Quartile, 50 für Dezile oder Städte. Geringe Streuung oder riskante Überschneidungen können die Anzeige verhindern. Leer bedeutet nicht verfügbar.'],
    smaller: [
        'A breakdown can cover fewer people than the headline. We only include groups that are safe to show together. Exact ages and years of experience use precise answers. A range includes both precise and ranged answers. If you select a degree and a subject, both must match the same qualification.',
        'Een uitsplitsing kan minder mensen omvatten dan het totaal. We tonen alleen groepen die veilig samen kunnen verschijnen. Exacte leeftijden en ervaringsjaren gebruiken precieze antwoorden. Een groep bevat ook antwoorden in schijven. Niveau en richting moeten bij hetzelfde diploma horen.',
        'Une ventilation peut couvrir moins de personnes que le total. Seuls les groupes publiables ensemble sont inclus. Un âge ou une expérience précise exige une réponse exacte. Une tranche inclut aussi les réponses par tranche. Niveau et domaine doivent relever du même diplôme.',
        'Teilauswertungen können weniger Personen abdecken als der Gesamtwert. Wir zeigen nur Gruppen, die zusammen veröffentlicht werden können. Für ein genaues Alter oder Berufsjahr nutzen wir präzise Angaben. Bei Spannen zählen beide Antwortformen. Stufe und Fach müssen zum selben Abschluss gehören.',
    ],
    integrity: ['Why are some values excluded?', 'Waarom vallen bedragen weg?', 'Pourquoi certains montants sont-ils écartés ?', 'Warum werden Werte ausgelassen?'],
    outlier: ['We compare each amount with at least 30 other histories, starting with the same role and experience, then broader job families. An unusually distant value is kept and left out of the default calculation. You can include statistical outliers when both groups are safe to publish.', 'We vergelijken met minstens 30 andere historieken, eerst dezelfde functie en ervaring, dan bredere functiegroepen. Een uitzonderlijk bedrag blijft bewaard, buiten de standaardberekening. Je kunt uitschieters meenemen wanneer beide groepen veilig zijn.', 'Chaque montant est comparé à 30 autres historiques au moins, du métier et de l’expérience à la famille professionnelle. Les montants atypiques sont conservés hors calcul par défaut. Vous pouvez les inclure si les deux groupes sont publiables.', 'Vergleich mit mindestens 30 anderen Verläufen, zuerst gleicher Beruf und Erfahrung, dann Berufsfamilie. Auffällige Werte bleiben gespeichert, aber außerhalb der Standardberechnung. Du kannst sie bei sicheren Gruppen einschließen.'],
    mad: ['We use the median absolute deviation of log pay with a modified score above 3.5 in magnitude. If the spread is too small we try the outer interquartile fences. With too little evidence we make no judgment.', 'We gebruiken de mediane absolute afwijking van logloon met een absolute aangepaste score boven 3,5. Bij weinig spreiding testen we de buitenste kwartielgrenzen. Bij te weinig gegevens volgt geen oordeel.', 'Écart absolu médian du logarithme, score modifié supérieur à 3,5 en valeur absolue. Si la dispersion est trop faible, essai des bornes interquartiles externes. Sans données suffisantes, aucun jugement.', 'Median der absoluten Abweichungen des logarithmierten Betrags, modifizierter Wert über 3,5 im Betrag. Bei geringer Streuung prüfen wir die äußeren Quartilsgrenzen. Bei zu wenig Daten bleibt die Bewertung offen.'],
    privacy: ['What stays private?', 'Wat blijft privé?', 'Que gardons-nous privé ?', 'Was bleibt privat?'],
    privateCopy: [
        'Submitting a salary adds it to anonymous group comparisons. An individual post requires a separate preview and your explicit permission. Your employer’s name, custom title, age, city, private notes and edit key never appear in a post.',
        'Je bijdrage telt mee voor anonieme groepsvergelijkingen. Een individueel bericht vereist een apart voorbeeld en je uitdrukkelijke toestemming. Je werkgever, eigen functietitel, leeftijd, stad, notities en beheersleutel komen nooit in een bericht.',
        'Votre contribution sert aux comparaisons anonymes par groupe. Un message individuel exige un aperçu séparé et votre accord explicite. Le nom de votre employeur, l’intitulé libre, votre âge, votre ville, vos notes privées et la clé restent privés.',
        'Dein Gehalt fließt in anonyme Gruppenvergleiche ein. Ein Einzelbeitrag erfordert eine eigene Vorschau und deine ausdrückliche Zustimmung. Arbeitgebername, frei eingegebene Berufsbezeichnung, Alter, Stadt, Notizen und Schlüssel bleiben privat.',
    ],
    optIn: [
        'A public post shows rounded pay and selected benefits. Someone who knows you might still recognise your package. Anyone can copy it. Withdraw it in My entries. Editing your salary or adding a new period also removes the post, but cannot recall copies.',
        'Een openbaar bericht toont afgeronde bedragen en geselecteerde voordelen. Iemand die je kent kan je pakket herkennen. Iedereen kan het kopiëren. Trek je bericht in via Mijn bijdragen. Een aanpassing of een nieuwe periode verwijdert het bericht ook. Kopieën kunnen blijven bestaan.',
        'Un message public affiche des montants arrondis et certains avantages. Vos proches peuvent reconnaître votre rémunération. Tout le monde peut en faire une copie. Retirez-le dans Mes contributions. Une modification ou une nouvelle période le retire aussi, sans effacer les copies.',
        'Ein öffentlicher Beitrag zeigt gerundete Beträge und ausgewählte Leistungen. Bekannte könnten dich trotzdem erkennen. Jeder kann eine Kopie anlegen. Du kannst den Beitrag unter Meine Einträge zurückziehen. Bei einer Änderung oder einem neuen Zeitraum verschwindet er ebenfalls. Kopien können bestehen bleiben.',
    ],
    safeRanges: [
        'For a broad comparison, you may see a range instead of one median. We publish it only if the median stays in that range after up to nine changes among the included salaries. The middle 50% is a different measure. It shows where the middle half of all salaries fall.',
        'Bij een brede vergelijking kan je een bereik voor de mediaan zien. We tonen het alleen als de mediaan binnen die grenzen blijft wanneer maximaal negen van de opgenomen lonen wijzigen. De middelste 50% geeft aan waar de middelste helft van alle lonen ligt.',
        'Pour une comparaison large, la médiane peut prendre la forme d’un intervalle. Il doit encore contenir la médiane après modification de neuf salaires inclus au maximum. Les 50 % centraux situent quant à eux la moitié centrale des salaires.',
        'Bei großen Gruppen kann ein Bereich für den Median erscheinen. Wir zeigen ihn nur, wenn der Median auch nach bis zu neun Änderungen an den berücksichtigten Gehältern darin bleibt. Die mittleren 50 % zeigen dagegen die Spanne der mittleren Hälfte aller Gehälter.',
    ],
    profileRanges: [
        'Benefit shares use only people who answered that question. A percentage range requires at least 50 answers even after nine changes, enough yes and no answers and a stable range. Each row describes a group. Its figures can come from different people.',
        'Per voordeel tellen alleen mensen mee die de vraag beantwoordden. Voor een percentagebereik moeten na negen wijzigingen minstens 50 antwoorden, voldoende ja- en nee-antwoorden en hetzelfde bereik overblijven. De cijfers in een groepsprofiel kunnen van verschillende mensen komen.',
        'Pour chaque avantage, seules les réponses renseignées comptent. Une fourchette exige encore au moins 50 réponses après neuf changements, assez de oui et de non et une fourchette stable. Les chiffres d’un groupe peuvent venir de personnes différentes.',
        'Für jede Leistung zählen nur die abgegebenen Antworten. Für eine Prozentspanne müssen nach neun Änderungen mindestens 50 Antworten, genug Ja- und Nein-Stimmen und dieselbe Spanne bleiben. Die Angaben einer Gruppe können von verschiedenen Personen stammen.',
    ],
    working: [
        'Contracted weekly hours and days working from home are separate answers. Full-time status depends on the employer’s standard week. Working from home several days a week does not tell us whether someone is fully remote.',
        'Contracturen per week en thuiswerkdagen zijn aparte antwoorden. De voltijdse werkweek van de werkgever bepaalt of iemand voltijds werkt. Meerdere thuiswerkdagen zeggen op zich niets over volledig thuiswerken.',
        'Les heures au contrat et les jours à domicile sont deux réponses distinctes. Le temps plein dépend de la durée de référence chez l’employeur. Plusieurs jours à domicile ne suffisent pas pour conclure à un télétravail intégral.',
        'Wochenstunden laut Vertrag und Tage im Homeoffice sind eigene Angaben. Die betriebliche Regelarbeitszeit bestimmt den Vollzeitstatus. Aus mehreren Tagen im Homeoffice lässt sich keine vollständige Fernarbeit ableiten.',
    ],
    retention: ['Comparing alone creates no entry. Optional encrypted drafts expire after 24 hours. Submitted periods stay until you delete them. Earlier versions of a corrected period expire after 30 days. Feedback contact details are optional and expire after 90 days. We use short-lived, coarse network signals to limit spam.', 'Vergelijken maakt geen bijdrage aan. Versleutelde concepten vervallen na 24 uur. Inzendingen blijven tot je ze wist. Oude versies na correctie vervallen na 30 dagen. Vrijwillige contactgegevens bij feedback vervallen na 90 dagen. Tijdelijke grove netwerksignalen beperken spam.', 'Comparer ne crée aucune fiche. Les brouillons chiffrés expirent après 24 h. Les périodes restent jusqu’à suppression. Les anciennes versions corrigées expirent après 30 jours et les coordonnées facultatives des retours après 90 jours. Des signaux réseau temporaires limitent le spam.', 'Vergleichen speichert keinen Eintrag. Verschlüsselte Entwürfe verfallen nach 24 Stunden. Zeiträume bleiben bis zur Löschung. Korrigierte Vorversionen verfallen nach 30 Tagen, freiwillige Kontaktdaten zu Feedback nach 90 Tagen. Kurzlebige grobe Netzwerksignale begrenzen Spam.'],
    key: ['How can I edit from another device?', 'Hoe wijzig ik op een ander toestel?', 'Comment modifier depuis un autre appareil ?', 'Wie ändere ich Daten auf einem anderen Gerät?'],
    restore: ['Save the private key shown after submission. Anyone with it can control the whole history. Open My entries on another device and paste the key, or pair both browsers by confirming a short phrase. Remembering a device for 90 days is optional. Lock shared devices after use.', 'Bewaar je sleutel na het delen. Wie hem heeft, beheert je hele historiek. Plak hem op een ander toestel bij Mijn bijdragen of koppel browsers via een korte zin. Een toestel 90 dagen onthouden is optioneel. Vergrendel gedeelde toestellen na gebruik.', 'Gardez la clé après envoi. Elle donne le contrôle de tout l’historique. Collez-la dans Mes contributions ou associez les navigateurs en confirmant une phrase. Mémorisation facultative de 90 jours. Verrouillez les appareils partagés.', 'Bewahre den Schlüssel nach dem Senden auf. Damit lässt sich der gesamte Verlauf verwalten. Nutze Meine Einträge auf einem anderen Gerät oder kopple beide Browser per Bestätigung. Geräte können 90 Tage gespeichert werden. Gemeinsame Geräte danach sperren.'],
    lost: ['Lost access? Send a privacy request without keys, ID documents or payslips. We can review a deletion request but cannot reconstruct a lost key from personal details.', 'Toegang kwijt? Dien een privacyverzoek in zonder sleutels, identiteitsdocumenten of loonfiches. We bekijken verwijderverzoeken, maar herstellen geen sleutel via persoonlijke details.', 'Accès perdu ? Envoyez une demande sans clé, pièce d’identité ni fiche de paie. Nous pouvons examiner une suppression mais pas reconstituer une clé perdue.', 'Zugriff verloren? Datenschutzanfrage ohne Schlüssel, Ausweis oder Lohnzettel senden. Wir prüfen Löschanfragen. Verlorene Schlüssel können nicht aus persönlichen Angaben rekonstruiert werden.'],
    references: ['Job titles and locations', 'Functies en plaatsen', 'Métiers et lieux', 'Berufe und Orte'],
    geography: [
        'We adapt place names, add search terms and use approximate map points. Translations are our own. The map shows areas where people work. It never uses personal coordinates.',
        'We passen plaatsnamen aan, voegen zoektermen toe en gebruiken geschatte kaartpunten. We vertalen zelf. De kaart toont werkgebieden en gebruikt nooit persoonlijke coördinaten.',
        'Nous adaptons les noms, ajoutons des termes de recherche et utilisons des points approximatifs. Les traductions sont libres. La carte montre des zones de travail sans coordonnées personnelles.',
        'Wir passen Ortsnamen an, ergänzen Suchbegriffe und verwenden ungefähre Kartenpunkte. Die Übersetzungen stammen von uns. Die Karte zeigt Arbeitsgebiete ohne persönliche Koordinaten.',
    ],
    adapted: [
        'We group related job titles and adapt the labels for search. Your search runs on this device.',
        'We groeperen verwante functies en passen de namen aan om te zoeken. Je zoekt op dit toestel.',
        'Nous regroupons les métiers proches et adaptons les intitulés. La recherche se fait sur cet appareil.',
        'Wir bündeln verwandte Berufe und passen die Bezeichnungen an. Gesucht wird auf diesem Gerät.',
    ],
    marketLinks: ['Sources for local pay and benefits', 'Bronnen voor lokale lonen en voordelen', 'Sources sur les rémunérations locales', 'Quellen zu Vergütung und Zusatzleistungen'],
    request: ['Send feedback or a privacy request', 'Feedback of privacyverzoek', 'Avis ou demande de confidentialité', 'Feedback oder Datenschutzanfrage'],
    manage: ['My entries', 'Mijn bijdragen', 'Mes contributions', 'Meine Einträge'],
})
const chapters = computed(() => [
    { key:'community', name:t.value.sources, icon:HeartHandshake, body:[t.value.voluntary,t.value.population] },
    { key:'net', name:t.value.net, icon:ReceiptText, body:[t.value.receipt] },
    { key:'annual', name:t.value.pay, icon:ScanLine, body:[t.value.factor,t.value.price,t.value.shares] },
    { key:'percentiles', name:t.value.groups, icon:ChartNoAxesColumn, body:[t.value.bands,t.value.thresholds,t.value.smaller,t.value.safeRanges,t.value.profileRanges,t.value.working] },
    { key:'integrity', name:t.value.integrity, icon:UsersRound, body:[t.value.outlier,t.value.mad] },
    { key:'privacy', name:t.value.privacy, icon:Fingerprint, body:[t.value.privateCopy,t.value.optIn,t.value.retention] },
    { key:'ownership', name:t.value.key, icon:KeyRound, body:[t.value.restore,t.value.lost] },
    { key:'reference', name:t.value.references, icon:BookOpen, body:[] },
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
                    <div v-if="c.key === 'reference'" class="credits">
                        <p><span lang="en">This service uses the <a href="https://esco.ec.europa.eu/en/use-esco/download" rel="noreferrer">ESCO classification of the European Commission</a>.</span> {{ t.adapted }}</p>
                        <p>{{ t.geography }}</p>
                        <p>
                            <a href="https://statbel.fgov.be/nl/open-data/statistische-sectoren-2026" rel="noreferrer">Statbel</a>,
                            <a href="https://www.cbs.nl/nl-nl/onze-diensten/methoden/classificaties/overig/gemeentelijke-indelingen-per-jaar/indeling-per-jaar/gemeentelijke-indeling-op-1-januari-2026" rel="noreferrer">CBS</a> /
                            <a href="https://www.pdok.nl/ogc-apis/-/article/cbs-wijken-en-buurten" rel="noreferrer">Kadaster (PDOK)</a>
                            · 2026 · <a href="https://www.geonames.org/about.html" rel="noreferrer">GeoNames</a>
                            · <a href="https://creativecommons.org/licenses/by/4.0/" rel="noreferrer">CC BY 4.0</a>
                        </p>
                        <a class="text-action" href="https://github.com/Berthje/wagewatchers/blob/main/docs/markets.md" rel="noreferrer">{{ t.marketLinks }}<ArrowUpRight /></a>
                        <details lang="en"><summary>flag-icons · MIT</summary><p>{{ flagLicense }}</p></details>
                    </div>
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
.credits p a { color: var(--violet); text-decoration: underline; text-underline-offset: 3px; }
.credits details { margin-top: 20px; font-size: 13px; color: var(--muted); }
.credits summary { width: fit-content; cursor: pointer; }
.credits details p { font-size: 13px; white-space: pre-line; }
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
