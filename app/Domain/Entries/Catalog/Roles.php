<?php

declare(strict_types=1);

namespace App\Domain\Entries\Catalog;

/** The role is independent of the way someone is paid. Aliases are search terms only. */
final class Roles
{
    /** @var array<string, array{string, list<string>, list<string>}> */
    public const array ALL = [
        'process_operator' => ['operations', ['Process operator', 'Procesoperator', 'Opérateur de procédés', 'Prozessbedienung'], ['proces operator', 'procesbediener', 'machinebediener', 'opérateur de production', 'technisch operator']],
        'production_worker' => ['operations', ['Production worker', 'Productiemedewerker', 'Agent de production', 'Produktionsmitarbeit'], ['fabrieksarbeider', 'ouvrier de production']],
        'production_manager' => ['operations', ['Production manager', 'Productiemanager', 'Responsable de production', 'Produktionsleitung'], ['productieleider', 'plant manager']],
        'operations_manager' => ['operations', ['Operations manager', 'Operationeel manager', 'Responsable des opérations', 'Betriebsleitung'], ['bedrijfsleider', 'COO']],
        'quality_specialist' => ['operations', ['Quality specialist', 'Kwaliteitsmedewerker', 'Contrôle qualité', 'Qualitätssicherung'], ['QA', 'QC', 'quality assurance']],
        'software_engineer' => ['technology', ['Software engineer', 'Softwareontwikkelaar', 'Développement logiciel', 'Softwareentwicklung'], ['developer', 'programmeur', 'développeur', 'full-stack', 'backend', 'frontend', 'webdeveloper', 'software developer']],
        'data_analyst' => ['technology', ['Data analyst', 'Data-analist', 'Analyste de données', 'Datenanalyse'], ['BI analyst', 'data analist', 'business intelligence']],
        'data_scientist' => ['technology', ['Data scientist', 'Datawetenschapper', 'Scientifique des données', 'Data Science'], ['ML engineer', 'machine learning', 'AI engineer']],
        'data_engineer' => ['technology', ['Data engineer', 'Data-ingenieur', 'Ingénierie des données', 'Datentechnik'], ['ETL developer']],
        'it_manager' => ['technology', ['IT manager', 'IT-manager', 'Responsable informatique', 'IT-Leitung'], ['ICT manager', 'information technology manager', 'hoofd IT', 'IT-Leiter']],
        'it_engineer' => ['technology', ['IT engineer', 'IT-ingenieur', 'Ingénieur informatique', 'IT-Ingenieur'], ['ICT engineer', 'ICT-ingenieur', 'information technology engineer']],
        'network_engineer' => ['technology', ['Network engineer', 'Netwerkingenieur', 'Ingénieur réseau', 'Netzwerkingenieur'], ['netwerk engineer', 'IT network engineer', 'ingénieur réseaux']],
        'systems_engineer' => ['technology', ['Systems engineer', 'Systeemingenieur', 'Ingénieur systèmes', 'Systemingenieur'], ['system engineer', 'IT systems engineer', 'systeem engineer']],
        'systems_administrator' => ['technology', ['Systems administrator', 'Systeembeheerder', 'Administration systèmes', 'Systemadministration'], ['sysadmin', 'netwerkbeheerder', 'administrateur système']],
        'it_support' => ['technology', ['IT support', 'ICT-ondersteuning', 'Support informatique', 'IT-Support'], ['helpdesk', 'servicedesk', 'support engineer']],
        'cloud_engineer' => ['technology', ['Cloud engineer', 'Cloudengineer', 'Ingénierie cloud', 'Cloud-Engineering'], ['DevOps', 'SRE', 'platform engineer']],
        'security_specialist' => ['technology', ['IT security specialist', 'IT-beveiligingsspecialist', 'Cybersécurité', 'IT-Sicherheit'], ['cybersecurity', 'security engineer']],
        'it_consultant' => ['technology', ['IT consultant', 'IT-consultant', 'Conseil informatique', 'IT-Beratung'], ['ICT consultant', 'SAP consultant']],
        'software_tester' => ['technology', ['Software tester', 'Softwaretester', 'Test logiciel', 'Softwaretest'], ['QA engineer', 'test engineer']],
        'architect_it' => ['technology', ['IT architect', 'IT-architect', 'Architecture informatique', 'IT-Architektur'], ['solution architect', 'enterprise architect']],
        'engineering_manager' => ['technology', ['Engineering manager', 'Hoofd softwareontwikkeling', 'Responsable du développement', 'Leitung Softwareentwicklung'], ['development manager', 'tech lead']],
        'project_engineer' => ['engineering', ['Project engineer', 'Projectingenieur', 'Ingénieur de projet', 'Projektingenieur'], ['project ingenieur', 'ingénieur projet']],
        'rd_engineer' => ['engineering', ['R&D engineer', 'R&D-ingenieur', 'Ingénieur R&D', 'Forschungs- und Entwicklungsingenieur'], ['research and development engineer', 'research & development engineer', 'R&D ingenieur']],
        'mechanical_engineer' => ['engineering', ['Mechanical engineer', 'Werktuigbouwkundig ingenieur', 'Ingénierie mécanique', 'Maschinenbau'], ['mechanisch ingenieur', 'werktuigbouwkundige']],
        'electrical_engineer' => ['engineering', ['Electrical engineer', 'Elektrotechnisch ingenieur', 'Ingénierie électrique', 'Elektrotechnik'], ['elektro-ingenieur', 'électromécanique']],
        'civil_engineer' => ['engineering', ['Civil engineer', 'Civiel ingenieur', 'Génie civil', 'Bauingenieurwesen'], ['bouwkundig ingenieur', 'ingénieur civil']],
        'process_engineer' => ['engineering', ['Process engineer', 'Procesingenieur', 'Ingénierie des procédés', 'Verfahrenstechnik'], ['process ingenieur', 'chemisch ingenieur']],
        'automation_engineer' => ['engineering', ['Automation engineer', 'Automatiseringsingenieur', 'Automaticien', 'Automatisierungstechnik'], ['PLC programmer', 'automation']],
        'field_service_engineer' => ['engineering', ['Field service engineer', 'Service-ingenieur buitendienst', 'Ingénieur de maintenance itinérant', 'Serviceingenieur im Außendienst'], ['fieldservice engineer', 'service engineer buitendienst', 'ingénieur SAV itinérant']],
        'technical_support_engineer' => ['engineering', ['Technical support engineer', 'Ingenieur technische ondersteuning', 'Ingénieur support technique', 'Ingenieur für technischen Support'], ['technical support', 'technische ondersteuning', 'technischer Support']],
        'technical_consultant' => ['engineering', ['Technical consultant', 'Technisch consultant', 'Consultant technique', 'Technischer Berater'], ['technisch adviseur', 'technisch consulent', 'consultante technique']],
        'maintenance_technician' => ['engineering', ['Maintenance technician', 'Onderhoudstechnicus', 'Technicien de maintenance', 'Instandhaltung'], ['storingstechnieker', 'technieker', 'monteur']],
        'laboratory_technician' => ['engineering', ['Laboratory technician', 'Laborant', 'Technicien de laboratoire', 'Labortechnik'], ['laboratoriummedewerker', 'lab technician']],
        'nurse' => ['health', ['Nurse', 'Verpleegkundige', 'Personnel infirmier', 'Pflegefachkraft'], ['verpleger', 'infirmier', 'infirmière', 'zorgkundige']],
        'doctor' => ['health', ['Physician', 'Arts', 'Médecin', 'Ärztlicher Dienst'], ['huisarts', 'dokter', 'médecin généraliste', 'general practitioner']],
        'pharmacist' => ['health', ['Pharmacist', 'Apotheker', 'Pharmacien', 'Apothekerin oder Apotheker'], ['pharmacie']],
        'dentist' => ['health', ['Dentist', 'Tandarts', 'Dentiste', 'Zahnarzt'], ['dental practitioner', 'Zahnärztin', 'chirurgien-dentiste']],
        'physiotherapist' => ['health', ['Physiotherapist', 'Kinesitherapeut', 'Kinésithérapeute', 'Physiotherapie'], ['fysiotherapeut', 'kine', 'fysio']],
        'psychologist' => ['health', ['Psychologist', 'Psycholoog', 'Psychologue', 'Psychologie'], []],
        'care_worker' => ['health', ['Care worker', 'Verzorgende', 'Aide-soignant', 'Pflegehilfe'], ['zorgassistent', 'verzorgende IG']],
        'social_worker' => ['health', ['Social worker', 'Maatschappelijk werker', 'Travail social', 'Sozialarbeit'], ['sociaal werker', 'assistant social']],
        'teacher' => ['education', ['Teacher', 'Leerkracht', 'Enseignant', 'Lehrkraft'], ['docent', 'leraar', 'lerares', 'instituteur', 'professeur', 'onderwijzer']],
        'lecturer' => ['education', ['University lecturer', 'Universitair docent', 'Maître de conférences', 'Hochschullehre'], ['hoogleraar', 'professor']],
        'researcher' => ['education', ['Researcher', 'Onderzoeker', 'Recherche scientifique', 'Forschung'], ['postdoc', 'chercheur', 'wetenschappelijk onderzoeker']],
        'phd_candidate' => ['education', ['Doctoral researcher', 'Doctoraatsonderzoeker', 'Doctorant', 'Promotion'], ['PhD', 'doctoraatsstudent', 'promovendus', 'promovenda', 'PhD student', 'doctorandus']],
        'student' => ['education', ['Student assistant', 'Student-assistent', 'Assistant étudiant', 'Studentische Hilfskraft'], ['jobstudent', 'studentenjob', 'werkstudent']],
        'accountant' => ['finance', ['Accountant', 'Boekhouder', 'Comptable', 'Buchhaltung'], ['boekhoudkundig medewerker', 'dossierbeheerder']],
        'financial_analyst' => ['finance', ['Financial analyst', 'Financieel analist', 'Analyste financier', 'Finanzanalyse'], ['finance analyst']],
        'controller' => ['finance', ['Financial controller', 'Controller', 'Contrôle de gestion', 'Controlling'], ['business controller']],
        'auditor' => ['finance', ['Auditor', 'Auditor', 'Audit', 'Wirtschaftsprüfung'], ['bedrijfsrevisor', 'réviseur d’entreprises']],
        'bank_adviser' => ['finance', ['Bank adviser', 'Bankadviseur', 'Conseil bancaire', 'Bankberatung'], ['bankbediende', 'bank medewerker']],
        'project_manager' => ['business', ['Project manager', 'Projectleider', 'Chef de projet', 'Projektleitung'], ['projectmanager', 'project leader', 'project lead', 'Projektleiter']],
        'project_coordinator' => ['business', ['Project coordinator', 'Projectcoördinator', 'Coordinateur de projet', 'Projektkoordinator'], ['projectcoordinator', 'project co-ordinator', 'coördinator projecten', 'coordinatrice de projet']],
        'product_manager' => ['business', ['Product manager', 'Productmanager', 'Chef de produit', 'Produktmanagement'], ['product owner', 'PO']],
        'functional_analyst' => ['business', ['Functional analyst', 'Functioneel analist', 'Analyste fonctionnel', 'Funktionsanalyst'], ['functioneel analyst']],
        'business_analyst' => ['business', ['Business analyst', 'Businessanalist', 'Analyste métier', 'Geschäftsanalyse'], ['functioneel analist', 'functional analyst']],
        'consultant' => ['business', ['Consultant', 'Adviseur', 'Conseil', 'Beratung'], ['management consultant', 'consultant']],
        'administrative_assistant' => ['business', ['Administrative assistant', 'Administratief medewerker', 'Assistance administrative', 'Verwaltungsmitarbeit'], ['secretaresse', 'administratief bediende', 'employé administratif']],
        'hr_specialist' => ['business', ['HR specialist', 'HR-medewerker', 'Ressources humaines', 'Personalwesen'], ['recruiter', 'personeelszaken', 'human resources']],
        'buyer' => ['business', ['Buyer', 'Inkoper', 'Achats', 'Einkauf'], ['aankoper', 'procurement', 'acheteur']],
        'sales_representative' => ['sales', ['Sales representative', 'Vertegenwoordiger', 'Représentation commerciale', 'Außendienst'], ['sales executive', 'commercial', 'commercieel medewerker']],
        'sales_engineer' => ['sales', ['Sales engineer', 'Verkoopingenieur', 'Ingénieur technico-commercial', 'Vertriebsingenieur'], ['technical sales engineer', 'salesingenieur', 'verkoop ingenieur']],
        'account_executive' => ['sales', ['Account executive', 'Account executive (verkoop)', 'Chargé de comptes commerciaux', 'Account Executive (Vertrieb)'], ['sales account executive', 'enterprise account executive', 'chargée de comptes commerciaux']],
        'account_manager' => ['sales', ['Account manager', 'Accountmanager', 'Gestion de clientèle', 'Kundenbetreuung'], ['key account manager']],
        'marketing_specialist' => ['sales', ['Marketing specialist', 'Marketeer', 'Spécialiste marketing', 'Marketing'], ['digital marketer', 'marketingmedewerker']],
        'marketing_manager' => ['sales', ['Marketing manager', 'Marketingmanager', 'Responsable marketing', 'Marketingleitung'], ['digital marketing manager', 'marketingverantwoordelijke', 'Marketing-Leiter']],
        'customer_service' => ['services', ['Customer service', 'Klantendienst', 'Service clientèle', 'Kundendienst'], ['klantenservice', 'customer support']],
        'retail_assistant' => ['services', ['Retail assistant', 'Winkelmedewerker', 'Vente en magasin', 'Verkauf'], ['verkoper', 'winkelbediende', 'vendeur', 'kassamedewerker']],
        'cook' => ['services', ['Cook', 'Kok', 'Cuisine', 'Küche'], ['chef', 'cuisinier']],
        'hospitality_worker' => ['services', ['Hospitality worker', 'Horecamedewerker', 'Hôtellerie et restauration', 'Gastronomie'], ['kelner', 'serveur', 'waiter', 'bediening']],
        'cleaner' => ['services', ['Cleaner', 'Schoonmaakmedewerker', 'Agent d’entretien', 'Reinigungskraft'], ['poetshulp', 'schoonmaker']],
        'electrician' => ['trades', ['Electrician', 'Elektricien', 'Électricien', 'Elektrikerin oder Elektriker'], ['elektromonteur']],
        'mechanic' => ['trades', ['Mechanic', 'Mecanicien', 'Mécanicien', 'Mechanik'], ['monteur', 'automonteur']],
        'construction_worker' => ['trades', ['Construction worker', 'Bouwvakker', 'Ouvrier du bâtiment', 'Bauarbeit'], ['bouwarbeider']],
        'site_manager' => ['trades', ['Construction site manager', 'Werfleider', 'Chef de chantier', 'Bauleitung'], ['uitvoerder']],
        'truck_driver' => ['logistics', ['Truck driver', 'Vrachtwagenchauffeur', 'Chauffeur poids lourd', 'Lkw-Fahrpersonal'], ['truckchauffeur', 'vrachtwagenbestuurder']],
        'warehouse_worker' => ['logistics', ['Warehouse worker', 'Magazijnier', 'Magasinier', 'Lagerarbeit'], ['magazijnmedewerker', 'orderpicker']],
        'logistics_planner' => ['logistics', ['Logistics planner', 'Logistiek planner', 'Planification logistique', 'Logistikplanung'], ['supply chain planner', 'transportplanner']],
        'lawyer' => ['legal', ['Lawyer', 'Advocaat', 'Avocat', 'Anwaltschaft'], ['advocaat-stagiair', 'avocat stagiaire', 'advocaat stagiair']],
        'legal_adviser' => ['legal', ['Legal adviser', 'Jurist', 'Juriste', 'Rechtsberatung'], ['bedrijfsjurist', 'legal counsel']],
        'civil_servant' => ['legal', ['Public administration officer', 'Ambtenaar', 'Agent public', 'Öffentliche Verwaltung'], ['beleidsmedewerker', 'fonctionnaire']],
        'designer' => ['creative', ['Graphic designer', 'Grafisch ontwerper', 'Graphiste', 'Grafikdesign'], ['vormgever']],
        'ux_designer' => ['creative', ['UX designer', 'UX-ontwerper', 'Design UX', 'UX-Design'], ['UI designer', 'product designer']],
        'architect' => ['creative', ['Architect', 'Architect', 'Architecte', 'Architektur'], ['bouwarchitect']],
        'journalist' => ['creative', ['Journalist', 'Journalist', 'Journaliste', 'Journalismus'], ['redacteur']],
        'other' => ['other', ['Use my own title', 'Eigen functietitel gebruiken', 'Saisir mon intitulé', 'Eigene Bezeichnung verwenden'], []],
    ];

    /** Canonical key for each official occupation in the search dictionaries. */
    private static array $keyFor = [];

    /** Search only. The broader list of synonyms cannot auto-classify a contributor. */
    public static function terms(string $country, int $index): array
    {
        self::all();
        $local = match ($country) {
            'AD', 'ES' => ['es'], 'AT', 'DE', 'LI' => ['de'], 'BE' => ['nl', 'fr', 'de'],
            'BG' => ['bg'], 'CH' => ['de', 'fr', 'it'], 'CY', 'GR' => ['el'],
            'CZ' => ['cs'], 'DK' => ['da'], 'EE' => ['et'], 'FI' => ['fi', 'sv'],
            'FR', 'MC' => ['fr'], 'HR' => ['hr'], 'HU' => ['hu'], 'IE' => ['ga'],
            'IS' => ['is'], 'IT', 'SM', 'VA' => ['it'], 'LT' => ['lt'], 'LU' => ['fr', 'de'],
            'LV' => ['lv'], 'MD', 'RO' => ['ro'], 'MT' => ['mt'], 'NL' => ['nl'],
            'NO' => ['no'], 'PL' => ['pl'], 'PT' => ['pt'], 'SE' => ['sv'],
            'SI' => ['sl'], 'SK' => ['sk'], 'UA' => ['uk'], default => [],
        };
        $terms = [];
        foreach (array_unique(['en', ['en', 'nl', 'fr', 'de'][$index], ...$local]) as $language) {
            $source = dirname(__DIR__, 4).'/resources/occupations/'.$language.'.json';
            foreach (json_decode(file_get_contents($source), true, flags: JSON_THROW_ON_ERROR) as $key => $forms) {
                $role = self::$keyFor[$key];
                $terms[$role] = ($terms[$role] ?? '|').$forms.'|';
            }
        }

        return $terms;
    }

    /** Unify precise ESCO titles with a curated occupation when it already exists. */
    public static function all(): array
    {
        static $roles = null;
        if ($roles !== null) {
            return $roles;
        }
        $roles = self::ALL;
        $matches = [];
        foreach ($roles as $key => [, $labels, $aliases]) {
            foreach ([$labels[0], ...$aliases] as $alias) {
                $matches[mb_strtolower($alias)][$key] = true;
            }
        }
        $canonical = [
            'esco_2512_4' => 'software_engineer', 'esco_2512_3' => 'architect_it',
            'esco_2512_6' => 'architect_it', 'esco_2512_7' => 'cloud_engineer',
            'esco_2512_8' => 'software_engineer', 'esco_2513_3' => 'ux_designer',
            'esco_2513_5' => 'software_engineer', 'esco_2514_2' => 'software_engineer',
            'esco_2514_2_1' => 'software_engineer', 'esco_2514_2_2' => 'software_engineer',
            'esco_2261_1' => 'dentist', 'esco_2411_1_7' => 'auditor',
        ];
        $source = json_decode(file_get_contents(dirname(__DIR__, 4).'/resources/occupations/esco.json'), true, flags: JSON_THROW_ON_ERROR);
        foreach ($source as $key => [$family, $labels]) {
            $candidates = $matches[mb_strtolower($labels[0])] ?? [];
            $match = $canonical[$key] ?? (count($candidates) === 1 ? array_key_first($candidates) : null);
            self::$keyFor[$key] = $match ?? $key;
            $forms = [];
            foreach ($labels as $label) {
                if (str_contains($label, '/')) {
                    array_push($forms, ...array_filter(array_map('trim', explode('/', $label)), static fn (string $s): bool => mb_strlen($s) > 3));
                }
            }
            if ($match) {
                $roles[$match][2] = array_values(array_unique([...$roles[$match][2], ...$labels, ...$forms]));
            } else {
                $roles[$key] = [$family, $labels, array_values(array_unique($forms))];
            }
        }

        return $roles;
    }
}
