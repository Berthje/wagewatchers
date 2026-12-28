<?php

declare(strict_types=1);

use App\Domain\Classification\OccupationReview;
use App\Domain\Classification\ProfileReview;
use App\Domain\Entries\Catalog;
use App\Domain\Entries\Catalog\RoleTitles;
use App\Domain\Publications\Selection;

function classificationBase(array $fields = []): object
{
    return (object) ($fields + ['country' => 'BE', 'region' => 'flanders', 'province' => null, 'sector' => null, 'company_size' => null,
        'role' => 'other', 'family' => 'other', 'education' => 'withheld', 'study' => null, 'seniority' => null]);
}

it('maps each reviewed whole job title into one occupation and the corresponding family', function () {
    $catalog = Catalog::options();
    $verified = 0;
    foreach (RoleTitles::ACCEPTED as $role => $names) {
        foreach ($names as $name) {
            $result = OccupationReview::classify($name, 'BE', null, null);
            expect($result['role'])->toBe($role)->and($result['family'])->toBe($catalog['roles'][$role]['family']);
            $verified++;
        }
    }
    expect($verified)->toBeGreaterThan(1200);
});

it('keeps specialised occupations searchable on demand and visible on every selected public surface', function () {
    $id = 'change_consultant';
    $forecast = ['options' => ['role' => [$id]]];
    $post = [['country' => 'BE', 'role' => $id]];
    expect(OccupationReview::classify('Management consultant', 'BE', null, null)['role'])->toBe('consultant')
        ->and(OccupationReview::classify('Change consultant', 'BE', null, null)['role'])->toBe($id)
        ->and(Catalog::client()['roles'])->not->toHaveKey($id);
    foreach ([Catalog::directory('jobs'), Catalog::client(['role' => $id]), Catalog::client([], $forecast),
        Catalog::posts($post), Catalog::posts([], ['country' => 'BE'], ['role' => [$id]])] as $menu) {
        expect($menu['roles'][$id]['family'])->toBe('business');
    }
});

it('preserves established occupations and only adds explicit unambiguous seniority', function () {
    expect(OccupationReview::classify('Senior Salesforce developer', 'BE', null, null))->toBe(
        ['role' => 'software_engineer', 'family' => 'technology', 'seniority' => 'senior'])
        ->and(OccupationReview::classify('Junior developer', 'BE', 'technology', 'data_engineer'))->toBe(
            ['role' => 'data_engineer', 'family' => 'technology', 'seniority' => 'junior'])
        ->and(OccupationReview::classify('Developer', 'BE', 'technology', null)['role'])->toBe('software_engineer')
        ->and(OccupationReview::classify('Developer', 'NL', null, null)['role'])->toBeNull()
        ->and(OccupationReview::classify('AI engineer', 'BE', null, null)['role'])->toBe('ai_engineer');
    foreach (['Aspiring software engineer', 'Senior auditor / data engineer', 'developer@example.invalid', "HR\nConsultant", null] as $ambiguous) {
        expect(OccupationReview::classify($ambiguous, 'BE', null, 'other'))->toBe(['role' => null, 'family' => null, 'seniority' => null]);
    }
});

it('requires two supporting duty signals in one domain without matching prose to a specific job', function () {
    expect(OccupationReview::describedFamily('Consultant', 'Hospital care for patients.'))->toBe('health')
        ->and(OccupationReview::describedFamily('Consultant', 'Hospital projects.'))->toBeNull()
        ->and(OccupationReview::describedFamily('Consultant', 'Former hospital care for patients.'))->toBeNull()
        ->and(OccupationReview::describedFamily('Consultant', 'Hospital care for patients and school teaching.'))->toBeNull()
        ->and(OccupationReview::describedFamily('Operator / consultant', 'Hospital care for patients.'))->toBeNull();
    $record = ProfileReview::classify(['jobTitle' => 'Specialist'], classificationBase(), null, null, null, 'Hospital care for patients.');
    expect($record['role'])->toBeNull()->and($record['family'])->toBe('health')->and($record['sector'])->toBeNull();
});

it('keeps coarse boundaries, education, location and weekly telework in their declared units', function () {
    $row = ['employeeCount' => '501-1000', 'jobTitle' => 'Senior Salesforce developer', 'sector' => 'real estate',
        'workCity' => 'Antwerp', 'age' => 55, 'experience' => 25, 'gross' => 5000, 'email' => 'ignored@example.invalid'];
    $base = classificationBase(['education' => 'master']);
    $degree = ['level' => 'master', 'countries' => ['BE']];
    $result = ProfileReview::classify($row, $base, $degree, 'computerScience', '2.50');
    expect($result)->toBe([
        'role' => 'software_engineer', 'family' => 'technology', 'sector' => 'real_estate',
        'company_size' => '501_plus', 'seniority' => 'senior', 'telework_days' => '2.50',
        'education' => 'master', 'study' => 'computing', 'province' => 'antwerp',
    ]);
    foreach ([['locationGranularity' => 'country'], ['entryVersion' => 2], ['locationGranularity' => 'region']] as $boundary) {
        $restricted = ProfileReview::classify($boundary + $row, $base, ['level' => 'phd'], 'computerScience', '8');
        expect($restricted['province'])->toBeNull()->and($restricted['study'])->toBeNull()->and($restricted['telework_days'])->toBeNull();
    }
    $unmatched = ProfileReview::classify($row, $base, ['level' => 'master', 'countries' => ['NL']], 'business', null);
    expect($unmatched['study'])->toBeNull();
    $professional = ProfileReview::classify(['education' => 'professional'], classificationBase(), null, null, '0');
    expect($professional['education'])->toBe('professional_degree')->and($professional['telework_days'])->toBe('0.00');
});

it('never assigns a level or role from years, earnings, age or industry alone', function () {
    $result = ProfileReview::classify(['jobTitle' => 'Unknown', 'experience' => 35, 'age' => 60, 'gross' => 9000],
        classificationBase(['sector' => 'technology', 'region' => 'country_only']), null, null, null);
    expect(array_filter($result))->toBe(['sector' => 'technology']);
});

it('validates every work status against its own country pack', function () {
    $catalog = Catalog::options();
    foreach ($catalog['packs'] as $iso => $pack) {
        expect(Selection::choices($iso, $catalog)['status'])->toBe($pack['status']);
    }
    expect(Selection::parse(['country' => 'BE', 'status' => 'permanent'])[1])->toBeFalse()
        ->and(Selection::parse(['country' => 'NL', 'status' => 'white_collar'])[1])->toBeFalse()
        ->and(Selection::parse(['country' => 'BE', 'status' => 'white_collar'])[1])->toBeTrue();
});
