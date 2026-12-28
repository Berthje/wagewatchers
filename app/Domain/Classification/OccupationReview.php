<?php

declare(strict_types=1);

namespace App\Domain\Classification;

use App\Domain\Entries\Catalog\Roles;
use App\Domain\Entries\Catalog\RoleTitles;
use App\Domain\Legacy\LegacyAliases;
use App\Domain\Legacy\ReportedFacets;
use SensitiveParameter;

/** Classify occupational evidence only. A job never sets the employer's industry, or vice versa. */
final class OccupationReview
{
    /** A single distinct family is useful even for a specialist or a compound title. */
    private const array FAMILIES = [
        'technology' => 'software|devops|devsecops|cyber ?security|informatiebeveiliging|ict|it|sysadmin|erp|sap|salesforce|cloud|azure|full ?stack|back ?end|front ?end|artificial intelligence|machine learning|data (?:science|analysis|engineering|governance|analytics|management|warehouse|architect|platform)|bi developer|informatica|informatique|systeembeheer|digital solutions|network security|computer science|ciso|cto|cio|information technology|information security|informatiebeheer|applicatiebeheerder|web developer|développeur logiciel|programmeur|programmer|scrum master|agile coach|database|digital workplace|network admin(?:istrator)?|system administrator|data integration|data modelling|solution architect|solutions architect|enterprise architect|functional architect|game develop(?:er|ment)|programmer|it automation|service desk|helpdesk|application support|software development|teamlead ict|data analyst|system administrator|system engineer|systems engineer|web development|javascript|php developer|softwareontwikkelaar|webontwikkelaar|data engineer|data scientist|data specialist|cloud native|security operations|network engineer|sre|itil|infrastructure engineer|application developer|ai engineer|ai developer|ai consultant|business intelligence|analyst developer|data modelling',
        'engineering' => 'electromechanic(?:al)?|mechanical|electrical|electronics|mechatronics|automati(?:on|satie)|elektriciteit|elektromechanica|electronic design|design engineer|civil engineer|chemical engineer|industrial engineer|industrial design engineer|maintenance engineer|engineering design|hardware engineer|biomedical engineer|ingénieur civil|offshore engineer|offshore wind|wind turbine|service engineer|hvac|plc|projectingenieur|project engineer|instrumentation engineer|r d engineer|research engineer|test bench|structural engineer|technical engineer|technical support engineer|process engineer|calculation engineer|manufacturing engineer|validation engineer|product development engineer|application engineer|reliability engineer|electrotechnical|design engineering|technical engineering|field service|engineering technician|ingénieur|ingenieur|projectingenieur|cad designer|bim model(?:er|ler)|bim manager|electrotechnical|engineering consultant|metrology|milieuadviseur|construction engineer|engineering supervisor|engineering director|director engineering|head of engineering|product engineer|energy engineer|control engineer|calibration engineer|industrial engineering|geotechnical|engineering manager|preventieadviseur|prevention advis(?:or|er)|ingenieur technieken|industrial automation|aerospace engineer|environmental engineer|lab technician|laborant',
        'operations' => 'production|productie|procesoperator|process operator|machine operator|factory|assembly|productieoperator|production planning|quality control|quality assurance|quality management|quality manager|manufacturing|operational excellence|plant operator|continuous improvement|operations manager|process improvement|industrial operations|operational planning|maintenance manager|procesbeheerder|shift supervisor|technical operator|manufacturing technician|plant manager|manufacturing operations|process technician|quality (?:specialist|director)|quality systems|quality engineer manufacturing|industrial production|printing operator|operations director|head of operations|plant director|plant supervisor|control room operator|laboratory worker production|machine bediener',
        'finance' => 'accountancy|accountant|accounting|boekhouder|boekhouding|finance|financial|financieel|financiële|banking|banker|investment|beleggingsadviseur|tax|taxation|fiscalist|audit|auditor|actuary|actuarial|underwriter|underwriting|verzekeringen|insurance|claims handler|portfolio manager|fund manager|asset management|capital markets|comptable|cfo|treasury|credit risk|business controller|cost controller|auditoraat|equity analyst|pricing analyst|private equity|corporate risk|pensions? adviser|mortgage|kredietadviseur|loans officer|risk analyst|transfer pricing|pricing manager|actuarial|underwriter|financial planning|financial services|fraud analyst|finance trainee|regional treasurer|treasurer|controlling manager|insurance broker|asset manager|insurances|insurance analyst',
        'business' => 'human resources|hr|payroll|personeelsdienst|recruitment|recruiter|talent acquisition|personnel officer|business process|business analy(?:st|sis)|business analist|administration|administrative|administratief|administration officer|executive assistant|management assistant|administratief bediende|office manager|project manage(?:r|ment)|projectleider|project coordinator|project officer|programm?e? manager|product owner|product manager|procurement|purchasing|buyer|aankoper|business strategy|management consultant|strategy consultant|consulting manager|functional analyst|functioneel analist|administratief medewerker|operations assistant|business operations|management trainee|project support|chief executive officer|ceo|coo|director general|general director|managing director|chief operating officer|back office|administratief|process manager|business support|functional consultant|transformation lead|business transformation|project lead|compliance officer|compliance manager|change management|change consultant|regulatory affairs|consulting manager|category manager|operations assistant|program(?:me)? coordinator|program(?:me)? director|property manager|event manager|event officer|project consultant|project support|program(?:me)? assistant|admin support',
        'education' => 'researcher|scientific research|research scientist|university|professor|lecturer|teacher|hogeschool|school teacher|tutoring|teaching|leerkracht|docent|leraar|onderwijzer|onderwijs|enseignement|enseignant|professeur|education|educational|postdoc|doctoral|phd|research fellow|research associate|wetenschappelijk onderzoeker|onderzoeksmedewerker|associate scientist|scientific (?:staff|specialist)|scientific officer|laboratory researcher|lab scientist|academisch assistent|academic assistent|scientist|r d manager|research manager|research chemist|r d chemist|research assistant|research consultant',
        'sales' => 'sales|presales|verkoop|verkoper|account manager|account executive|accountmanager|business development|commercial representative|marketing|marketeer|ecommerce|e commerce|customer success|market research|salesforce administrator marketing|commercial sales|brand manager|merchandising|technical sales|product marketing|salesperson|sales engineer|channel manager|commercial advisor|sales executive|verkoopadviseur|business developer|sales team|revenue growth|commercial coordinator|commercial employee|salesforce administrator marketing|account coordinator|retail sales|revenue manager|marketing automation',
        'health' => 'nurse|nursing|verpleegkundige|verpleger|zorgkundige|ziekenhuis|patient care|clinical|medical|physician|arts specialist|huisarts|médecin|infirmi(?:er|ère)|pharmacist|apotheker|dentist|tandarts|psychologist|psycholoog|physiotherapist|kinesitherapeut|midwife|ergotherapeut|care worker|social worker|healthcare professional|therapist|health care|animal health|veterinarian|ambulancier|medisch laboratoriumtechnoloog|paramedic|emergency medical technician|clinical trials|clinical research|social work|social worker|medical laboratory|hospital pharmacy',
        'logistics' => 'logistics|logistiek|supply chain|warehous(?:e|ing)|transport planning|transportation planner|logistiek medewerker|distributor|railway|rail transport|train driver|train manager|truck driver|driver logistics|reachtruckchauffeur|freight|shipping|magazijn|magazijnier|forwarder|transportplanner|truckdriver|fleet manager|customs broker|airport operations|air traffic controller|ship captain|forklift|aircraft pilot|expediteur|chauffeur|bus driver|treinbestuurder|offshore logistics|air cargo|customs|shipping agent|dispatcher transport|freight forwarder|travelling dispatcher',
        'legal' => 'jurist|juridisch|lawyer|advocaat|attorney|legal|barrister|paralegal|law firm|notary|notaris|avocat|civil servant|ambtenaar|police|politie|public policy|public affairs|policy advis(?:er|or)|policy officer|beleidsmedewerker|policy analyst|government official|customs officer|data protection officer|public administration|military|army officer|diplomat|soldier|armed forces|policy employee|policy advisor|patent advisor|public sector policy|political employee',
        'trades' => 'electrician|elektricien|plumber|carpenter|mechanic|welder|plasterer|bricklayer|schrijnwerker|loodgieter|lasser|bouwvakker|construction worker|installatietechnieker|service technician|maintenance mechanic|heating technician|field technician|hvac technician|construction site manager|werfleider|garage technician|auto technician|storingstechnieker|service technieker|electrical technician|painter|fitter|installation technician|bicycle mechanic',
        'services' => 'hotel|hospitality|horeca|retail|receptionist|customer service|klantendienst|customer care|customer support agent|call center|cleaner|bartender|catering|restaurant|chef de cuisine|shop assistant|store manager|shop manager|winkelmedewerker|security guard|social services|social care|hotel manager|tourism|tour operator|hospitality employee|front desk|business travel|travel agent|guest service',
        'creative' => 'graphic design(?:er)?|grafisch ontwerper|journalist|journalism|animation|photography|photographer|digital design(?:er)?|video editor|motion designer|ux|ui design(?:er)?|product designer|copywriter|editorial|media planner|creative director|interior designer|illustrator|cinematographer|3d artist|design studio|ux researcher|user experience|graphic design|motion graphics|digital creative|communications? manager|communications? officer|technical writer|broadcast journalist|video editor|public relations|communications? advis(?:er|or)',
    ];

    /** Context only resolves a short, otherwise ambiguous whole occupation. */
    private const array TECHNOLOGY = [
        'solution architect' => 'architect_it', 'solutions architect' => 'architect_it',
        'enterprise architect' => 'architect_it', 'technical architect' => 'architect_it',
        'security architect' => 'architect_it', 'integration architect' => 'architect_it',
        'developer' => 'software_engineer', 'ontwikkelaar' => 'software_engineer', 'développeur' => 'software_engineer',
        'security engineer' => 'security_specialist', 'security analyst' => 'security_specialist',
        'security consultant' => 'cybersecurity_consultant', 'support engineer' => 'it_support',
        'technical lead' => 'it_lead', 'tech lead' => 'it_lead', 'test analyst' => 'software_tester',
        'application specialist' => 'application_manager', 'incident manager' => 'incident_manager',
        'software dev' => 'software_engineer', 'lead developer' => 'software_engineer',
        'service desk engineer' => 'it_support', 'first line support' => 'it_support',
        'helpdesk' => 'it_support', 'service desk' => 'it_support', 'qa engineer' => 'software_tester',
        'qa tester' => 'software_tester', 'qa analyst' => 'software_tester',
    ];

    /** @return array{role:?string,family:?string,seniority:?string} */
    public static function classify(#[SensitiveParameter] ?string $title, string $country, ?string $sector, ?string $assigned): array
    {
        $roles = Roles::all();
        $role = $assigned !== 'other' && isset($roles[$assigned]) ? $assigned : null;
        $safe = $title !== null && mb_check_encoding($title, 'UTF-8') && mb_strlen($title) <= 140
            && ! preg_match('~(?:@|https?:|www\.|\d{5}|[\r\n<>])~iu', $title);
        $name = $safe ? self::normalise($title) : '';
        if (preg_match('~^(?:former|previously|not|ex|geen|no|was|used to|aspiring) ~', $name)) {
            $name = '';
        }
        $seniority = self::level($name);
        $job = self::occupation($name);
        if ($role === null && $job !== '') {
            $role = self::match($job, $country, $sector);
        }
        $family = $roles[$role][0] ?? self::family($job);

        return compact('role', 'family', 'seniority');
    }

    /** No new role comes from prose. Require two independent occupational signals
     * from the job description and no competing family in the reported title. */
    public static function describedFamily(#[SensitiveParameter] ?string $title, #[SensitiveParameter] ?string $description): ?string
    {
        if (! $description || ! $title || ! mb_check_encoding($description, 'UTF-8')
            || mb_strlen($description) > 1600 || strpbrk($title, '/;|@') !== false
            || preg_match('/\b(?:former|used to|previously|recruit(?:ing|ment)|headhunt|not|never|geen|vroeger|avant|früher)\b/i', $description)) {
            return null;
        }
        $title = self::occupation(self::normalise($title));
        if (! preg_match('~^(?:[a-zéüïè]+ ){0,2}(?:engineer|ingenieur|developer|technician|technieker|technicus|analyst|analist|consultant|specialist|advisor|adviser|adviseur|operator|planner|assistant|assistent|officer|associate|manager|administrator|administrateur|designer|architect|medewerker|controller|technologist|bediende|expert|professional|assistant|executive|agent|coordinator|coördinator|teamleider|verantwoordelijke|directeur|lead|director)$~uD', $title)) {
            return null;
        }
        $description = self::normalise($description);
        $hits = [];
        foreach ([
            'technology' => ['software|website|webapp|backend|front ?end|database|data pipelines|infrastructure as code|web application|rest api|kubernetes|aws|azure|it systems|cloud infrastructure|websites|applicaties|softwareontwikkeling|logiciel', 'code|coding|programming|developer|development|develop|scripting|programmeren|python|java|c#|javascript|php|typescript|sql|terraform|devops|software engineer|programmeer|systeembeheer|développement'],
            'finance' => ['accounting|bookkeeping|financial statements|tax returns|mortgages|investments|insurance|boekhouding|boekhouden|financiële|fiscaliteit|comptabilité|comptes annuels', 'audit|journal entries|financial reporting|balance sheet|invoices|annual accounts|taxes|credit risk|claims|loans|facturen|jaarrekening|btw aangifte|comptable'],
            'engineering' => ['mechanical|electrical|electronic circuits|electromechanical|automation|mechanical systems|civil engineering|industriële|elektrische|elektromechanica|bouwkundige|mécanique|électricité', 'design|develop|maintenance|engineering|drawings|equipment|machines|technical drawings|plc|installations|ontwerp|onderhoud|installaties|schema s|conception'],
            'operations' => ['production line|manufacturing plant|production process|factory|production machinery|productielijn|productieproces|productieomgeving|fabrication', 'production planning|operate|operating|operator|process monitoring|process control|quality control|operators|productieplanning|bedienen|bewaken|kwaliteitscontrole|opérateur'],
            'sales' => ['sales|prospecting|prospects|closing deals|customers|leads|verkoop|verkopen|prospectie|vente|commercial', 'revenue|targets|negotiations|cold calling|sales pipeline|sales team|contracts|sales opportunities|offertes|omzet|onderhandelen|klantenportefeuille|chiffre d affaires'],
            'business' => ['human resources|employee relations|recruitment|hr department|personnel|hr services|personeel|personeelszaken|ressources humaines', 'onboarding|payroll|employees|employee benefits|salary processing|salarisadministratie|loonadministratie|medewerkers|werknemers|salariés'],
            'logistics' => ['transport|shipment|freight|logistics|distribution centre|supply chain|warehouses?|vracht|magazijn|logistiek|expédition', 'deliveries|inventory|routing|customs|dispatch|stock management|drivers|orders|planning|voorraad|chauffeurs|zendingen|leveringen|douane'],
            'health' => ['hospital|nursing|medical care|nurses|ziekenhuis|verpleging|zorgverlening|hôpital|infirmier', 'patients|patient care|clinical care|therapy|medication|patiënten|verzorgen|behandeling|soins'],
            'education' => ['school|college|university|university of applied sciences|hogeschool|universiteit|école|université', 'teaching|teach|pupils|lesson plans|lectures|lesgeven|les geven|leerlingen|doceren|enseigner|élèves'],
        ] as $family => [$subject, $task]) {
            if (preg_match('~\b(?:'.$subject.')\b~u', $description) && preg_match('~\b(?:'.$task.')\b~u', $description)) {
                $hits[] = $family;
            }
        }
        if (count($hits) !== 1) {
            return null;
        }
        foreach (self::FAMILIES as $other => $pattern) {
            if ($other !== $hits[0] && preg_match('~(?:^| )(?:'.$pattern.')(?: |$)~u', $title)) {
                return null;
            }
        }

        return $hits[0];
    }

    private static function normalise(string $name): string
    {
        return trim(preg_replace('/\s+/u', ' ', str_replace(
            ['‐', '–', '—', '‑', '_', '-', '’'], [' ', ' ', ' ', ' ', ' ', ' ', "'"], LegacyAliases::fold($name)
        )));
    }

    private static function level(string $name): ?string
    {
        if (preg_match('~[/+;,]|\b(?:and|en|et|und)\b~u', $name)) {
            return null;
        }
        $levels = [];
        foreach ([
            'junior' => 'junior|jr\.?', 'mid' => 'medior|mid level|mid', 'senior' => 'senior|sr\.?',
            'lead' => 'team ?lead(?:er)?|teamleider|lead|ploegleider',
            'director' => 'director|directeur|directrice',
        ] as $level => $variants) {
            if (preg_match('~^(?:'.$variants.')(?: |$)| (?:'.$variants.')$| \((?:'.$variants.')\)$~uD', $name)) {
                $levels[$level] = true;
            }
        }
        if (preg_match('/^(?:c[eftimo]o|chief (?:executive|financial|technology|information|marketing|operating) officer)$/D', $name)) {
            return 'executive';
        }
        if ($name === 'manager' || in_array($name, ['people manager', 'team manager', 'department manager'], true)) {
            return 'manager';
        }

        return count($levels) === 1 ? array_key_first($levels) : null;
    }

    private static function occupation(string $name): string
    {
        $grade = '(?:sr\.?|jr\.?|senior|junior|medior|mid level|mid|principal|staff)';
        $name = preg_replace('/^'.$grade.' +| +'.$grade.'$| +\('.$grade.'\)$/uD', '', $name);

        return trim($name);
    }

    private static function match(string $job, string $country, ?string $sector): ?string
    {
        static $titles = null;
        if ($titles === null) {
            $titles = [];
            foreach (RoleTitles::ACCEPTED as $key => $forms) {
                foreach ($forms as $form) {
                    $titles[self::normalise($form)][$key] = true;
                }
            }
        }
        $codes = $titles[$job] ?? [];
        if (count($codes) === 1) {
            return array_key_first($codes);
        }
        if ($codes !== []) {
            return null;
        }
        $exact = ReportedFacets::map(['jobTitle' => $job], $country)['role'] ?? null;
        if ($exact !== null) {
            return $exact;
        }
        if ($sector === 'technology') {
            return self::TECHNOLOGY[$job] ?? null;
        }

        return null;
    }

    private static function family(string $name): ?string
    {
        if ($name === '' || preg_match('~(?:^| )(?:former|previously|not|ex|geen|no|was|used to|aspiring|student|trainee)(?: |$)|[;]~u', $name)) {
            return null;
        }
        $name = trim(preg_replace('~[^\p{L}0-9]+~u', ' ', $name));
        $families = [];
        foreach (self::FAMILIES as $key => $pattern) {
            if (preg_match('~(?:^| )(?:'.$pattern.')(?: |$)~u', $name)) {
                $families[] = $key;
            }
        }

        if ($families === [] && preg_match('~^(?:team ?lead(?:er)?|teamleider|people manager|business manager|team manager|head of department|department manager|project specialist|project worker|executive assistant|assistant manager|assistent manager)$~', $name)) {
            return 'business';
        }

        return count($families) === 1 ? $families[0] : null;
    }
}
