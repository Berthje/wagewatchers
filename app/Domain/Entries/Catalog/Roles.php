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
        'data_scientist' => ['technology', ['Data scientist', 'Datawetenschapper', 'Scientifique des données', 'Data Science'], ['data science']],
        'data_engineer' => ['technology', ['Data engineer', 'Data-ingenieur', 'Ingénierie des données', 'Datentechnik'], ['ETL developer']],
        'it_manager' => ['technology', ['IT manager', 'IT-manager', 'Responsable informatique', 'IT-Leitung'], ['ICT manager', 'information technology manager', 'hoofd IT', 'IT-Leiter']],
        'it_engineer' => ['technology', ['IT engineer', 'IT-ingenieur', 'Ingénieur informatique', 'IT-Ingenieur'], ['ICT engineer', 'ICT-ingenieur', 'information technology engineer']],
        'network_engineer' => ['technology', ['Network engineer', 'Netwerkingenieur', 'Ingénieur réseau', 'Netzwerkingenieur'], ['netwerk engineer', 'IT network engineer', 'ingénieur réseaux']],
        'systems_engineer' => ['technology', ['Systems engineer', 'Systeemingenieur', 'Ingénieur systèmes', 'Systemingenieur'], ['system engineer', 'IT systems engineer', 'systeem engineer']],
        'systems_administrator' => ['technology', ['Systems administrator', 'Systeembeheerder', 'Administration systèmes', 'Systemadministration'], ['sysadmin', 'netwerkbeheerder', 'administrateur système']],
        'it_support' => ['technology', ['IT support', 'ICT-ondersteuning', 'Support informatique', 'IT-Support'], ['helpdesk', 'servicedesk', 'support engineer']],
        'cloud_engineer' => ['technology', ['Cloud engineer', 'Cloudengineer', 'Ingénierie cloud', 'Cloud-Engineering'], ['DevOps', 'SRE']],
        'security_specialist' => ['technology', ['IT security specialist', 'IT-beveiligingsspecialist', 'Cybersécurité', 'IT-Sicherheit'], ['cybersecurity', 'security engineer']],
        'it_consultant' => ['technology', ['IT consultant', 'IT-consultant', 'Conseil informatique', 'IT-Beratung'], ['ICT consultant', 'SAP consultant']],
        'software_tester' => ['technology', ['Software tester', 'Softwaretester', 'Test logiciel', 'Softwaretest'], ['QA engineer', 'software test engineer']],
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
        'accountant' => ['finance', ['Accountant', 'Boekhouder', 'Comptable', 'Buchhaltung'], ['boekhoudkundig medewerker']],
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
        'ux_designer' => ['creative', ['UX designer', 'UX-ontwerper', 'Design UX', 'UX-Design'], ['UI designer']],
        'architect' => ['creative', ['Architect', 'Architect', 'Architecte', 'Architektur'], ['bouwarchitect']],
        'journalist' => ['creative', ['Journalist', 'Journalist', 'Journaliste', 'Journalismus'], ['redacteur']],
        'machine_learning_engineer' => ['technology', ['Machine learning engineer', 'Machinelearning-engineer', 'Ingénieur en apprentissage automatique', 'Machine-Learning-Ingenieur'], ['machine learning developer']],
        'data_manager' => ['technology', ['Data manager', 'Datamanager', 'Responsable des données', 'Datenmanager'], ['data management specialist']],
        'data_steward' => ['technology', ['Data steward', 'Datasteward', 'Gestionnaire de la qualité des données', 'Data Steward'], []],
        'platform_engineer' => ['technology', ['Platform engineer', 'Platformengineer', 'Ingénieur plateforme', 'Plattformingenieur'], []],
        'infrastructure_engineer' => ['technology', ['IT infrastructure engineer', 'IT-infrastructuuringenieur', 'Ingénieur infrastructure informatique', 'IT-Infrastrukturingenieur'], ['IT infrastructure specialist']],
        'application_manager' => ['technology', ['Application manager', 'Applicatiebeheerder', 'Responsable applicatif', 'Anwendungsmanager'], ['application support analyst']],
        'it_service_manager' => ['technology', ['IT service delivery manager', 'IT-servicedeliverymanager', 'Responsable des services informatiques', 'IT-Service-Delivery-Manager'], []],
        'test_automation_engineer' => ['technology', ['Test automation engineer', 'Testautomatiseringsingenieur', 'Ingénieur en automatisation des tests', 'Testautomatisierungsingenieur'], ['test automation specialist']],
        'scrum_master' => ['technology', ['Scrum master', 'Scrummaster', 'Scrum master', 'Scrum Master'], []],
        'cybersecurity_consultant' => ['technology', ['Cybersecurity consultant', 'Consultant cyberbeveiliging', 'Consultant en cybersécurité', 'IT-Sicherheitsberater'], []],
        'security_officer' => ['technology', ['Information security officer', 'Informatiebeveiligingsfunctionaris', 'Responsable de la sécurité informatique', 'Informationssicherheitsbeauftragter'], []],
        'solutions_consultant' => ['technology', ['IT functional consultant', 'Functioneel IT-consultant', 'Consultant fonctionnel informatique', 'IT-Fachberater'], ['Salesforce consultant', 'Microsoft Dynamics consultant', 'SAP functional analyst']],
        'bi_developer' => ['technology', ['Business intelligence developer', 'BI-ontwikkelaar', 'Développeur décisionnel', 'BI-Entwickler'], ['BI engineer', 'business intelligence engineer']],
        'team_leader' => ['business', ['Team leader', 'Teamleider', 'Chef d’équipe', 'Teamleitung'], ['team manager']],
        'project_officer' => ['business', ['Project officer', 'Projectmedewerker', 'Chargé de projet', 'Projektmitarbeiter'], []],
        'program_manager' => ['business', ['Programme manager', 'Programmamanager', 'Responsable de programme', 'Programmleitung'], ['program director', 'programme director']],
        'case_administrator' => ['business', ['Case administrator', 'Dossierbeheerder', 'Gestionnaire de dossiers', 'Sachbearbeitung'], []],
        'delivery_manager' => ['business', ['Service delivery manager', 'Servicedeliverymanager', 'Responsable de la prestation de services', 'Service-Delivery-Manager'], []],
        'compliance_officer' => ['business', ['Compliance officer', 'Compliance officer', 'Chargé de conformité', 'Compliance-Beauftragter'], ['compliance specialist', 'compliance analyst']],
        'payroll_specialist' => ['business', ['Payroll specialist', 'Loonadministrateur', 'Gestionnaire de paie', 'Lohnbuchhalter'], ['payroll consultant', 'payroll advisor']],
        'risk_analyst' => ['finance', ['Risk analyst', 'Risicoanalist', 'Analyste des risques', 'Risikoanalyst'], ['credit analyst']],
        'tax_manager' => ['finance', ['Tax manager', 'Fiscaal manager', 'Responsable fiscal', 'Steuerabteilungsleiter'], []],
        'finance_manager' => ['finance', ['Finance manager', 'Financieel manager', 'Responsable financier', 'Finanzmanager'], ['finance lead']],
        'tax_consultant' => ['finance', ['Tax consultant', 'Belastingadviseur', 'Conseiller fiscal', 'Steuerberater'], []],
        'business_development_manager' => ['sales', ['Business development manager', 'Business development manager', 'Responsable du développement commercial', 'Business Development Manager'], ['business development director']],
        'customer_success_manager' => ['sales', ['Customer success manager', 'Customer success manager', 'Responsable du succès client', 'Customer Success Manager'], []],
        'sales_manager' => ['sales', ['Sales manager', 'Verkoopmanager', 'Responsable des ventes', 'Vertriebsleiter'], []],
        'product_designer' => ['creative', ['Product designer', 'Productontwerper', 'Designer de produits', 'Produktdesigner'], ['product design specialist', 'digital product designer']],
        'validation_engineer' => ['engineering', ['Validation engineer', 'Validatie-ingenieur', 'Ingénieur validation', 'Validierungsingenieur'], ['validation specialist', 'validation consultant']],
        'maintenance_engineer' => ['engineering', ['Maintenance engineer', 'Onderhoudsingenieur', 'Ingénieur maintenance', 'Instandhaltungsingenieur'], ['reliability engineer']],
        'development_engineer' => ['engineering', ['Development engineer', 'Ontwikkelingsingenieur', 'Ingénieur développement', 'Entwicklungsingenieur'], ['productontwikkelaar']],
        'engineering_designer' => ['engineering', ['Design engineer', 'Ontwerpingenieur', 'Ingénieur conception', 'Konstruktionsingenieur'], []],
        'clinical_research_associate' => ['health', ['Clinical research associate', 'Klinisch onderzoeksmedewerker', 'Attaché de recherche clinique', 'Klinischer Forschungsassistent'], []],
        'medical_science_liaison' => ['health', ['Medical science liaison', 'Medisch-wetenschappelijk adviseur', 'Responsable scientifique régional', 'Medical Science Liaison'], []],
        'logistics_coordinator' => ['logistics', ['Logistics coordinator', 'Logistiek coördinator', 'Coordinateur logistique', 'Logistikkoordinator'], []],
        'supply_chain_specialist' => ['logistics', ['Supply chain specialist', 'Supplychainspecialist', 'Spécialiste de la chaîne logistique', 'Supply-Chain-Spezialist'], ['supply chain analyst', 'supply chain coordinator']],
        ...RoleTitles::ADDITIONAL,
        'other' => ['other', ['Use my own title', 'Eigen functietitel gebruiken', 'Saisir mon intitulé', 'Eigene Bezeichnung verwenden'], []],
    ];

    /** Whole titles reviewed for matching. General search aliases remain suggestions only. */
    public const array EQUIVALENTS = [
        'machine_learning_engineer' => ['ML engineer', 'machine learning ingenieur'],
        'data_steward' => ['data quality steward'],
        'platform_engineer' => ['platform engineering specialist', 'platformingenieur'],
        'infrastructure_engineer' => ['ICT infrastructure engineer'],
        'application_manager' => ['applicatie beheerder', 'applicatiemanager', 'IT application manager', 'application administrator'],
        'it_service_manager' => ['IT service manager', 'ICT service delivery manager', 'IT delivery manager', 'service delivery manager IT'],
        'test_automation_engineer' => ['software test automation engineer', 'QA automation engineer', 'automation test engineer'],
        'scrum_master' => ['certified scrum master'],
        'cybersecurity_consultant' => ['IT security consultant', 'cyber security consultant', 'information security consultant', 'consultant cybersecurity'],
        'security_officer' => ['IT security officer', 'cybersecurity officer'],
        'solutions_consultant' => ['ERP functional consultant', 'SAP functional consultant', 'functional SAP consultant', 'functional IT consultant'],
        'bi_developer' => ['BI developer', 'Power BI developer', 'BI ontwikkelaar'],
        'team_leader' => [
            'team lead', 'teamlead', 'teamleader', 'team leider', 'teamleiter', 'chef d\'équipe', 'IT team lead',
            'IT team leader', 'team lead IT', 'teamleider IT', 'teamlead IT', 'technical team lead',
            'technical team leader',
        ],
        'project_officer' => ['project medewerker', 'chargée de projet'],
        'program_manager' => ['program manager', 'programmaleider'],
        'case_administrator' => ['dossier beheerder', 'dossierbehandelaar', 'gestionnaire de dossier'],
        'delivery_manager' => ['service delivery lead', 'service deliverymanager'],
        'payroll_specialist' => ['payroll officer', 'payroll administrator', 'salarisadministrateur'],
        'risk_analyst' => ['financial risk analyst', 'credit risk analyst'],
        'tax_manager' => ['taxation manager'],
        'finance_manager' => ['financial manager', 'manager finance'],
        'tax_consultant' => ['tax advisor', 'tax adviser', 'fiscalist', 'fiscaal adviseur'],
        'business_development_manager' => ['business development lead'],
        'customer_success_manager' => ['client success manager', 'customer success lead'],
        'sales_manager' => ['area sales manager', 'regional sales manager', 'national sales manager', 'salesmanager', 'sales team manager'],
        'validation_engineer' => ['qualification and validation engineer'],
        'maintenance_engineer' => ['maintenance ingenieur', 'onderhouds ingenieur'],
        'development_engineer' => ['product development engineer'],
        'engineering_designer' => ['mechanical design engineer', 'product design engineer', 'ontwerp ingenieur', 'design ingenieur'],
        'clinical_research_associate' => ['clinical research monitor', 'clinical trial monitor'],
        'medical_science_liaison' => ['medical science liaison officer'],
        'logistics_coordinator' => ['logistiek coordinator', 'logistics co-ordinator'],
        'it_consultant' => [
            'SAP technical consultant', 'technical SAP consultant', 'SAP business consultant', 'SAP IT consultant',
            'IT advisory consultant', 'IT strategy consultant', 'Salesforce consultant',
            'Microsoft Dynamics consultant', 'IT consultant SAP', 'software implementation consultant',
            'IT implementation consultant', 'ERP implementation consultant', 'Odoo consultant', 'ERP consultant',
            'Microsoft 365 consultant', 'IT business consultant',
        ],
        'it_support' => [
            'ICT support engineer', 'ICT support specialist', 'helpdesk engineer', 'IT help desk agent',
            'ICT helpdesk', 'IT help desk', 'IT servicedesk', 'IT support officer', 'IT support technician',
            'IT support analyst', 'IT support medewerker', 'IT service desk engineer', 'servicedesk engineer',
            'IT helpdesk medewerker', 'IT service desk analyst', 'ICT medewerker support', 'IT support agent',
            'helpdesk IT',
        ],
        'network_engineer' => [
            'network security engineer', 'network and security engineer', 'ICT network engineer',
            'network infrastructure engineer', 'networking engineer', 'network systems engineer',
            'networkingenieur',
        ],
        'security_specialist' => [
            'cyber security analyst', 'cybersecurity analyst', 'cybersecurity expert', 'cyber security expert',
            'IT security analyst', 'information security engineer', 'information security specialist',
            'security operations analyst', 'SOC analyst', 'network security specialist', 'ICT security engineer',
            'cloud security engineer', 'application security engineer', 'specialist cyber security',
        ],
        'cloud_engineer' => [
            'cloud infrastructure specialist', 'Azure cloud engineer', 'AWS cloud engineer',
            'cloud systems engineer', 'AWS devops engineer', 'azure engineer', 'cloud solution engineer',
            'cloud operations engineer', 'DevSecOps engineer', 'SRE engineer', 'cloud system engineer',
            'google cloud engineer',
        ],
        'architect_it' => [
            'solutions architect IT', 'IT solutions architect', 'solution architect IT', 'ICT architect',
            'cloud solution architect', 'cloud solutions architect', 'AWS solutions architect',
            'Azure solution architect', 'integration architect IT', 'software solutions architect',
            'IT infrastructure architect', 'IT security architect', 'IT enterprise architect',
            'IT business architect', 'solution architect cloud',
        ],
        'software_engineer' => [
            'embedded developer', 'embedded software developer', 'embedded systems developer',
            'application software developer', 'software engineer full stack', 'software engineer frontend',
            'software engineer backend', 'software developer full stack', 'software developer frontend',
            'software developer backend', 'software developer .net', 'software engineer .net',
            'software engineer java', 'software developer java', 'full stack software developer', 'software dev',
            'softwareontwikkelaar', 'software engineer embedded', 'software engineer fullstack',
            'software developer fullstack', 'firmware engineer', 'firmware developer', 'web application programmer',
            'software developer embedded', 'embedded software engineer c++', 'softwareontwikkelaar .net',
            'software engineer c++', 'application programmer', 'web programmeur',
        ],
        'data_engineer' => [
            'BI data engineer', 'data warehouse engineer', 'data platform developer', 'data integration engineer',
            'data warehouse developer', 'cloud data engineer', 'Azure data engineer', 'big data engineer',
            'data engineering consultant', 'analytics data engineer',
        ],
        'data_analyst' => [
            'business data analyst', 'BI data analyst', 'data analysis consultant', 'business intelligence analist',
            'reporting analyst', 'marketing data analyst', 'financial data analyst', 'data analytics analyst',
        ],
        'data_scientist' => ['data science consultant', 'data science specialist', 'applied data scientist'],
        'systems_engineer' => [
            'IT infrastructure systems engineer', 'windows system engineer', 'linux system engineer',
            'system engineer IT', 'ICT system engineer', 'systems engineer IT', 'system engineer ICT',
            'systems engineer ICT', 'systems integration engineer', 'ICT systems engineer',
            'Linux systems engineer', 'windows systems engineer', 'systeem ingenieur IT',
        ],
        'functional_analyst' => [
            'IT functional analyst', 'functional business analyst', 'functional IT analyst',
            'functional analysis consultant', 'business functional analyst', 'functional analist',
            'functionele analyst', 'functional analyst IT', 'functioneel analist IT', 'SAP functional analyst',
            'ICT functional analyst',
        ],
        'business_analyst' => [
            'business analyst IT', 'IT business analyst', 'ICT business analyst', 'digital business analyst',
            'business analyst consultant', 'business process analyst', 'business systems analyst',
            'business analyst ICT',
        ],
        'project_manager' => [
            'project manager IT', 'project manager ICT', 'project manager construction',
            'construction project manager', 'project manager engineering', 'engineering project manager',
            'software project manager', 'digital project manager', 'project manager software', 'project lead IT',
            'IT project lead', 'ICT project lead', 'ICT projectleider', 'projectleider IT',
            'technisch projectmanager', 'project manager bouw', 'projectleider bouw', 'project leader IT',
            'electrical project manager', 'project manager automation', 'IT projectmanager', 'projectmanager IT',
            'chef de projet IT', 'site project manager', 'infrastructure project manager',
            'projectleider technieken', 'R&D project manager',
        ],
        'project_engineer' => [
            'project engineer automation', 'automation project engineer', 'mechanical project engineer',
            'project engineer mechanical', 'electrical project engineer', 'project engineer electrical',
            'HVAC project engineer', 'project engineer HVAC', 'project engineer construction',
            'project ingenieur bouw', 'chemical project engineer', 'process project engineer',
        ],
        'product_manager' => [
            'IT product owner', 'product owner IT', 'IT product manager', 'software product owner',
            'software product manager', 'digital product owner', 'technical product manager', 'product manager IT',
            'agile product owner', 'product owner digital', 'product owner software', 'product lead',
            'business product owner',
        ],
        'account_manager' => [
            'international account manager', 'strategic account manager', 'national account manager',
            'IT account manager', 'regional account manager', 'sales account manager', 'B2B account manager',
            'global account manager', 'account manager B2B', 'key account manager B2B', 'sales accountmanager',
            'international key account manager',
        ],
        'consultant' => [
            'business management consultant', 'strategic consultant', 'business strategy consultant',
            'business transformation consultant', 'consultant management', 'consultant strategy',
            'consultant en stratégie', 'management consulting consultant',
        ],
        'accountant' => [
            'general ledger accountant', 'GL accountant', 'financial accountant', 'dossierbeheerder accountancy',
            'dossierbeheerder boekhouding', 'accountancy dossierbeheerder', 'boekhouder fiscalist',
        ],
        'controller' => [
            'group controller', 'finance controller', 'cost controller', 'financial business controller',
            'group financial controller', 'finance business controller', 'project controller',
        ],
        'engineering_manager' => ['software development manager', 'manager software development', 'IT engineering manager'],
        'automation_engineer' => [
            'industrial automation specialist', 'PLC software engineer', 'PLC engineer', 'PLC developer',
            'controls and automation engineer', 'automatisatie ingenieur', 'industrial automation engineer',
            'automation & control engineer',
        ],
        'operations_manager' => ['manager operations', 'business operations manager', 'operational manager', 'operation manager'],
        'hr_specialist' => [
            'HR officer', 'HR advisor', 'human resources advisor', 'human resources business partner',
            'human resources consultant', 'HR generalist', 'recruitment consultant',
            'talent acquisition specialist', 'HR specialist', 'personeelsmedewerker',
        ],
        'buyer' => [
            'strategic purchaser', 'procurement specialist', 'purchasing officer', 'technical buyer',
            'category buyer', 'operational buyer', 'operationeel aankoper', 'technisch aankoper',
            'procurement officer',
        ],
        'maintenance_technician' => [
            'onderhoudstechnieker', 'maintenance mechanic', 'electrical maintenance technician',
            'mechanical maintenance technician', 'storingstechnicus',
        ],
        'process_operator' => [
            'chemical operator', 'operator chemie', 'procesoperator chemie', 'technisch procesoperator',
            'process operator chemical plant', 'chemisch operator', 'procesoperator chemische industrie',
        ],
        'sales_representative' => [
            'inside sales representative', 'outside sales representative', 'B2B sales representative',
            'field sales representative', 'commercieel vertegenwoordiger', 'sales representative B2B',
        ],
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
            if (isset(RoleTitles::ADDITIONAL[$key])) {
                // Preserve existing permanent keys in the ESCO search dictionary.
                continue;
            }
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

        foreach (self::EQUIVALENTS as $key => $forms) {
            $roles[$key][2] = array_values(array_unique([...$roles[$key][2], ...$forms]));
        }

        foreach (RoleTitles::ACCEPTED as $key => $forms) {
            $roles[$key][2] = array_values(array_unique([...$roles[$key][2], ...$forms]));
        }

        return $roles;
    }
}
