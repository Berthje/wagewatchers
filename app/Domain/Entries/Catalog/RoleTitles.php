<?php

declare(strict_types=1);

namespace App\Domain\Entries\Catalog;

/** Controlled whole-job equivalents. Longer search suggestions never make a match by themselves. */
final class RoleTitles
{
    public const array ADDITIONAL = [
        'ai_engineer' => ['technology', ['AI engineer', 'AI-ingenieur', 'Ingénieur en IA', 'KI-Ingenieur'], []],
        'data_architect' => ['technology', ['Data architect', 'Data-architect', 'Architecte de données', 'Datenarchitekt'], []],
        'data_consultant' => ['technology', ['Data consultant', 'Dataconsultant', 'Consultant en données', 'Datenberater'], []],
        'it_specialist' => ['technology', ['IT specialist', 'IT-specialist', 'Spécialiste informatique', 'IT-Spezialist'], []],
        'it_analyst' => ['technology', ['IT analyst', 'IT-analist', 'Analyste informatique', 'IT-Analyst'], []],
        'it_lead' => ['technology', ['Technical lead in IT', 'Technisch teamleider IT', 'Responsable technique informatique', 'Technische Teamleitung IT'], []],
        'data_specialist' => ['technology', ['Data specialist', 'Dataspecialist', 'Spécialiste des données', 'Datenspezialist'], []],
        'software_consultant' => ['technology', ['Software systems consultant', 'Consultant softwaresystemen', 'Consultant en systèmes logiciels', 'Softwaresystemberater'], []],
        'policy_adviser' => ['legal', ['Policy adviser', 'Beleidsadviseur', 'Conseiller en politiques publiques', 'Politikberater'], []],
        'public_affairs_specialist' => ['legal', ['Public affairs specialist', 'Specialist public affairs', 'Spécialiste des affaires publiques', 'Public-Affairs-Spezialist'], []],
        'safety_adviser' => ['engineering', ['Workplace safety adviser', 'Preventieadviseur', 'Conseiller en prévention', 'Fachkraft für Arbeitssicherheit'], []],
        'reliability_engineer' => ['engineering', ['Reliability engineer', 'Betrouwbaarheidsingenieur', 'Ingénieur fiabilité', 'Zuverlässigkeitsingenieur'], []],
        'service_engineer' => ['engineering', ['Service engineer', 'Service-ingenieur', 'Ingénieur de maintenance', 'Serviceingenieur'], []],
        'site_engineer' => ['engineering', ['Site engineer', 'Werfingenieur', 'Ingénieur de chantier', 'Bauingenieur vor Ort'], []],
        'maintenance_manager' => ['operations', ['Maintenance manager', 'Onderhoudsmanager', 'Responsable de maintenance', 'Instandhaltungsleitung'], []],
        'quality_manager' => ['operations', ['Quality manager', 'Kwaliteitsmanager', 'Responsable qualité', 'Qualitätsleitung'], []],
        'production_planner' => ['operations', ['Production planner', 'Productieplanner', 'Planificateur de production', 'Produktionsplaner'], []],
        'project_assistant' => ['business', ['Project assistant', 'Projectassistent', 'Assistant de projet', 'Projektassistenz'], []],
        'operations_specialist' => ['operations', ['Operations specialist', 'Specialist bedrijfsvoering', 'Spécialiste des opérations', 'Betriebsspezialist'], []],
        'finance_assistant' => ['finance', ['Finance assistant', 'Financieel assistent', 'Assistant financier', 'Finanzassistenz'], []],
        'pricing_analyst' => ['finance', ['Pricing analyst', 'Prijsanalist', 'Analyste tarifaire', 'Preisanalyst'], []],
        'audit_manager' => ['finance', ['Audit manager', 'Auditmanager', 'Responsable d’audit', 'Prüfungsleitung'], []],
        'research_scientist' => ['education', ['Research scientist', 'Wetenschappelijk onderzoeker', 'Scientifique de recherche', 'Wissenschaftliche Forschung'], []],
        'logistics_manager' => ['logistics', ['Logistics manager', 'Logistiek manager', 'Responsable logistique', 'Logistikleitung'], []],
        'insurance_adviser' => ['finance', ['Insurance adviser', 'Verzekeringsadviseur', 'Conseiller en assurances', 'Versicherungsberater'], []],
        'sales_specialist' => ['sales', ['Sales specialist', 'Verkoopspecialist', 'Spécialiste des ventes', 'Vertriebsspezialist'], []],
        'it_functional_consultant' => ['technology', ['Functional consultant', 'Functioneel consultant', 'Consultant fonctionnel', 'Fachberater für IT-Anwendungen'], []],
        'application_support' => ['technology', ['Application support specialist', 'Medewerker applicatieondersteuning', 'Spécialiste du support applicatif', 'Anwendungssupport'], []],
        'network_administrator' => ['technology', ['Network administrator', 'Netwerkbeheerder', 'Administrateur réseau', 'Netzwerkadministrator'], []],
        'game_developer' => ['technology', ['Game developer', 'Gameontwikkelaar', 'Développeur de jeux vidéo', 'Spieleentwickler'], []],
        'modern_workplace_engineer' => ['technology', ['Digital workplace engineer', 'Digital workplace-ingenieur', 'Ingénieur poste de travail', 'Digital-Workplace-Ingenieur'], []],
        'safety_manager' => ['engineering', ['Health, safety and environment manager', 'Manager veiligheid en milieu', 'Responsable hygiène, sécurité et environnement', 'Leitung Arbeitssicherheit und Umwelt'], []],
        'product_engineer' => ['engineering', ['Product engineer', 'Productingenieur', 'Ingénieur produit', 'Produktingenieur'], []],
        'field_engineer' => ['engineering', ['Field engineer', 'Ingenieur buitendienst', 'Ingénieur de terrain', 'Außendienstingenieur'], []],
        'calibration_engineer' => ['engineering', ['Calibration engineer', 'Kalibratie-ingenieur', 'Ingénieur étalonnage', 'Kalibrierungsingenieur'], []],
        'service_technician' => ['trades', ['Service technician', 'Servicetechnieker', 'Technicien de service', 'Servicetechniker'], []],
        'technical_writer' => ['creative', ['Technical writer', 'Technisch schrijver', 'Rédacteur technique', 'Technischer Redakteur'], []],
        'research_chemist' => ['education', ['Research chemist', 'Onderzoeker chemie', 'Chimiste de recherche', 'Forschungschemiker'], []],
        'scientist' => ['education', ['Scientist', 'Wetenschapper', 'Scientifique', 'Wissenschaftler'], []],
        'research_assistant' => ['education', ['Research assistant', 'Onderzoeksassistent', 'Assistant de recherche', 'Forschungsassistenz'], []],
        'regulatory_affairs' => ['business', ['Regulatory affairs specialist', 'Specialist regelgeving', 'Spécialiste des affaires réglementaires', 'Spezialist für regulatorische Angelegenheiten'], []],
        'compliance_manager' => ['business', ['Compliance manager', 'Compliancemanager', 'Responsable conformité', 'Compliance-Manager'], []],
        'account_coordinator' => ['sales', ['Account coordinator', 'Accountcoördinator', 'Coordinateur de comptes', 'Kundenkoordinator'], []],
        'admin_support' => ['business', ['Administrative support officer', 'Administratief ondersteuner', 'Agent de soutien administratif', 'Sachbearbeiter Verwaltung'], []],
        'operations_analyst' => ['operations', ['Operations analyst', 'Operationeel analist', 'Analyste des opérations', 'Betriebsanalyst'], []],
        'digital_consultant' => ['business', ['Digital consultant', 'Digitaal consultant', 'Consultant numérique', 'Digitalberater'], []],
        'change_consultant' => ['business', ['Change consultant', 'Veranderingsconsultant', 'Consultant en conduite du changement', 'Change-Berater'], []],
        'funding_specialist' => ['finance', ['Funding specialist', 'Financieringsspecialist', 'Spécialiste du financement', 'Finanzierungsspezialist'], []],
        'transfer_pricing' => ['finance', ['Transfer pricing specialist', 'Specialist verrekenprijzen', 'Spécialiste prix de transfert', 'Verrechnungspreisspezialist'], []],
        'billing_analyst' => ['finance', ['Billing analyst', 'Facturatieanalist', 'Analyste facturation', 'Abrechnungsanalyst'], []],
        'communications_officer' => ['creative', ['Communications officer', 'Communicatiemedewerker', 'Chargé de communication', 'Kommunikationsreferent'], []],
        'communications_manager' => ['creative', ['Communications manager', 'Communicatiemanager', 'Responsable communication', 'Kommunikationsleitung'], []],
        'ux_researcher' => ['creative', ['UX researcher', 'UX-onderzoeker', 'Chercheur UX', 'UX-Forscher'], []],
        'ambulance_worker' => ['health', ['Ambulance worker', 'Hulpverlener-ambulancier', 'Ambulancier', 'Rettungssanitäter'], []],
        'team_coach' => ['business', ['Team coach', 'Teamcoach', 'Coach d’équipe', 'Teamcoach'], []],
        'property_manager' => ['business', ['Property manager', 'Vastgoedbeheerder', 'Gestionnaire immobilier', 'Immobilienverwalter'], []],
        'incident_manager' => ['technology', ['IT incident manager', 'IT-incidentmanager', 'Gestionnaire d’incidents informatiques', 'IT-Vorfallsmanager'], []],
        'control_engineer' => ['engineering', ['Control engineer', 'Regeltechnisch ingenieur', 'Ingénieur en régulation', 'Regelungsingenieur'], []],
        'bim_specialist' => ['engineering', ['BIM specialist', 'BIM-specialist', 'Spécialiste BIM', 'BIM-Spezialist'], []],
        'pricing_manager' => ['finance', ['Pricing manager', 'Prijsmanager', 'Responsable tarification', 'Preismanager'], []],
        'freight_planner' => ['logistics', ['Transport dispatcher', 'Transportdispatcher', 'Répartiteur transport', 'Transportdisponent'], []],
        'lab_research' => ['education', ['Laboratory researcher', 'Laboratoriumonderzoeker', 'Chercheur de laboratoire', 'Laborforscher'], []],
        'associate_professor' => ['education', ['Associate professor', 'Hoofddocent', 'Professeur associé', 'Assoziierter Professor'], []],
        'quality_supervisor' => ['operations', ['Quality supervisor', 'Supervisor kwaliteit', 'Superviseur qualité', 'Aufsicht Qualität'], []],
        'change_manager' => ['business', ['Change manager', 'Verandermanager', 'Responsable du changement', 'Change-Manager'], []],
    ];

    public const array ACCEPTED = [
        'software_engineer' => [
            'salesforce developer', 'sap developer', 'abap developer', 'sap abap developer', 'sql developer',
            'd365 developer', 'dynamics 365 developer', 'microsoft dynamics developer',
            'power platform developer', 'sharepoint developer', 'web application engineer', 'analist programmeur',
            'programmeur analist', 'programmeur analyste', 'developer software', 'programmeur ontwikkelaar',
            'backend dev', 'full stack dev', 'front end dev', 'front end software dev', 'front end webdeveloper',
            'programmer analyst', 'embedded systems developer', 'java software engineer', 'webontwikkelaar',
            'développeur full stack', 'développeur java', 'microsoft dynamics 365 business central developer',
            'microsoft business central developer', 'dot net developer', 'developer .net', '.net ontwikkelaar',
            'software developer .net core', 'senior software engineer .net', 'developer java', 'php ontwikkelaar',
            'back end web developer', 'java ontwikkelaar', 'fullstack software engineer', 'mobile engineer ios',
            'mobile engineer android', 'front end developer react', 'software engineer backend .net',
            'software engineer c#', 'full stack engineer java', 'frontend software development engineer',
        ],
        'architect_it' => [
            'application architect', 'cloud solution architect', 'it infrastructure architect',
            'infrastructure architect', 'software solution architect', 'cloud infrastructure architect',
            'software systems architect', 'sap solution architect', 'business solution architect it',
            'sap architect', 'information technology architect', 'application solution architect',
            'it architect solutions', 'data platform architect', 'enterprise solution architect',
            'software architect consultant',
        ],
        'cloud_engineer' => [
            'cloud specialist', 'cloud consultant engineer', 'cloud infrastructure specialist',
            'public cloud engineer', 'microsoft azure engineer', 'site reliability engineering specialist',
            'devops cloud engineer', 'devsecops specialist', 'cloud and devops engineer',
            'azure devops specialist', 'devops platform engineer', 'systems cloud engineer',
        ],
        'solutions_consultant' => [
            'sap functional specialist', 'functional erp consultant', 'erp consultant functional',
            'sap application consultant', 'application consultant erp', 'functional solution consultant',
            'functional consultant sap', 'functional consultant erp', 'sap implementation consultant',
        ],
        'it_consultant' => [
            'software implementation specialist', 'erp specialist', 'ict specialist consultant',
            'sap technology consultant', 'it consultant functional', 'cloud consultant',
            'ict business consultant', 'business it consultant', 'technical software consultant',
            'digital technology consultant', 'crm consultant', 'it consultant software',
            'erp technical consultant', 'it transformation consultant', 'ict consultant software',
            'microsoft consultant', 'azure consultant', 'sap expert', 'it functional consultant',
            'information management consultant', 'network consultant', 'ict integration consultant',
            'application consultant', 'it solutions consultant', 'erp consultant sap', 'it consulting specialist',
            'it integration consultant', 'it business application consultant', 'technology consulting specialist',
            'implementation consultant it', 'ict implementation consultant', 'consultant it', 'consultant ict',
        ],
        'it_support' => [
            'technical support it', 'it service desk agent', 'service desk analyst', '1st line it support',
            '2nd line it support', 'it helpdesk specialist', 'it servicedesk engineer', 'it technician support',
            'support engineer it', 'it service desk medewerker', 'ict helpdesk medewerker', 'helpdesk technician',
            'it customer support', 'it support technician', 'software support engineer',
            'application support engineer', 'support engineer ict', 'service desk engineer',
            '1st line support it', '1st line support engineer', 'first line it support', 'ict helpdesk engineer',
            'it helpdesk employee', 'it service desk specialist', 'it service engineer', 'it service support',
            'service desk support engineer', 'service desk support', 'ict support engineer',
            'it customer service engineer',
        ],
        'it_manager' => [
            'head of ict', 'head of information technology', 'it department head', 'it team manager',
        ],
        'security_specialist' => [
            'it security advisor', 'ict security analyst', 'cyber defence analyst',
            'cybersecurity analyst consultant', 'cybersecurity advisor', 'cyber security advisor',
            'security operations center analyst', 'soc engineer', 'cyber security architect',
            'information security architect', 'network security analyst', 'it security expert',
            'application security specialist', 'security analyst it',
        ],
        'network_engineer' => [
            'network support engineer', 'network and systems engineer', 'network systems engineer',
            'system and network engineer', 'systems and network engineer', 'it network specialist',
            'network engineer security', 'network automation engineer', 'network security and systems engineer',
        ],
        'systems_administrator' => [
            'it administrator', 'systems admin', 'it system administrator', 'it systems administrator',
            'windows system administrator', 'linux system administrator', 'ict administrator',
            'system administrator it', 'system and application administrator',
            'application and system administrator', 'infrastructure administrator',
        ],
        'systems_engineer' => [
            'it system engineer support', 'windows systems engineer', 'ict system engineer',
            'system engineer windows', 'systems engineer linux', 'it systems engineering specialist',
            'system engineer linux', 'server engineer', 'system engineer cloud',
        ],
        'software_tester' => [
            'software tester qa', 'qa software tester', 'qa engineer software', 'software qa analyst',
            'quality assurance software tester', 'software quality engineer',
            'software quality assurance specialist',
        ],
        'machine_learning_engineer' => [
            'ai ml engineer', 'ml ai engineer', 'ai and ml engineer', 'machine learning developer',
            'machine learning software engineer', 'applied machine learning engineer', 'ai/ml engineer',
            'ml/ai engineer', 'ai & ml engineer', 'ml and ai engineer', 'ai / ml engineer',
            'ai engineer / ml engineer',
        ],
        'data_analyst' => [
            'data analyst bi', 'data reporting analyst', 'data analytics specialist',
            'business intelligence data analyst', 'data analytics expert', 'database analyst',
            'analyste de données',
        ],
        'bi_developer' => [
            'business intelligence engineer', 'powerbi developer', 'bi engineer',
            'business intelligence developer', 'bi specialist developer',
            'business intelligence developer consultant',
        ],
        'data_engineer' => [
            'data engineering specialist', 'data analytics engineer', 'analytics engineer',
            'data engineer consultant', 'data warehouse specialist', 'data integration developer',
            'data platform specialist', 'big data developer', 'cloud data platform engineer',
            'data engineer azure', 'data solutions engineer', 'data integration specialist',
        ],
        'data_manager' => [
            'data analytics manager', 'data and analytics manager', 'data governance manager',
            'manager data analytics', 'master data manager',
        ],
        'business_analyst' => [
            'business process consultant analyst', 'business analysis specialist', 'business analyst finance',
            'business analyst banking', 'finance business analyst', 'business analyst functional',
            'business and functional analyst', 'functional and business analyst', 'business analyst sap',
            'sap business analyst', 'business consultant analyst', 'business analyst data',
            'business functional analist', 'business & functional analyst', 'functional business analist',
            'business & functional analist', 'functional/business analyst', 'functional / business analyst',
            'business / functional analyst', 'business/functional analyst', 'functioneel business analist',
        ],
        'functional_analyst' => [
            'analyste fonctionnel it', 'functional sap analyst', 'functional application analyst',
            'functioneel it analist', 'functioneel analist it', 'functional analyst sap',
            'sap functional analyst', 'functional analyst consultant', 'functional analyst ict',
            'functional analyst business',
        ],
        'project_manager' => [
            'project manager digital', 'it project lead', 'project manager hvac', 'hvac project manager',
            'project manager automation', 'project manager infrastructure', 'project manager construction',
            'manager projects', 'project manager finance', 'senior projectmanager', 'project manager operations',
            'project management consultant', 'project manager r&d', 'r&d project lead',
            'project manager real estate', 'building project manager', 'project management lead',
            'projectmanager bouw', 'technisch projectmanager', 'project manager it infrastructure',
            'project manager software development', 'sap project manager', 'technische projectleider',
            'construction project leader', 'project leader construction', 'projectleider elektriciteit',
            'projectleider hvac', 'responsable de projet', 'project leader r&d',
            'project manager digital marketing', 'project manager electrical engineering',
            'digital marketing project manager', 'electrical project manager', 'project leader software',
            'projectleider technieken', 'project leader engineering', 'digital project leader',
            'ict project leader', 'it projectleider',
        ],
        'program_manager' => [
            'it program manager', 'program manager it', 'programme manager it', 'program lead', 'programme lead',
            'programme manager',
        ],
        'product_manager' => [
            'it product owner', 'technical product manager', 'product manager it', 'software product owner',
            'product owner it', 'product owner software', 'it product manager', 'product manager software',
            'digital product owner', 'product management specialist', 'product manager digital',
            'business product owner', 'product owner digital', 'erp product owner', 'global product manager',
            'it application owner', 'application product owner', 'it application product owner',
        ],
        'project_engineer' => [
            'electrical project engineer', 'project engineer energy', 'project engineer automation',
            'project engineer electricity', 'project engineer r&d', 'mechanical project engineer',
            'project engineer electrical', 'project engineer industrial automation',
            'automation project engineer', 'projectingenieur elektriciteit', 'project engineer utilities',
            'project engineer production', 'project engineer logistics', 'ingénieur de projets',
            'ingénieur projets', 'ingénieur projet', 'project engineer process', 'project ingenieur technieken',
            'project ingenieur hvac', 'project engineer maintenance', 'project engineer construction',
            'project engineer offshore', 'project engineer mechanical', 'project engineer hvac',
            'project engineer international',
        ],
        'project_officer' => [
            'pmo officer', 'project management officer', 'pmo analyst', 'project support officer',
            'assistant project officer', 'projectmedewerker',
        ],
        'consultant' => [
            'strategy and management consultant', 'business management consultant', 'consultant strategy',
            'business process consultant', 'business transformation consultant',
            'management consulting consultant', 'business advisor consultant', 'management advisor',
            'digital transformation consultant',
        ],
        'team_leader' => [
            'teammanager', 'team manager', 'teamlead operations', 'operations team leader', 'technical teamlead',
            'production team leader', 'team leader production', 'teamleader productie', 'ploegleider',
            'productie teamleader', 'team lead production', 'teamlead support', 'support team lead',
            'team lead support', 'operations team lead', 'teamleider productie', 'shift teamleader',
            'shift team leader', 'teamleader operations', 'teamleider operations', 'shift team lead',
            'team lead maintenance',
        ],
        'account_manager' => [
            'enterprise account manager', 'client account manager', 'global account manager',
            'national account manager', 'international account manager', 'sales account manager',
            'it account manager', 'strategic account manager', 'accountmanager sales',
            'key account manager sales', 'strategic key account manager', 'corporate account manager',
            'technical accountmanager', 'junior accountmanager', 'key accountmanager', 'it key account manager',
            'global key account manager', 'major account manager', 'key account manager',
            'business account manager', 'international key account manager',
        ],
        'sales_manager' => [
            'technical sales manager', 'country sales manager', 'global sales manager', 'sales manager it',
            'it sales manager', 'ict sales manager', 'sales manager ict', 'internal sales team leader',
            'international sales manager', 'area salesmanager', 'teamlead sales', 'manager sales',
        ],
        'sales_engineer' => [
            'inside sales engineer', 'presales engineer', 'pre sales engineer', 'technical presales engineer',
            'technical sales engineer', 'sales support engineer',
        ],
        'marketing_specialist' => [
            'digital marketer', 'digital marketing specialist', 'marketeer', 'online marketeer',
            'digital marketeer', 'marketing officer', 'communication specialist', 'marketing coordinator',
            'marketing consultant', 'content marketer', 'marketing assistant', 'marketing automation specialist',
            'marketing automation consultant',
        ],
        'hr_specialist' => [
            'hr consultant', 'human resources officer', 'hr analyst', 'talent acquisition officer', 'hr adviser',
            'hr recruiter', 'hr administrator', 'human resources advisor', 'hr expert',
            'human resource specialist', 'recruitment officer', 'talent acquisition partner',
            'employee relations advisor', 'hr assistent', 'hr assistant',
        ],
        'payroll_specialist' => [
            'payroll advisor', 'payroll consultant', 'payroll administrator', 'payroll advisor hr',
            'payroll medewerker', 'payrollbeheerder', 'payroll expert', 'payroll advisor consultant',
        ],
        'buyer' => [
            'procurement analyst', 'sourcing specialist', 'purchase officer', 'procurement consultant',
            'procurement expert', 'purchasing specialist', 'tactical buyer', 'project buyer', 'procurement agent',
        ],
        'accountant' => [
            'gl accountant', 'general ledger accountant', 'accountant gl', 'ap accountant', 'general accountant',
            'accountant general ledger', 'accounting officer', 'tax accountant', 'financial accountant',
            'dossierbeheerder accountancy',
        ],
        'auditor' => [
            'audit associate', 'external audit associate', 'audit consultant', 'financial audit associate',
            'internal audit specialist', 'audit and assurance associate',
        ],
        'risk_analyst' => [
            'operational risk analyst', 'risk officer analyst', 'risk management analyst', 'credit analyst',
            'financial risks analyst', 'risk analysis specialist', 'risk analist', 'risk analyst insurance',
        ],
        'controller' => [
            'business unit controller', 'finance controller', 'plant controller', 'commercial controller',
            'financial group controller', 'financial planning controller', 'group business controller',
            'controlling manager finance',
        ],
        'financial_analyst' => [
            'financial planning analyst', 'financial reporting analyst', 'financial analyst fp&a', 'fp&a analyst',
            'fp and a analyst', 'reporting financial analyst',
        ],
        'legal_adviser' => [
            'in house legal counsel', 'legal advisor', 'legal officer', 'jurist', 'juridisch adviseur',
            'conseiller juridique', 'legal consultant', 'legal specialist', 'in house counsel',
        ],
        'lawyer' => [
            'lawyer associate', 'corporate lawyer', 'attorney at law', 'advocaat medewerker', 'advocaat stagiair',
        ],
        'laboratory_technician' => [
            'lab analyst', 'laboratory analyst', 'laboratoriumtechnoloog', 'laboratorium analist',
            'laboratoriumtechnicus', 'lab analist', 'laborant chemie', 'laboratoriumtechnieker',
            'r&d laboratory technician', 'r&d lab technician',
        ],
        'clinical_research_associate' => [
            'clinical trial associate', 'clinical study monitor', 'clinical research monitor',
        ],
        'process_operator' => [
            'production process operator', 'proces operator chemie', 'chemical plant operator',
            'chemisch procesoperator', 'process operator production', 'procesoperator productie',
        ],
        'production_worker' => [
            'productie operator', 'productieoperator', 'production operator', 'operator productie',
            'machine operator production', 'production technician', 'productie medewerker', 'assembly worker',
        ],
        'quality_specialist' => [
            'quality assurance specialist', 'quality assurance officer', 'qc analyst', 'qa specialist',
            'quality officer', 'quality assurance associate', 'quality control officer',
            'quality operations specialist', 'operations quality specialist', 'qc analist',
            'quality specialist operations', 'quality assurance analyst',
        ],
        'validation_engineer' => [
            'qualification engineer', 'qualification validation engineer', 'product validation engineer',
            'computer system validation engineer', 'validation specialist',
        ],
        'engineering_designer' => [
            'electrical design engineer', 'mechanical designer engineer', 'design engineer mechanical',
            'mechanical design engineer',
        ],
        'development_engineer' => [
            'product engineer development', 'product development engineer', 'r&d development engineer',
        ],
        'rd_engineer' => [
            'r d engineer', 'research and development engineer', 'research engineer r d', 'r&d design engineer',
            'r&d mechanical engineer', 'ai r&d engineer',
        ],
        'automation_engineer' => [
            'control systems engineer', 'plc software developer', 'industrial automation consultant',
            'industrial automation specialist', 'industrial automation programmer', 'automation engineer plc',
            'electrical automation engineer',
        ],
        'maintenance_technician' => [
            'technician maintenance', 'onderhoudstechnicus', 'field service technician',
            'electrical technician maintenance', 'service technician maintenance', 'storingstechnieker',
            'storingstechnicus', 'storingstechnieker onderhoud', 'onderhoudstechnieker mechanica',
            'maintenance technician', 'onderhoudstechnieker',
        ],
        'civil_engineer' => [
            'structural engineer', 'structural design engineer', 'road engineer', 'civil structural engineer',
        ],
        'technical_support_engineer' => [
            'customer support engineer', 'product support engineer', 'application support engineer technical',
            'customer technical support engineer', 'after sales support engineer',
        ],
        'technical_consultant' => [
            'technical advisor', 'technical adviser', 'technical expert consultant', 'technisch adviseur',
        ],
        'researcher' => [
            'postdoctoral fellow', 'postdoctoral scientist', 'scientific researcher',
            'postdoctoral research fellow', 'doctor onderzoeker', 'postdoctoraal onderzoeker',
            'post doctoral researcher', 'research associate', 'scientific research associate',
            'research specialist',
        ],
        'teacher' => [
            'teacher secondary education', 'leerkracht secundair onderwijs', 'leraar secundair onderwijs',
            'leerkracht lager onderwijs', 'leerkracht basisonderwijs', 'primary teacher', 'secondary teacher',
        ],
        'lecturer' => [
            'university lecturer', 'docent hogeschool',
        ],
        'supply_chain_specialist' => [
            'supply chain expert', 'supply chain consultant', 'supply chain coordinator', 'supply chain analyst',
            'logistics specialist', 'logistics analyst',
        ],
        'logistics_planner' => [
            'logistic planner', 'operational transport planner', 'logistiek planner', 'transport planner',
            'supply planner', 'demand planner', 'demand planning specialist', 'demand planning analyst',
        ],
        'ux_designer' => [
            'ux lead', 'ui designer', 'ui ux designer', 'ux ui designer', 'ux designer ui',
            'user interface designer', 'interaction designer', 'ux researcher designer',
        ],
        'esco_2149_2' => [
            'applications engineer',
        ],
        'esco_2152_1_1' => [
            'computer hardware engineer', 'hardware development engineer', 'electronic hardware engineer',
        ],
        'esco_3321_3' => [
            'underwriter', 'insurance underwriting specialist', 'associate underwriter',
            'onderschrijver verzekeringen', 'underwriter insurance',
        ],
        'esco_1324_8' => [
            'supply chain lead', 'head of supply chain',
        ],
        'esco_4416_1' => [
            'personeelsassistent', 'human resources assistant',
        ],
        'esco_2149_2_1' => [
            'calculation engineer', 'calculatie ingenieur', 'calculatieingenieur',
        ],
        'esco_3315_3' => [
            'claims handler insurance', 'verzekeringen schadebeheerder', 'claims administrator insurance',
            'claims officer insurance',
        ],
        'esco_1219_4' => [
            'department head', 'head of department', 'department manager', 'afdelingshoofd', 'afdelingsmanager',
            'division manager', 'divisiemanager', 'head of division',
        ],
        'esco_1330_5' => [
            'it operations manager', 'ict operations manager',
        ],
        'esco_2619_4' => [
            'dpo data protection officer', 'gdpr data protection officer', 'data protection officer dpo',
        ],
        'esco_2145_1' => [
            'chemical engineer', 'chemical engineering specialist', 'chemisch ingenieur',
        ],
        'ai_engineer' => [
            'ai engineer', 'ai-ingenieur', 'ingénieur en ia', 'ki-ingenieur', 'artificial intelligence engineer',
            'ai developer', 'ingénieur intelligence artificielle', 'ai solution engineer', 'ai software engineer',
            'machine intelligence engineer', 'ai systems engineer',
        ],
        'data_architect' => [
            'data architect', 'data-architect', 'architecte de données', 'datenarchitekt', 'dataarchitect',
            'data solution architect', 'cloud data architect', 'enterprise data architect',
        ],
        'data_consultant' => [
            'data consultant', 'dataconsultant', 'consultant en données', 'datenberater', 'analytics consultant',
            'data analytics consultant', 'bi consultant', 'data & analytics consultant',
            'business intelligence consultant', 'data and bi consultant', 'data & bi consultant',
            'data / bi consultant', 'bi data consultant',
        ],
        'it_specialist' => [
            'it specialist', 'it-specialist', 'spécialiste informatique', 'it-spezialist', 'ict specialist',
            'it expert', 'it officer', 'ict expert', 'ict officer', 'informaticus',
        ],
        'it_analyst' => [
            'it analyst', 'it-analist', 'analyste informatique', 'it-analyst', 'ict analyst',
            'application analyst', 'applications analyst', 'system analyst', 'systems analyst',
            'it systems analyst', 'it application analyst', 'ict analist', 'it analist', 'systeemanalist',
            'it solution analyst', 'functional information analyst',
        ],
        'it_lead' => [
            'technical lead in it', 'technisch teamleider it', 'responsable technique informatique',
            'technische teamleitung it', 'it lead', 'ict lead', 'software engineering lead', 'software tech lead',
            'it teamlead', 'it technical lead', 'software team lead', 'ict teamlead',
            'teamlead software development', 'teamlead it support', 'software development teamlead',
            'it support teamlead', 'software development team lead',
        ],
        'data_specialist' => [
            'data specialist', 'dataspecialist', 'spécialiste des données', 'datenspezialist',
            'data quality specialist', 'data governance specialist', 'master data specialist',
        ],
        'software_consultant' => [
            'software systems consultant', 'consultant softwaresystemen', 'consultant en systèmes logiciels',
            'softwaresystemberater', 'software solution consultant', 'enterprise software consultant',
        ],
        'policy_adviser' => [
            'policy adviser', 'beleidsadviseur', 'conseiller en politiques publiques', 'politikberater',
            'policy advisor', 'policy consultant', 'policy analyst', 'public policy advisor', 'beleidsmedewerker',
            'public policy officer', 'adviseur beleid', 'conseiller politique',
        ],
        'public_affairs_specialist' => [
            'public affairs specialist', 'specialist public affairs', 'spécialiste des affaires publiques',
            'public-affairs-spezialist', 'public affairs expert', 'public affairs advisor',
            'eu public affairs consultant', 'public affairs consultant', 'public affairs officer',
        ],
        'safety_adviser' => [
            'workplace safety adviser', 'preventieadviseur', 'conseiller en prévention',
            'fachkraft für arbeitssicherheit', 'prevention advisor', 'prevention adviser', 'preventie adviseur',
            'safety advisor', 'health and safety advisor', 'ehs advisor', 'hse advisor', 'safety officer',
            'ehs officer', 'hse officer',
        ],
        'esco_2149_2_7' => [
            'quality engineer', 'kwaliteitsingenieur', 'ingénieur qualité', 'qualitätsingenieur',
            'quality assurance engineer', 'quality control engineer', 'supplier quality engineer',
            'quality ingenieur',
        ],
        'reliability_engineer' => [
            'reliability engineer', 'betrouwbaarheidsingenieur', 'ingénieur fiabilité',
            'zuverlässigkeitsingenieur', 'reliability and maintenance engineer',
            'maintenance and reliability engineer',
        ],
        'service_engineer' => [
            'service engineer', 'service-ingenieur', 'ingénieur de maintenance', 'serviceingenieur',
            'service ingenieur', 'technical service engineer', 'support service engineer',
        ],
        'site_engineer' => [
            'site engineer', 'werfingenieur', 'ingénieur de chantier', 'bauingenieur vor ort', 'werf ingenieur',
            'construction site engineer',
        ],
        'maintenance_manager' => [
            'maintenance manager', 'onderhoudsmanager', 'responsable de maintenance', 'instandhaltungsleitung',
            'plant maintenance manager', 'onderhoudsverantwoordelijke',
        ],
        'quality_manager' => [
            'quality manager', 'kwaliteitsmanager', 'responsable qualité', 'qualitätsleitung',
            'quality assurance manager', 'quality control manager', 'quality systems manager', 'qa manager',
            'kwaliteitsverantwoordelijke',
        ],
        'production_planner' => [
            'production planner', 'productieplanner', 'planificateur de production', 'produktionsplaner',
            'productie planner', 'manufacturing planner', 'production scheduler',
        ],
        'project_assistant' => [
            'project assistant', 'projectassistent', 'assistant de projet', 'projektassistenz',
            'project administrator', 'project support assistant', 'project management assistant',
        ],
        'operations_specialist' => [
            'operations specialist', 'specialist bedrijfsvoering', 'spécialiste des opérations',
            'betriebsspezialist', 'operational specialist', 'business operations specialist',
        ],
        'esco_3313_1' => [
            'accounting assistant', 'boekhoudkundig assistent', 'assistant comptable', 'buchhaltungsassistenz',
            'assistant accountant', 'accounts assistant', 'assistant boekhouder',
        ],
        'finance_assistant' => [
            'finance assistant', 'financieel assistent', 'assistant financier', 'finanzassistenz',
            'financial assistant', 'finance administrator', 'financial administrator', 'finance officer',
        ],
        'pricing_analyst' => [
            'pricing analyst', 'prijsanalist', 'analyste tarifaire', 'preisanalyst', 'pricing specialist',
            'pricing officer', 'pricing expert',
        ],
        'audit_manager' => [
            'audit manager', 'auditmanager', 'responsable d’audit', 'prüfungsleitung', 'internal audit manager',
            'external audit manager', 'manager audit',
        ],
        'research_scientist' => [
            'research scientist', 'wetenschappelijk onderzoeker', 'scientifique de recherche',
            'wissenschaftliche forschung', 'r&d scientist', 'research and development scientist',
        ],
        'esco_1212_2' => [
            'human resources manager', 'hr-manager', 'responsable des ressources humaines', 'personalleitung',
            'hr manager', 'human resource manager', 'manager hr',
        ],
        'logistics_manager' => [
            'logistics manager', 'logistiek manager', 'responsable logistique', 'logistikleitung',
            'logistics team manager', 'logistics lead', 'logistiek verantwoordelijke',
        ],
        'insurance_adviser' => [
            'insurance adviser', 'verzekeringsadviseur', 'conseiller en assurances', 'versicherungsberater',
            'insurance advisor', 'insurance consultant', 'adviseur verzekeringen',
        ],
        'sales_specialist' => [
            'sales specialist', 'verkoopspecialist', 'spécialiste des ventes', 'vertriebsspezialist',
            'sales advisor', 'sales adviser', 'commercial advisor', 'inside sales specialist',
            'technical sales specialist',
        ],
        'esco_1324_8_2' => [
            'purchasing manager', 'aankoopmanager', 'responsable achats', 'einkaufsleitung',
            'procurement manager', 'purchase manager', 'procurement lead', 'sourcing manager', 'purchasing lead',
            'aankoopverantwoordelijke',
        ],
        'esco_2512_2' => [
            'software analyst', 'softwareanalist', 'analyste logiciel', 'softwareanalyst', 'analyst developer',
            'developer analyst', 'software analyst developer', 'software analyst engineer',
            'analiste développeur', 'analyste développeur', 'analist ontwikkelaar',
            'software application analyst', 'analyst programmer',
        ],
        'it_functional_consultant' => [
            'functional consultant', 'functioneel consultant', 'consultant fonctionnel',
            'fachberater für it-anwendungen', 'functioneel consulent', 'consultante fonctionnelle',
            'functioneel consultant ict', 'functional ict consultant',
        ],
        'application_support' => [
            'application support specialist', 'medewerker applicatieondersteuning',
            'spécialiste du support applicatif', 'anwendungssupport', 'application support',
            'application support agent', 'applicatieondersteuning', 'applicatie support', 'applications support',
            'support applicatif', 'application support analyst', 'application support officer',
        ],
        'network_administrator' => [
            'network administrator', 'netwerkbeheerder', 'administrateur réseau', 'netzwerkadministrator',
            'network admin', 'netwerk administrator', 'systems and network administrator',
            'network and systems administrator',
        ],
        'game_developer' => [
            'game developer', 'gameontwikkelaar', 'développeur de jeux vidéo', 'spieleentwickler',
            'game programmer', 'video game developer', 'games developer', 'game engineer',
        ],
        'modern_workplace_engineer' => [
            'digital workplace engineer', 'digital workplace-ingenieur', 'ingénieur poste de travail',
            'digital-workplace-ingenieur', 'modern workplace engineer', 'modern workplace specialist',
            'workplace engineer it', 'digital workplace specialist', 'microsoft 365 engineer',
        ],
        'safety_manager' => [
            'health, safety and environment manager', 'manager veiligheid en milieu',
            'responsable hygiène, sécurité et environnement', 'leitung arbeitssicherheit und umwelt',
            'ehs manager', 'hse manager', 'health safety and environment manager',
            'environmental health and safety manager', 'health safety and environmental manager',
        ],
        'product_engineer' => [
            'product engineer', 'productingenieur', 'ingénieur produit', 'produktingenieur',
            'product engineering specialist', 'product ingenieur', 'product applications engineer',
        ],
        'esco_2142_1_2' => [
            'construction engineer', 'bouwingenieur', 'ingénieur en construction', 'ingenieur für bauwesen',
            'building engineer', 'construction engineering specialist',
        ],
        'field_engineer' => [
            'field engineer', 'ingenieur buitendienst', 'ingénieur de terrain', 'außendienstingenieur',
            'field operations engineer', 'on site field engineer',
        ],
        'calibration_engineer' => [
            'calibration engineer', 'kalibratie-ingenieur', 'ingénieur étalonnage', 'kalibrierungsingenieur',
            'metrology engineer', 'calibratie ingenieur', 'r&d engineer metrology',
        ],
        'service_technician' => [
            'service technician', 'servicetechnieker', 'technicien de service', 'servicetechniker',
            'service technieker', 'servicetechnicus',
        ],
        'technical_writer' => [
            'technical writer', 'technisch schrijver', 'rédacteur technique', 'technischer redakteur',
            'technical author', 'technical documentation writer',
        ],
        'research_chemist' => [
            'research chemist', 'onderzoeker chemie', 'chimiste de recherche', 'forschungschemiker',
            'r&d chemist', 'research and development chemist', 'r d chemist',
        ],
        'scientist' => [
            'scientist', 'wetenschapper', 'scientifique', 'wissenschaftler', 'scientific specialist',
            'associate scientist', 'staff scientist',
        ],
        'research_assistant' => [
            'research assistant', 'onderzoeksassistent', 'assistant de recherche', 'forschungsassistenz',
            'assistent onderzoek', 'research support assistant', 'scientific assistant', 'assistent onderzoeker',
        ],
        'regulatory_affairs' => [
            'regulatory affairs specialist', 'specialist regelgeving', 'spécialiste des affaires réglementaires',
            'spezialist für regulatorische angelegenheiten', 'regulatory affairs officer',
            'regulatory affairs associate', 'regulatory affairs adviser', 'regulatory affairs',
        ],
        'compliance_manager' => [
            'compliance manager', 'compliancemanager', 'responsable conformité', 'compliance-manager',
            'head of compliance', 'manager compliance',
        ],
        'account_coordinator' => [
            'account coordinator', 'accountcoördinator', 'coordinateur de comptes', 'kundenkoordinator',
            'key account coordinator', 'account coördinator',
        ],
        'esco_1221_7' => [
            'bid manager', 'tendermanager', 'responsable des appels d’offres', 'angebotsmanager',
            'tender manager', 'proposal manager',
        ],
        'admin_support' => [
            'administrative support officer', 'administratief ondersteuner', 'agent de soutien administratif',
            'sachbearbeiter verwaltung', 'admin support', 'administrative support', 'back office employee',
            'back office medewerker', 'backoffice medewerker', 'administratief ondersteunend medewerker',
        ],
        'operations_analyst' => [
            'operations analyst', 'operationeel analist', 'analyste des opérations', 'betriebsanalyst',
            'operational analyst', 'business operations analyst',
        ],
        'digital_consultant' => [
            'digital consultant', 'digitaal consultant', 'consultant numérique', 'digitalberater',
            'digital transformation advisor', 'digital strategy consultant',
        ],
        'change_consultant' => [
            'change consultant', 'veranderingsconsultant', 'consultant en conduite du changement',
            'change-berater', 'change management consultant', 'organisational change consultant',
        ],
        'funding_specialist' => [
            'funding specialist', 'financieringsspecialist', 'spécialiste du financement',
            'finanzierungsspezialist', 'funding expert', 'funding adviser', 'funding advisor',
        ],
        'transfer_pricing' => [
            'transfer pricing specialist', 'specialist verrekenprijzen', 'spécialiste prix de transfert',
            'verrechnungspreisspezialist', 'transfer pricing consultant', 'transfer pricing analyst',
            'transfer pricing manager',
        ],
        'billing_analyst' => [
            'billing analyst', 'facturatieanalist', 'analyste facturation', 'abrechnungsanalyst',
            'billing specialist', 'billing officer',
        ],
        'communications_officer' => [
            'communications officer', 'communicatiemedewerker', 'chargé de communication',
            'kommunikationsreferent', 'communication officer', 'communication advisor', 'communication adviser',
            'communications advisor', 'communications adviser', 'communication consultant',
        ],
        'communications_manager' => [
            'communications manager', 'communicatiemanager', 'responsable communication', 'kommunikationsleitung',
            'communication manager', 'head of communications',
        ],
        'ux_researcher' => [
            'ux researcher', 'ux-onderzoeker', 'chercheur ux', 'ux-forscher', 'user experience researcher',
            'user researcher',
        ],
        'ambulance_worker' => [
            'ambulance worker', 'hulpverlener-ambulancier', 'ambulancier', 'rettungssanitäter',
            'ambulancier hulpverlener', 'ambulance technician', 'emergency medical technician',
        ],
        'team_coach' => [
            'team coach', 'teamcoach', 'coach d’équipe',
        ],
        'property_manager' => [
            'property manager', 'vastgoedbeheerder', 'gestionnaire immobilier', 'immobilienverwalter',
            'real estate manager', 'property management specialist',
        ],
        'incident_manager' => [
            'it incident manager', 'it-incidentmanager', 'gestionnaire d’incidents informatiques',
            'it-vorfallsmanager', 'incident manager it', 'major incident manager it',
        ],
        'control_engineer' => [
            'control engineer', 'regeltechnisch ingenieur', 'ingénieur en régulation', 'regelungsingenieur',
            'controls engineer', 'instrumentation and controls engineer', 'control system engineer',
        ],
        'bim_specialist' => [
            'bim specialist', 'bim-specialist', 'spécialiste bim', 'bim-spezialist', 'bim modeller',
            'bim modelleur', 'bim modeler', 'bim coordinator', 'bim coördinator',
        ],
        'pricing_manager' => [
            'pricing manager', 'prijsmanager', 'responsable tarification', 'preismanager', 'pricing lead',
            'manager pricing',
        ],
        'esco_1211_1_1' => [
            'accounting manager', 'hoofd boekhouding', 'responsable comptable', 'leitung buchhaltung',
            'manager accounting', 'head of accounting', 'accounting supervisor', 'chief accountant',
        ],
        'freight_planner' => [
            'transport dispatcher', 'transportdispatcher', 'répartiteur transport', 'transportdisponent',
            'dispatcher transport', 'logistiek dispatcher', 'logistics dispatcher',
        ],
        'lab_research' => [
            'laboratory researcher', 'laboratoriumonderzoeker', 'chercheur de laboratoire', 'laborforscher',
            'lab researcher', 'lab scientist', 'laboratory scientist',
        ],
        'associate_professor' => [
            'associate professor', 'hoofddocent', 'professeur associé', 'assoziierter professor',
            'university associate professor',
        ],
        'quality_supervisor' => [
            'quality supervisor', 'supervisor kwaliteit', 'superviseur qualité', 'aufsicht qualität',
            'quality control supervisor', 'production quality supervisor',
        ],
        'esco_2412_5' => [
            'financial risk manager', 'beheerder financiële risico’s', 'responsable des risques financiers',
            'finanzrisikomanager', 'credit risk manager', 'market risk manager',
        ],
        'change_manager' => [
            'change manager', 'verandermanager', 'responsable du changement', 'change-manager',
            'change management lead', 'organisational change manager',
        ],
        'esco_2523_2' => [
            'network architect', 'network designer', 'network solutions architect',
        ],
        'esco_2310_1_42' => [
            'academic assistent', 'teaching assistant university', 'academisch assistent',
        ],
        'esco_2421_5' => [
            'logistic analyst',
        ],
        'esco_2431_10_1' => [
            'media planner', 'digital media planner',
        ],
        'esco_2431_11' => [
            'market analyst',
        ],
        'esco_2412_3' => [
            'corporate risk manager',
        ],
        'esco_2412_6' => [
            'investment advisor', 'beleggingsadviseur',
        ],
        'esco_2411_1_9' => [
            'financial fraud analyst',
        ],
        'esco_2529_7' => [
            'incident response analyst', 'cyber incident monitoring and response',
        ],
        'esco_3343_4' => [
            'management assistant',
        ],
        'esco_3323_2_3' => [
            'purchase planner', 'procurement planner',
        ],
        'esco_1420_4' => [
            'store manager', 'winkelmanager',
        ],
        'esco_4221_7' => [
            'business travel agent', 'business travel consultant',
        ],
        'esco_1223_2' => [
            'r d manager', 'r&d manager', 'r and d manager', 'head of r&d',
        ],
        'test_automation_engineer' => [
            'software automation engineer', 'software qa automation engineer',
            'test development engineer software', 'test automation consultant',
        ],
        'administrative_assistant' => [
            'administratief medewerker', 'administrative employee', 'administratief assistent',
        ],
        'case_administrator' => [
            'dossier medewerker',
        ],
        'sales_representative' => [
            'commercial representative', 'inside sales', 'internal sales', 'business developer sales',
        ],
        'marketing_manager' => [
            'technical marketing manager', 'manager marketing',
        ],
        'tax_manager' => [
            'global tax manager', 'tax manager international',
        ],
    ];
}
