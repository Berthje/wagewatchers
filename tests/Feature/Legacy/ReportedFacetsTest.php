<?php

declare(strict_types=1);

use App\Domain\Entries\Catalog;
use App\Domain\Entries\Catalog\Choices;
use App\Domain\Entries\Catalog\Roles;
use App\Domain\Legacy\Conventions;
use App\Domain\Legacy\LegacyEnvironment;
use App\Domain\Legacy\LegacyMapper;
use App\Domain\Legacy\ReportedFacets;
use App\Domain\Legacy\SourceReader;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Legacy\LegacyFixture;

it('returns only justified catalogue facets without reclassifying the reported pay or revealing raw answers', function () {
    $row = [
        'id' => 999, 'jobTitle' => "  SENIOR\t  Full-stack Developer  ", 'age' => 34,
        'workCity' => 'Zaventem', 'locationGranularity' => null, 'sector' => 'Technology/SaaS',
        'employeeCount' => '1K-5K', 'education' => 'someCollege', 'workExperience' => 12, 'degreeId' => 52,
        'workerType' => 'whiteCollar', 'contractType' => 'permanent', 'officialHours' => '20',
        'grossSalary' => '1234.56', 'salaryBasis' => 'gross', 'createdAt' => '2025-03-04',
        'notes' => 'Fictional employer marker', 'company_name' => 'Fictional employer marker',
        'city' => 'private-city', 'role' => 'untrusted', 'family' => 'untrusted', 'hours_band' => 'part_time',
        'track' => 'employee', 'period' => 'year', 'experience' => '11_14', 'raw_title' => 'private-title',
    ];
    DB::enableQueryLog();
    DB::flushQueryLog();
    $mapped = ReportedFacets::map($row, 'BE');
    expect(DB::getQueryLog())->toBe([]);
    DB::disableQueryLog();
    expect($mapped)->toBe([
        'role' => 'software_engineer', 'family' => 'technology', 'region' => 'flanders',
        'sector' => 'technology', 'education' => 'some_college', 'age' => '25_34', 'company_size' => '1000_plus',
    ])->and(ReportedFacets::map($row, 'US'))->toBe([]);
});

it('matches only complete job aliases, preserves programming punctuation and derives the family from the job', function () {
    $aliases = [
        'software_engineer' => [
            'software engineer', 'senior software engineer', 'software developer', 'full stack developer',
            'Jr. Frontend Developer', 'Sr Backend Engineer', 'principal C++ developer', '.NET Developer',
            'Lead Ｃ# Developer', 'senior full‑stack engineer', 'Medior Softwareontwikkelaar', 'Développeur logiciel',
            'JAVA developer', 'Front-end Software Engineer', 'full stack software engineer', 'back-end software developer',
            'Full Stack .NET Developer', 'Sr. Java Back-End Software Engineer', 'Frontend Web Developer',
            'Lead ASP.NET Core Engineer', 'Node.js developer', 'ReactJS engineer', 'Fullstack TypeScript Developer',
            'Développeuse full-stack', 'Développeur .NET', 'Backendontwikkelaar', 'Java-Entwicklerin',
            'Ingénieur logiciel Java', 'Junior .NET-ontwikkelaar', 'Senior Frontend-Entwickler',
        ],
        'project_manager' => [
            'project manager', 'senior projectmanager', 'Chef de projet', 'Project leader', 'Technical project leader',
            'Project Lead', 'Projectleider', 'Technisch projectleider', 'Cheffe de projet', 'Projektleiterin',
        ],
        'data_engineer' => ['data engineer', 'ETL Developer', 'Junior Data Engineer'],
        'project_engineer' => ['project engineer', 'Projectingenieur', 'Ingénieur de projet'],
        'systems_engineer' => ['system engineer', 'systems engineer', 'IT Systems Engineer', 'systeem engineer'],
        'business_analyst' => ['business analyst', 'business analist'],
        'consultant' => ['consultant', 'senior consultant', 'Management consultant'],
        'account_manager' => ['account manager', 'Key Account Manager'],
        'automation_engineer' => ['automation engineer', 'industrial automation engineer', 'PLC programmeur'],
        'cloud_engineer' => [
            'DevOps Engineer', 'Site Reliability Engineer', 'Senior Dev-Ops Specialist', 'DevOps-Ingenieur',
            'Cloud DevOps Engineer', 'Azure DevOps Engineer', 'Ingénieure DevOps', 'DevOps Platform Engineer',
        ],
        'data_analyst' => ['data analyst', 'BI analyst'],
        'product_manager' => ['product owner', 'Productmanager'],
        'rd_engineer' => ['R&D engineer', 'R & D Engineer', 'research and development engineer', 'R&D-ingenieur'],
        'functional_analyst' => ['functional analyst', 'Functioneel analist', 'Analyste fonctionnel'],
        'it_consultant' => ['Senior IT Consultant', 'ICT consultant', 'Technical IT consultant'],
        'it_support' => ['IT support engineer', 'IT support specialist'],
        'sales_representative' => ['Sales executive'],
        'marketing_specialist' => ['Marketing specialist'],
        'software_tester' => ['software qa engineer', 'Software Test Engineer'],
        'architect_it' => ['IT architect', 'Software architect', 'enterprise IT architect'],
        'process_operator' => ['Procesoperator', 'Proces operator', 'Process operator'],
        'production_worker' => ['Productiearbeider', 'Production worker'],
        'maintenance_technician' => ['Onderhoudstechnieker', 'Technicien de maintenance'],
        'mechanical_engineer' => ['Mechanical engineer', 'Werktuigbouwkundige'],
        'electrical_engineer' => ['Electrical engineer', 'Elektro-ingenieur'],
        'financial_analyst' => ['Financial Analyst', 'finance analyst'],
        'nurse' => ['Registered Nurse', 'Verpleegkundige', 'Infirmière'],
        'phd_candidate' => ['PhD researcher', 'doctoral candidate'],
    ];
    foreach ($aliases as $slug => $labels) {
        foreach ($labels as $title) {
            $mapped = ReportedFacets::map(['jobTitle' => $title], 'BE');
            expect($mapped)->toBe(['role' => $slug, 'family' => Roles::ALL[$slug][0]], $title);
        }
    }
});

it('distinguishes specialised roles and their families across all four catalogue languages', function () {
    $cases = [
        'it_manager' => ['technology', ['Senior IT manager', 'ICT-manager', 'Responsable du service informatique', 'IT-Leiterin']],
        'it_engineer' => ['technology', ['IT engineer', 'ICT-ingenieur', 'Ingénieur en informatique', 'IT-Ingenieurin']],
        'network_engineer' => ['technology', ['IT Network Engineer', 'Netwerk engineer', 'Ingénieur réseaux', 'Netzwerkingenieurin']],
        'field_service_engineer' => ['engineering', ['Field Service Engineer', 'Serviceingenieur buitendienst', 'Ingénieur SAV itinérant', 'Serviceingenieur im Aussendienst']],
        'technical_support_engineer' => ['engineering', ['Technical Support Engineer', 'Technisch support engineer', 'Ingénieur de support technique', 'Ingenieur im technischen Support']],
        'technical_consultant' => ['engineering', ['Technical consultant', 'Technisch adviseur', 'Consultante technique', 'Technische Beraterin']],
        'project_coordinator' => ['business', ['Project co-ordinator', 'Projectcoordinator', 'Coordinatrice de projet', 'Projektkoordinatorin']],
        'sales_engineer' => ['sales', ['Technical Sales Engineer', 'Salesingenieur', 'Ingénieure technico-commerciale', 'Vertriebsingenieurin']],
        'account_executive' => ['sales', ['Account Executive', 'Enterprise Account Executive', 'Chargée de comptes commerciaux', 'Account-Executive']],
        'marketing_manager' => ['sales', ['Digital marketing manager', 'Marketingverantwoordelijke', 'Responsable du marketing', 'Marketingleiterin']],
    ];
    foreach ($cases as $slug => [$family, $aliases]) {
        expect(Roles::ALL[$slug][0])->toBe($family)->and(Roles::ALL[$slug][1])->toHaveCount(4);
        foreach ([...Roles::ALL[$slug][1], ...$aliases] as $title) {
            expect(ReportedFacets::map(['jobTitle' => $title], 'NL'))->toBe(['role' => $slug, 'family' => $family], $title);
        }
    }

    $locale = app()->getLocale();
    try {
        foreach (['en', 'nl', 'fr', 'de'] as $index => $language) {
            app()->setLocale($language);
            $roles = Catalog::options()['roles'];
            foreach ($cases as $slug => [$family]) {
                expect($roles[$slug])->toMatchArray(['family' => $family, 'label' => Roles::ALL[$slug][1][$index]]);
            }
            expect($roles['project_manager']['aliases'])->not->toContain('projectcoördinator');
        }
    } finally {
        app()->setLocale($locale);
    }
});

it('uses controlled occupational titles without inferring an industry from a search suggestion', function () {
    foreach (Roles::EQUIVALENTS as $code => $terms) {
        expect(Roles::ALL)->toHaveKey($code);
        foreach ($terms as $term) {
            expect(ReportedFacets::map(['jobTitle' => $term], 'BE')['role'] ?? null)->toBe($code, $term);
        }
    }
    foreach ([
        'Senior software developer (.NET)' => 'software_engineer',
        'ML engineer' => 'machine_learning_engineer',
        'Team Lead IT' => 'team_leader',
        'Dossierbeheerder' => 'case_administrator',
        'Dossierbeheerder accountancy' => 'accountant',
        'QA Automation Engineer' => 'test_automation_engineer',
        'Product Designer' => 'product_designer',
        'Product Owner' => 'product_manager',
    ] as $title => $expected) {
        expect(ReportedFacets::map(['jobTitle' => $title], 'NL')['role'] ?? null)->toBe($expected, $title);
    }
    foreach (['Manager (private only)', 'Team lead and lawyer', 'Software developer (.NET) at Example'] as $title) {
        expect(ReportedFacets::map(['jobTitle' => $title], 'BE'))->toBe([]);
    }
});

it('omits ambiguous occupations, multiple jobs, company details and generic search terms', function () {
    foreach ([
        'manager', 'Senior manager', 'Director', 'QA', 'QC', 'QA Engineer', 'Senior QA tester', 'developer',
        'Enterprise architect', 'Lead enterprise architect', 'solution architect', 'architect', 'engineer', 'analyst',
        'monteur', 'BSc', 'IT', 'Automation', 'R&D', 'student', 'PO', 'PhD', 'Senior consultant / engineer',
        'Developer at Fictional Employer', 'Software engineer (private sentinel)', 'Technical manager',
        'Unknown private title', 'software engineer #123', 'Señor consultant', 'C+ developer', 'C developer',
        'Other role', 'other', 'n/a', 'QA engineer - IT', 'Software Engineer + Founder',
        'Support engineer', 'Technical support', 'Field engineer', 'Service engineer', 'Project', 'Coordinator',
        'Senior Developer', 'Développeur', 'Entwicklerin', 'Ontwikkelaar', 'DevOps', 'DevOps Manager',
        'Full stack', 'Back-end', '.NET', 'Frontend Java', 'Java Python developer', 'Angular developer / CTO',
        'Project coordinator and manager', 'IT manager at Example Employer', 'Technical consultant (sample)',
        'Consultant / account executive', 'Executive', 'Account', 'Sales', 'Technician', 'Manager marketing and PR',
    ] as $title) {
        expect(ReportedFacets::map(['jobTitle' => $title, 'sector' => 'IT'], 'BE'))->toBe(['sector' => 'technology'], $title);
    }
});

it('projects the reported sector exactly and independently of the job title', function () {
    $sectors = [
        'IT' => 'technology', 'Consulting' => 'consulting', 'finance' => 'finance',
        'Manufacturing' => 'manufacturing', 'construction' => 'construction', 'public sector' => 'government',
        'energy' => 'energy', 'healthcare' => 'healthcare', 'technology/saas' => 'technology',
        'pharmaceutical' => 'pharmaceutical', 'chemical' => 'chemical', 'research' => 'research',
        'education' => 'education', 'transportation' => 'logistics', 'telecommunications' => 'technology',
        'retail' => 'retail', 'logistics' => 'logistics', 'automotive' => 'automotive', 'nonprofit' => 'nonprofit',
        'legal' => 'legal', 'FMCG' => 'fmcg', 'biotech' => 'biotech', 'agriculture' => 'agriculture',
        'HR' => 'human_resources', 'public affairs' => 'public_affairs', 'media' => 'media',
        'aerospace' => 'aerospace', 'non-profit' => 'nonprofit', 'Human Resources' => 'human_resources',
        'Fast-moving consumer goods' => 'fmcg', 'Pharma' => 'pharmaceutical', 'Chemicals' => 'chemical',
    ];
    foreach ($sectors as $name => $sector) {
        expect(Choices::GROUPS['sector'])->toHaveKey($sector)
            ->and(ReportedFacets::map(['sector' => $name], 'NL'))->toBe(['sector' => $sector], $name);
    }
    expect(ReportedFacets::map(['jobTitle' => 'Nurse', 'sector' => 'IT'], 'BE'))->toBe([
        'role' => 'nurse', 'family' => 'health', 'sector' => 'technology',
    ]);
    foreach (['other', 'mixed industries', 'IT / finance', 'technology at Fictional Company', 'manager', 'withheld'] as $label) {
        expect(ReportedFacets::map(['sector' => $label], 'BE'))->toBe([]);
    }
});

it('respects the reported location precision, resolving only one consistent country-specific region', function () {
    $regions = [
        'BE' => [
            'flanders' => ['Antwerpen', 'Gent', 'Leuven', 'Hasselt', 'Mechelen', 'Brugge', 'Kortrijk', 'Aalst', 'Zaventem', 'Genk', 'Roeselare', 'Diegem', 'Berchem', 'Gand', 'Louvain'],
            'brussels' => ['Brussels', 'Brussel', 'Bruxelles', 'BXL', 'Schaarbeek', 'Berchem-Sainte-Agathe'],
            'wallonia' => ['Liège', 'Liege', 'Louvain-la-Neuve', 'Louvain la Neuve', 'LLN', 'Namur', 'Mons'],
        ],
        'NL' => [
            'north_holland' => ['Amsterdam', 'Haarlem'],
            'south_holland' => ['Rotterdam', 'Den Haag', 'Leiden'],
            'north_brabant' => ['Eindhoven', 'Tilburg'],
            'utrecht' => ['Utrecht', 'Amersfoort'],
            'limburg' => ['Maastricht'],
        ],
    ];
    foreach ($regions as $country => $groups) {
        foreach ($groups as $region => $cities) {
            foreach ($cities as $city) {
                foreach ([null, 'city'] as $level) {
                    $mapped = ReportedFacets::map(['locationGranularity' => $level, 'workCity' => $city], $country);
                    expect($mapped)->toBe(['region' => $region], $city);
                }
            }
        }
    }
    $province = ['workProvince' => 'West-Vlaanderen', 'workCity' => 'Liège'];
    expect(ReportedFacets::map(['locationGranularity' => 'province'] + $province, 'BE'))->toBe(['region' => 'flanders'])
        ->and(ReportedFacets::map(['locationGranularity' => 'city'] + $province, 'BE'))->toBe([])
        ->and(ReportedFacets::map($province, 'BE'))->toBe([])
        ->and(ReportedFacets::map(['workCity' => 'Gent'], 'BE'))->toBe(['region' => 'flanders'])
        ->and(ReportedFacets::map(['workCity' => 'Gent'], 'NL'))->toBe([])
        ->and(ReportedFacets::map(['workCity' => 'Amsterdam'], 'BE'))->toBe([])
        ->and(ReportedFacets::map(['locationGranularity' => 'province', 'workProvince' => 'Limburg'], 'BE'))->toBe(['region' => 'flanders'])
        ->and(ReportedFacets::map(['locationGranularity' => 'province', 'workProvince' => 'Limburg'], 'NL'))->toBe(['region' => 'limburg'])
        ->and(ReportedFacets::map(['locationGranularity' => 'province', 'workProvince' => 'Waals-Brabant'], 'BE'))->toBe(['region' => 'wallonia']);
    foreach ([
        ['locationGranularity' => 'country'] + $province, ['locationGranularity' => 'unknown'] + $province,
        ['locationGranularity' => 'province', 'workCity' => 'Antwerpen'], ['workCity' => 'RemoteHome'],
        ['workCity' => 'Brussels + Antwerpen'], ['workCity' => 'Private address, Gent'],
        ['locationGranularity' => false, 'workCity' => 'Antwerp'], ['workProvince' => 'country_only', 'workCity' => 'Antwerp'],
    ] as $invalid) {
        expect(ReportedFacets::map($invalid, 'BE'))->toBe([]);
    }
});

it('maps only exact education levels and banded adult ages', function () {
    foreach ([
        'master' => 'master', 'bachelor' => 'bachelor', 'highSchool' => 'secondary', 'PhD' => 'doctorate',
        'associate' => 'associate', 'someCollege' => 'some_college', 'Associate degree' => 'associate',
        'Bachelor’s degree' => 'bachelor', 'M.Sc.' => 'master', 'Ph.D.' => 'doctorate', 'MBO' => 'vocational',
    ] as $name => $education) {
        expect(ReportedFacets::map(['education' => $name], 'BE'))->toBe(['education' => $education], $name);
    }
    foreach (['professional', 'college', 'Other', 'Withheld', 'PhD candidate', 'master student', 'accredited', ''] as $name) {
        expect(ReportedFacets::map(['education' => $name, 'degreeId' => 101], 'NL'))->toBe([]);
    }
    foreach ([18 => 'under_25', 24 => 'under_25', 25 => '25_34', 34 => '25_34', 35 => '35_44',
        44 => '35_44', 45 => '45_54', 54 => '45_54', 55 => '55_plus', 120 => '55_plus'] as $age => $band) {
        expect(ReportedFacets::map(['age' => $age], 'BE'))->toBe(['age' => $band])
            ->and(ReportedFacets::map(['age' => (string) $age], 'NL'))->toBe(['age' => $band]);
    }
    foreach ([-1, 0, 17, 121, '21 years', 33.25, null, false, '25_34', '2e1', 'withheld'] as $age) {
        expect(ReportedFacets::map(['age' => $age], 'BE'))->toBe([]);
    }
});

it('maps headcount only when the entire interval belongs to one catalogue band', function () {
    foreach ([
        '1_9' => ['1-9', '1–5', 9],
        '10_49' => ['10-49', '11-20', 49],
        '50_249' => ['50–249', '75 - 110', 249],
        '250_999' => ['250-999', '300—900', 999],
        '1000_plus' => ['1K-5K', '10K-50K', '1 K – 5 K', '10k+', '50K+', '1,000+', '1.000+', '1 000+', '1000 - 5K', '1000_plus', 1000],
    ] as $slug => $answers) {
        foreach ($answers as $answer) {
            expect(ReportedFacets::map(['employeeCount' => $answer], 'NL'))->toBe(['company_size' => $slug], (string) $answer);
        }
    }
    foreach (['1-10', '10-50', '50-250', '250–1K', '500-1K', '1-5K', '100+', '5k-1k', '2.5K', '12 workers', '0', '-1', '+', '1e3'] as $ambiguous) {
        expect(ReportedFacets::map(['employeeCount' => $ambiguous], 'BE'))->toBe([], $ambiguous);
    }
});

it('handles sparse or malformed values without echoing any unrecognized labels', function () {
    $fields = ['age', 'jobTitle', 'sector', 'employeeCount', 'education', 'locationGranularity', 'workProvince', 'workCity'];
    foreach ([[], new stdClass, null, true, '', "\xff", 'Private value at Example Company', str_repeat('secret', 80)] as $value) {
        expect(ReportedFacets::map(array_fill_keys($fields, $value), 'BE'))->toBe([]);
    }
    expect(ReportedFacets::map([], 'NL'))->toBe([]);
});

it('uses the same reviewed profile facets during import and never turns a missing location choice into city consent', function () {
    $fixture = new LegacyFixture;
    try {
        $fixture->salary([
            'jobTitle' => 'Senior Full Stack Developer', 'employeeCount' => '1K-5K', 'education' => 'someCollege',
            'sector' => 'Technology/SaaS', 'locationGranularity' => null, 'workProvince' => null, 'workCity' => 'Gent',
        ]);
        $env = LegacyEnvironment::configured(false);
        $snapshot = (new SourceReader)->read($env);
        $mapper = new LegacyMapper($env, new Conventions(LegacyFixture::POLICY, LegacyFixture::CUTOFF),
            $snapshot, CarbonImmutable::parse(LegacyFixture::CUTOFF));
        $row = $snapshot->parents[1];
        $candidate = $mapper->map($row, false);
        expect($candidate->disposition)->toBe('imported')
            ->and($candidate->preview['input'])->toMatchArray([
                'role' => 'software_engineer', 'region' => 'flanders', 'age' => '25_34',
                'education' => 'some_college', 'sector' => 'technology', 'company_size' => '1000_plus',
            ])->not->toHaveKeys(['city', 'raw_title', 'seniority'])
            ->and(json_encode($candidate))->not->toContain('Gent', 'ghent', 'Senior Full Stack Developer');

        foreach ([
            [null, null, 'Liège', 'wallonia', null],
            ['', null, 'Antwerpen', 'flanders', null],
            ['country', 'Antwerpen', 'Antwerpen', 'country_only', null],
            ['province', null, 'Brussels', 'country_only', null],
            ['province', 'VlaamsBrabant', 'Leuven', 'flanders', null],
            ['city', 'Antwerpen', 'Anvers', 'flanders', 'antwerp'],
            ['city', null, 'A’pen', 'flanders', 'antwerp'],
            ['city', 'Antwerpen', 'Liège', 'country_only', null],
            ['city', 'Waals-Brabant', 'Louvain-la-Neuve', 'wallonia', 'louvain_la_neuve'],
            ['city', null, 'Diegem', 'flanders', 'be_23047'],
            ['unknown', 'Antwerpen', 'Anvers', 'country_only', null],
            [null, null, 'RemoteHome', 'country_only', null],
        ] as [$level, $province, $city, $expectedRegion, $expectedCity]) {
            $result = $mapper->map(['locationGranularity' => $level, 'workProvince' => $province, 'workCity' => $city] + $row, false);
            expect($result->disposition)->toBe('imported')
                ->and($result->preview['input']['region'])->toBe($expectedRegion)
                ->and($result->preview['input']['city'] ?? null)->toBe($expectedCity);
            if ($level === 'city' && $expectedCity === null) {
                expect(array_column($result->issues, 'reason'))->toContain('city_coarsened');
            }
        }
        foreach (['QA', 'Enterprise architect', 'manager', 'Senior consultant at Fictional Employer'] as $title) {
            $ambiguous = $mapper->map(['jobTitle' => $title] + $row, false);
            expect($ambiguous->disposition)->toBe('held')
                ->and(array_column($ambiguous->issues, 'reason'))->toContain('role_unmatched')
                ->and($ambiguous->preview)->toBeNull();
        }

        $command = 'wagewatchers:migrate-legacy';
        $this->artisan($command, ['--dry-run' => true, '--manifest' => 'profile.json', '--as-of' => LegacyFixture::CUTOFF])->assertSuccessful();
        $this->artisan($command, ['--apply' => true, '--manifest' => 'profile.json'])->assertSuccessful();
        foreach (['entry_profiles', 'metric_facts'] as $table) {
            $this->assertDatabaseHas($table, [
                'role' => 'software_engineer', 'family' => 'technology', 'region' => 'flanders', 'city' => null,
                'age' => '25_34', 'education' => 'some_college', 'sector' => 'technology', 'company_size' => '1000_plus',
            ]);
        }
        $this->assertDatabaseCount('entry_private_details', 0);
    } finally {
        $fixture->close();
    }
});

it('coarsens ambiguous education and preserves reviewed degree compatibility and withheld answers', function () {
    $fixture = new LegacyFixture;
    try {
        $fixture->salary(['degreeId' => 1]);
        $fixture->source->table('Degree')->insert([
            ['id' => 1, 'name' => 'Synthetic degree', 'field' => 'Test', 'level' => 'master', 'countries' => '{BE}'],
            ['id' => 2, 'name' => 'Other degree', 'field' => 'Test', 'level' => 'phd', 'countries' => '{NL}'],
        ]);
        $env = LegacyEnvironment::configured(false);
        $snapshot = (new SourceReader)->read($env);
        $mapper = new LegacyMapper($env, new Conventions(LegacyFixture::POLICY, LegacyFixture::CUTOFF),
            $snapshot, CarbonImmutable::parse(LegacyFixture::CUTOFF));
        foreach ([
            [1, null, 'master', false],
            [1, 'Master’s degree', 'master', false],
            [1, 'associate', 'associate', true],
            [1, 'withheld', 'withheld', true],
            [1, 'highSchool', 'secondary', true],
            [2, null, 'withheld', true],
            [3, null, 'withheld', true],
            [null, 'professional', 'withheld', false],
        ] as [$degree, $reported, $expected, $conflict]) {
            $candidate = $mapper->map(['degreeId' => $degree, 'education' => $reported] + $snapshot->parents[1], false);
            expect($candidate->disposition)->toBe('imported')
                ->and($candidate->preview['input']['education'])->toBe($expected)
                ->and(in_array('degree_unresolved', array_column($candidate->issues, 'reason'), true))->toBe($conflict);
        }
    } finally {
        $fixture->close();
    }
});
