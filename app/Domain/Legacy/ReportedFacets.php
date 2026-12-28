<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use App\Domain\Entries\Catalog\Choices;
use App\Domain\Entries\Catalog\Places;
use App\Domain\Entries\Catalog\Roles;
use SensitiveParameter;

/**
 * Maps reported profile fields to coarse catalogue facets for import.
 * This is independent of payment classification, unit approval and publication.
 */
final class ReportedFacets
{
    /** Search hints in the UI can be broader than a defensible job mapping. */
    private const array TITLES = [
        'software_engineer' => [
            'software developer', 'softwareontwikkelaar', 'software ontwikkelaar', 'software engineer',
            'software development engineer', 'software programmer', 'application developer',
            'app developer', 'mobile developer', 'web developer', 'webdeveloper', 'webontwikkelaar', 'programmeur',
            'développeur logiciel', 'développeuse logiciel', 'ingénieur logiciel',
            'développeur web', 'softwareentwickler', 'softwareentwicklerin', 'embedded software engineer',
            'embedded software developer', 'embedded systems software engineer', 'embedded softwareontwikkelaar',
            'web application developer', 'mobile application developer', 'mobile app developer',
            'frontendontwikkelaar', 'backendontwikkelaar', 'fullstackontwikkelaar',
            'frontendentwickler', 'backendentwickler', 'fullstackentwickler', 'webentwickler',
            'développeuse web', 'développeur de logiciels', 'développeuse de logiciels', 'ingénieure logiciel',
        ],
        'data_engineer' => ['data engineer', 'dataingenieur', 'data ingenieur', 'ingénieur data', 'etl developer', 'etl engineer', 'data platform engineer'],
        'data_analyst' => ['data analist', 'data-analist', 'dataanalist', 'bi analyst', 'business intelligence analyst', 'business intelligence analist', 'analyste data'],
        'data_scientist' => ['data scientist', 'data science specialist'],
        'it_manager' => [
            'ict manager', 'information technology manager', 'manager it', 'manager ict', 'it department manager',
            'hoofd it', 'hoofd ict', 'it verantwoordelijke', 'ict verantwoordelijke', 'responsable it',
            'responsable du service informatique', 'responsable des services informatiques', 'it leiter', 'it leiterin',
        ],
        'it_engineer' => ['ict engineer', 'ict ingenieur', 'information technology engineer', 'ingénieur en informatique', 'ingénieure informatique', 'ingénieure en informatique', 'it ingenieurin'],
        'network_engineer' => [
            'networks engineer', 'it network engineer', 'netwerk engineer', 'netwerk ingenieur',
            'ingénieur réseaux', 'ingénieure réseau', 'ingénieure réseaux', 'netzwerk ingenieur', 'netzwerkingenieurin',
        ],
        'systems_engineer' => ['system engineer', 'systems engineer', 'it systems engineer', 'it system engineer', 'systeem engineer', 'systeemingenieur', 'systeem ingenieur', 'ingénieur système', 'ingénieur systèmes'],
        'systems_administrator' => ['sysadmin', 'system administrator', 'system admin', 'systems admin', 'systeembeheerder', 'administrateur système'],
        'cloud_engineer' => [
            'devops engineer', 'dev ops engineer', 'devops specialist', 'dev ops specialist', 'cloud devops engineer',
            'azure devops engineer', 'aws devops engineer', 'devops platform engineer', 'devops ingenieur',
            'devops ingenieurin', 'ingénieur devops', 'ingénieure devops', 'spécialiste devops',
            'cloud infrastructure engineer', 'site reliability engineer', 'cloud platform engineer',
        ],
        'security_specialist' => ['cybersecurity specialist', 'cyber security specialist', 'cyber security engineer', 'cybersecurity engineer', 'information security analyst', 'it security engineer'],
        'it_support' => ['it support engineer', 'it support specialist', 'it helpdesk', 'it service desk', 'ict support', 'helpdeskmedewerker', 'servicedeskmedewerker'],
        'it_consultant' => ['ict consultant', 'technology consultant', 'technical it consultant', 'sap consultant', 'erp consultant', 'software consultant', 'consultant informatique'],
        'software_tester' => ['software qa engineer', 'software test engineer', 'software quality assurance engineer', 'software test analyst', 'testeur logiciel'],
        'architect_it' => ['software architect', 'it solution architect', 'it solutions architect', 'enterprise it architect', 'cloud architect', 'architecte logiciel'],
        'engineering_manager' => ['software engineering manager', 'software development manager', 'head of software engineering'],
        'project_engineer' => ['project engineer', 'projectingenieur', 'project ingenieur', 'ingénieur de projet', 'ingénieur projet', 'projektingenieur'],
        'rd_engineer' => ['r&d engineer', 'r & d engineer', 'r and d engineer', 'research and development engineer', 'research & development engineer', 'r&d ingenieur', 'ingénieur r&d'],
        'automation_engineer' => ['automation engineer', 'industrial automation engineer', 'automation ingenieur', 'automatisatie ingenieur', 'automatisatieingenieur', 'plc programmer', 'plc programmeur'],
        'field_service_engineer' => [
            'field services engineer', 'fieldservice engineer', 'fieldserviceengineer', 'service engineer buitendienst',
            'serviceingenieur buitendienst', 'ingénieur sav itinérant', 'ingénieure de maintenance itinérante',
            'serviceingenieurin im außendienst', 'service ingenieur im außendienst',
        ],
        'technical_support_engineer' => [
            'technical support ingenieur', 'technisch support engineer', 'ingenieur technische support',
            'ingénieur de support technique', 'ingénieure support technique', 'ingénieur assistance technique',
            'ingenieurin für technischen support', 'ingenieur im technischen support',
        ],
        'technical_consultant' => [
            'technisch adviseur', 'technisch consulent', 'consultante technique', 'technischer consultant',
            'technische beraterin', 'technische consultantin',
        ],
        'process_engineer' => ['proces ingenieur', 'procesingenieur', 'ingénieur procédés'],
        'mechanical_engineer' => ['mechanisch ingenieur', 'werktuigbouwkundige', 'ingénieur mécanique'],
        'electrical_engineer' => ['elektro ingenieur', 'elektrisch ingenieur', 'ingénieur électricien'],
        'civil_engineer' => ['bouwkundig ingenieur', 'ingénieur en génie civil'],
        'maintenance_technician' => ['onderhoudstechnieker', 'maintenance mechanic', 'technicien de maintenance'],
        'laboratory_technician' => ['lab technician', 'laboratoriummedewerker'],
        'process_operator' => ['proces operator', 'procesbediener', 'chemical process operator', 'procesoperator chemie', 'opérateur de procédés'],
        'production_worker' => ['fabrieksarbeider', 'productiearbeider', 'ouvrier de production'],
        'production_manager' => ['productieleider', 'productie manager'],
        'operations_manager' => ['operations manager', 'operationeel manager'],
        'quality_specialist' => ['quality control specialist', 'kwaliteitsmedewerker'],
        'project_manager' => [
            'projectmanager', 'project leader', 'project lead', 'project leider', 'it project manager',
            'ict project manager', 'technical project manager', 'technical project leader', 'it project leader',
            'it projectleider', 'technisch projectleider', 'cheffe de projet', 'chef de projets',
            'chef de projet informatique', 'projektmanager', 'projektmanagerin', 'projektleiter', 'projektleiterin',
        ],
        'project_coordinator' => [
            'projectcoordinator', 'project coördinator', 'project co-ordinator', 'coördinator projecten',
            'technical project coordinator', 'it project coordinator', 'coordinateur de projets',
            'coordinatrice de projet', 'coordinatrice de projets', 'projekt koordinator', 'projektkoordinatorin',
        ],
        'product_manager' => ['product owner', 'productowner', 'productmanager', 'technical product owner', 'digital product manager'],
        'business_analyst' => ['business analist', 'businessanalist', 'business analyst', 'business analysis consultant', 'analyste métier'],
        'functional_analyst' => ['functional analyst', 'functioneel analist', 'functioneel analyst', 'functionele analist', 'functioneelanalist', 'analyste fonctionnel', 'analyste fonctionnelle'],
        'consultant' => ['management consultant', 'business consultant', 'strategy consultant', 'consultant', 'consultante'],
        'account_manager' => ['key account manager', 'accountmanager', 'key accountmanager', 'technical account manager'],
        'account_executive' => [
            'sales account executive', 'enterprise account executive', 'commercial account executive',
            'b2b account executive', 'key account executive', 'chargée de comptes commerciaux',
        ],
        'sales_engineer' => [
            'technical sales engineer', 'sales ingenieur', 'salesingenieur', 'verkoop ingenieur',
            'ingénieure technico commerciale', 'ingénieur technicocommercial', 'vertriebsingenieurin',
        ],
        'marketing_manager' => [
            'digital marketing manager', 'online marketing manager', 'marketingverantwoordelijke',
            'verantwoordelijke marketing', 'responsable du marketing', 'responsable marketing digital',
            'marketing leiter', 'marketingleiter', 'marketingleiterin', 'marketingmanagerin',
        ],
        'sales_representative' => ['sales representative', 'sales rep', 'sales executive', 'vertegenwoordiger', 'commercieel medewerker'],
        'hr_specialist' => ['hr consultant', 'hr business partner', 'human resources specialist', 'recruiter', 'talent acquisition specialist', 'hr medewerker'],
        'buyer' => ['procurement buyer', 'strategic buyer', 'aankoper', 'acheteur'],
        'administrative_assistant' => ['administratief bediende', 'employé administratif', 'assistante administrative'],
        'accountant' => ['boekhouder', 'boekhoudkundig medewerker', 'comptable'],
        'controller' => ['financial controller', 'business controller', 'contrôleur de gestion'],
        'financial_analyst' => ['finance analyst', 'financieel analist', 'analyste financier'],
        'auditor' => ['financial auditor', 'internal auditor', 'external auditor', 'bedrijfsrevisor'],
        'nurse' => ['registered nurse', 'verpleegkundige', 'verpleger', 'infirmier', 'infirmière'],
        'doctor' => ['general practitioner', 'huisarts', 'médecin généraliste'],
        'researcher' => ['postdoctoral researcher', 'postdoc researcher', 'wetenschappelijk onderzoeker', 'chercheur', 'chercheuse'],
        'phd_candidate' => ['phd student', 'phd researcher', 'phd candidate', 'doctoral candidate', 'doctoraatsstudent', 'promovendus', 'promovenda'],
        'teacher' => ['leraar', 'lerares', 'onderwijzer', 'secondary school teacher', 'primary school teacher'],
        'legal_adviser' => ['legal advisor', 'legal counsel', 'bedrijfsjurist'],
        'civil_servant' => ['civil servant', 'ambtenaar', 'fonctionnaire'],
        'ux_designer' => ['user experience designer', 'ux/ui designer', 'ui/ux designer'],
        'logistics_planner' => ['transport planner', 'transportplanner', 'supply chain planner'],
        'warehouse_worker' => ['magazijnmedewerker', 'orderpicker'],
    ];

    /** @return array<string, string> A subset of the seven approved facet keys. */
    public static function map(#[SensitiveParameter] array $row, string $country): array
    {
        if (! isset(Places::COUNTRIES[$country])) {
            return [];
        }

        $role = self::role(self::label($row['jobTitle'] ?? null));
        $facets = [
            'role' => $role,
            'family' => Roles::all()[$role][0] ?? null,
            'region' => self::region($row, $country),
            'sector' => self::sector(self::label($row['sector'] ?? null)),
            'education' => self::education(self::label($row['education'] ?? null)),
            'age' => self::age($row['age'] ?? null),
            'company_size' => self::size($row['employeeCount'] ?? null),
        ];

        return array_filter($facets, static fn (?string $value): bool => $value !== null
            && ! in_array($value, ['', 'withheld', 'country_only', 'other'], true));
    }

    private static function label(mixed $value): string
    {
        if (! is_string($value) || strlen($value) > 256 || ! mb_check_encoding($value, 'UTF-8')) {
            return '';
        }

        return str_replace(['‐', '‑', '–', '—', '−', '’'], ['-', '-', '-', '-', '-', "'"], LegacyAliases::fold($value));
    }

    private static function role(string $title): ?string
    {
        // Only a whole, recognised title can match. Do not retain or infer
        // seniority, years of experience, employer or a second bundled role.
        $title = trim(preg_replace('/\s+/', ' ', str_replace(['-', '_'], ' ', $title)));
        // Accept an explicit seniority prefix and a controlled technology qualifier only.
        $title = preg_replace('/\A(?:jr\.?|sr\.?|junior|medior|senior|mid level|mid|lead|principal|staff) /', '', $title, 1);
        $title = preg_replace('/ (?:\((?:jr\.?|sr\.?|junior|medior|senior)\)|junior|medior|senior)\z/', '', $title, 1);
        $title = preg_replace('/\A(software (?:developer|engineer)|web developer|developer) \((java|python|php|c\+\+|c#|\.net|full ?stack|back ?end|front ?end|embedded)\)\z/', '$2 $1', $title);
        if (in_array($title, ['', 'other', 'manager', 'director', 'architect', 'designer', 'controller', 'student',
            'qa', 'qc', 'qa engineer', 'monteur', 'engineer', 'technician', 'developer', 'executive', 'analyst',
            'field engineer', 'service engineer', 'support engineer', 'technical manager', 'développeur', 'ontwikkelaar', 'entwicklerin', 'enterprise architect', 'solution architect', 'security consultant', 'security manager', 'promotion', 'conseil'], true)) {
            return null;
        }

        static $titles = null;
        if ($titles === null) {
            $titles = [];
            foreach (Roles::all() as $key => [, $labels, $aliases]) {
                foreach ([$key, ...$labels, ...(self::TITLES[$key] ?? []), ...(Roles::EQUIVALENTS[$key] ?? []), ...(str_starts_with($key, 'esco_') ? $aliases : [])] as $alias) {
                    $name = str_replace(['-', '_'], ' ', self::label($alias));
                    if (str_starts_with($key, 'esco_') && isset($titles[$name]) && ! str_starts_with(array_key_first($titles[$name]), 'esco_')) {
                        continue;
                    }
                    $titles[$name][$key] = true;
                }
            }
        }

        $matches = $titles[$title] ?? [];
        if (count($matches) === 1) {
            return array_key_first($matches);
        }

        if ($matches === [] && self::softwareTitle($title)) {
            return 'software_engineer';
        }

        return null;
    }

    private static function softwareTitle(string $title): bool
    {
        // A stack or platform must qualify an explicit development occupation.
        // A second qualifier is allowed only as a stack/platform pair.
        $stack = '(?:full ?stack|back ?end|front ?end)';
        $platform = '(?:java|python|php|javascript|typescript|react(?:\.?js)?|angular(?:js)?|node\.?js|vue\.?js|c#|c\+\+|(?:asp)?\.net(?: core)?|dot ?net|ios|android|kotlin|golang|ruby|swift|scala|react native|flutter|embedded)';
        $specialty = "(?:$stack(?: $platform)?|$platform(?: $stack)?)";

        return preg_match('/\A'.$specialty.' (?:software )?(?:developer|engineer|ontwikkelaar|entwickler|entwicklerin)\z/', $title) === 1
            || preg_match('/\A(?:développeur|développeuse|ingénieur logiciel|ingénieure logiciel) '.$specialty.'\z/', $title) === 1
            || preg_match('/\A'.$stack.' (?:web developer|webontwikkelaar|webentwickler)\z/', $title) === 1;
    }

    private static function sector(string $label): ?string
    {
        $sector = match ($label) {
            'it', 'ict', 'information technology', 'it services', 'software', 'saas', 'technology/saas',
            'technology / saas', 'technology & saas', 'telecom', 'telecommunications' => 'technology',
            'consultancy', 'consulting services', 'management consulting' => 'consulting',
            'banking', 'banking and finance', 'insurance', 'financial services' => 'finance',
            'industry', 'industrial manufacturing', 'industrial production' => 'manufacturing',
            'public sector', 'publicsector', 'public_sector', 'government services' => 'government',
            'energy and utilities', 'utilities' => 'energy',
            'health care', 'health services', 'hospitals' => 'healthcare',
            'pharma', 'pharmaceuticals', 'pharmaceutical industry' => 'pharmaceutical',
            'chemicals', 'chemical industry' => 'chemical',
            'transport', 'transportation', 'transport and logistics', 'transport & logistics' => 'logistics',
            'automotive industry' => 'automotive',
            'non profit', 'non-profit', 'not-for-profit', 'ngo' => 'nonprofit',
            'fast moving consumer goods', 'fast-moving consumer goods' => 'fmcg',
            'biotechnology' => 'biotech',
            'hr', 'human resources', 'humanresources' => 'human_resources',
            'public affairs', 'publicaffairs' => 'public_affairs',
            default => LegacyAliases::sector($label),
        };

        return isset(Choices::GROUPS['sector'][$sector]) ? $sector : null;
    }

    private static function education(string $label): ?string
    {
        $education = match ($label) {
            'highschool', 'high school', 'high_school', 'high-school', 'secondary education' => 'secondary',
            'bachelor\'s', 'bachelor\'s degree', 'bachelor degree', 'b.sc' => 'bachelor',
            'master\'s', 'master\'s degree', 'master degree', 'm.sc' => 'master',
            'ph.d', 'ph d', 'doctoral degree' => 'doctorate',
            'associate', 'associate degree', 'associate\'s degree' => 'associate',
            'somecollege', 'some college', 'some_college' => 'some_college',
            'professional' => null,
            default => LegacyAliases::education($label),
        };

        return isset(Choices::GROUPS['education'][$education]) ? $education : null;
    }

    private static function age(mixed $age): ?string
    {
        if (! is_int($age) && (! is_string($age) || ! preg_match('/\A[1-9]\d{1,2}\z/', $age))) {
            return null;
        }

        return match (true) {
            $age < 18 || $age > 120 => null,
            $age < 25 => 'under_25',
            $age < 35 => '25_34',
            $age < 45 => '35_44',
            $age < 55 => '45_54',
            default => '55_plus',
        };
    }

    private static function size(mixed $raw): ?string
    {
        $size = self::label(is_int($raw) ? (string) $raw : $raw);
        if (isset(Choices::GROUPS['company_size'][$size])) {
            return $size;
        }

        $number = '(?:[1-9]\d{0,7}(?: ?k)?|[1-9]\d{0,2}[., ]\d{3})';
        if (! preg_match('/\A'.$number.'(?: ?- ?'.$number.'| ?\+)?\z/', $size)) {
            return null;
        }

        // Both inclusive endpoints must fit the same company-size band.
        return LegacyAliases::size(str_replace([' ', ',', '.', 'k'], ['', '', '', '000'], $size));
    }

    private static function region(#[SensitiveParameter] array $row, string $country): ?string
    {
        $level = self::label($row['locationGranularity'] ?? null);
        $absent = ! isset($row['locationGranularity']) || $row['locationGranularity'] === '';
        if (! $absent && ! in_array($level, ['province', 'city'], true)) {
            return null;
        }

        $province = self::label($row['workProvince'] ?? null);
        $region = LegacyAliases::region($country, $province);
        if ($region === null && $country === 'BE') {
            $region = match ($province) {
                'vlaams brabant', 'vlaamsbrabant', 'brabant flamand', 'oost vlaanderen', 'oostvlaanderen',
                'west vlaanderen', 'westvlaanderen', 'flandre orientale', 'flandre occidentale', 'limbourg' => 'flanders',
                'waals-brabant', 'waals brabant', 'waalsbrabant', 'brabantwallon', 'wallonie' => 'wallonia',
                'brussels capital', 'brussels capital region', 'bruxelles capitale', 'brussels-capital', 'brussel hoofdstad' => 'brussels',
                default => null,
            };
        }
        if ($level === 'province' || $region === 'country_only') {
            return $region;
        }

        $city = self::label($row['workCity'] ?? null);
        $fromCity = self::cityRegion($country, $city);
        if ($region !== null && $fromCity !== null && $region !== $fromCity) {
            return null;
        }

        return $region ?? $fromCity;
    }

    private static function cityRegion(string $country, string $city): ?string
    {
        if ($city === '') {
            return null;
        }
        if ($country === 'BE') {
            $additional = match ($city) {
                'diegem', 'berchem', 'antwerpen-berchem', 'berchem (antwerpen)', 'sint niklaas', "a'pen" => 'flanders',
                'louvain la neuve', 'ottignies-louvain-la-neuve' => 'wallonia',
                'berchem-sainte-agathe', 'sint-agatha-berchem', 'brussels capital region' => 'brussels',
                default => null,
            };
            if ($additional !== null) {
                return $additional;
            }
        }
        $matched = [];
        foreach (Places::COUNTRIES[$country]['regions'] as $candidate => $_) {
            if ($candidate !== 'country_only' && LegacyAliases::city($country, $candidate, $city) !== null) {
                $matched[] = $candidate;
            }
        }

        return count($matched) === 1 ? $matched[0] : null;
    }
}
