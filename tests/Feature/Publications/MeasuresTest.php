<?php

declare(strict_types=1);

use App\Domain\Entries\EntryService;
use App\Domain\Publications\ReleaseService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Publications\Synthetic;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-28 11:00:00 UTC'));
    $this->releases = app(ReleaseService::class);
});

it('uses a frozen leave-one-out distribution, withholds one extreme and releases a safe inclusive view', function () {
    Synthetic::employees(40);
    $unusual = Synthetic::employees(1, fn () => ['gross' => '50000'])[0];
    $first = $this->releases->publish();
    $score = DB::table('publication_scores')->where('observation_id', $unusual['observation_id'])
        ->where('metric', 'gross_month')->where('edition', 0)->first();
    expect($score->outside)->toBeTrue()
        ->and($score->basis)->toBe('gross_fte_month')
        ->and($score->peers)->toBe(40)
        ->and($score->method)->toBe('mad')
        ->and($this->releases->explore()['p50'])->toEqual(2950)
        ->and($this->releases->explore()['options']['include_outliers'])->toBe([false])
        ->and($this->releases->explore(['include_outliers' => true])['available'])->toBeFalse();

    $this->travel(1)->minute();
    $next = Synthetic::employees(10, fn () => ['gross' => '50000'])[0];
    $this->releases->publish();
    $nextScore = DB::table('publication_scores')->where('observation_id', $next['observation_id'])
        ->where('metric', 'gross_month')->where('edition', 0)->first();
    expect($nextScore->reference_id)->toBe($first)
        ->and($nextScore->peers)->toBe(41)
        ->and($nextScore->outside)->toBeTrue()
        ->and($this->releases->explore()['sample'])->toBe('20–49')
        ->and($this->releases->explore(['include_outliers' => 'true'])['sample'])->toBe('50–99')
        ->and($this->releases->explore(['include_outliers' => '1'])['p90'])->toEqual(50000);
});

it('scores mobility valuations independently and takes their common eligible intersection', function () {
    Synthetic::employees(70, fn ($i) => [
        'package_complete' => true,
        'benefits' => ['company_car' => ['present' => true, 'monthly_cost' => $i >= 60 ? '30000' : '500']],
    ]);
    $this->releases->publish();
    $flags = DB::table('publication_scores')->where('edition', 0)->where('outside', true);
    expect((clone $flags)->where('metric', 'tc_year')->count())->toBe(10)
        ->and((clone $flags)->where('metric', 'tc_without_mobility_year')->count())->toBe(0);
    $with = $this->releases->explore(['metric' => 'tc_year']);
    $without = $this->releases->explore(['metric' => 'tc_without_mobility_year']);
    expect($with['sample'])->toBe('50–99')
        ->and($without['sample'])->toBe($with['sample'])
        ->and($with['p50'])->toEqual(41500)
        ->and($without['p50'])->toEqual(35500)
        ->and($this->releases->explore(['metric' => 'tc_without_mobility_year', 'include_outliers' => true])['p50'])->toEqual(33500);
});

it('keeps skips distinct from no and screens every known and missing benefit subset', function () {
    Synthetic::employees(50, function ($i) {
        $benefits = ['insurance' => ['present' => $i < 9]];
        if ($i < 40) {
            $benefits['company_car'] = ['present' => $i < 20];
        }
        if ($i < 47) {
            $benefits['meal_vouchers'] = ['present' => $i < 20];
        }

        return ['benefits' => $benefits];
    });
    $this->releases->publish();
    $published = $this->releases->explore();
    expect($published['sample'])->toBe('50–99')
        ->and($published['benefits'])->toBe(['company_car' => 50])
        ->and($published['benefit_samples'])->toBe(['company_car' => '20–49'])
        ->and($published['options']['benefit'])->toBe(['company_car'])
        ->and($this->releases->explore(['benefit' => 'meal_vouchers'])['available'])->toBeFalse()
        ->and($this->releases->explore(['benefit' => 'company_car'])['sample'])->toBe('20–49');
});

it('does not expose a high-coverage secondary measure that isolates a tiny missing subset', function () {
    Synthetic::employees(32, fn ($i) => $i < 29 ? ['net_basis' => 'salary_only', 'net_amount' => (string) (1500 + ($i % 20) * 70)] : []);
    $this->releases->publish();
    expect($this->releases->explore()['available'])->toBeTrue()
        ->and($this->releases->explore(['metric' => 'net_month'])['available'])->toBeFalse()
        ->and($this->releases->explore(['metric' => 'tc_year'])['available'])->toBeFalse();
});

it('never pools freelance structures, student pay bases, awards, professional fee units or countries', function () {
    $service = app(EntryService::class);
    foreach (range(0, 19) as $i) {
        $service->save([
            'track' => 'freelance_sole_trader', 'rate_unit' => 'day', 'rate' => (string) (350 + $i * 20),
        ] + Synthetic::PROFILE);
        $service->save([
            'track' => 'student', 'basis' => 'gross', 'rate' => (string) (10 + $i * 0.5),
        ] + Synthetic::PROFILE);
        $service->save([
            'track' => 'stipend_fellowship', 'basis' => 'paid', 'award' => (string) (1600 + $i * 50),
        ] + Synthetic::PROFILE);
        $service->save([
            'track' => 'regulated_fee', 'rate_unit' => 'case', 'rate' => (string) (100 + $i * 25),
        ] + Synthetic::PROFILE);
    }
    $this->releases->publish();
    $expected = [
        ['freelance_sole_trader', 'day_rate', 540],
        ['student', 'student_gross_hour', 15],
        ['stipend_fellowship', 'award_paid_month', 2100],
        ['regulated_fee', 'fee_case', 340],
    ];
    foreach ($expected as [$track, $metric, $amount]) {
        $result = $this->releases->explore(compact('track', 'metric'));
        expect($result['p50'])->toEqual($amount)
            ->and($result['options']['metric'])->toBe([$metric])
            ->and($this->releases->explore(['country' => 'NL'] + compact('track', 'metric'))['available'])->toBeFalse();
    }
    foreach ([
        ['freelance_company', 'day_rate'], ['freelance_sole_trader', 'hour_rate'], ['student', 'student_net_hour'],
        ['stipend_fellowship', 'award_month'], ['regulated_fee', 'fee_hour'], ['employee', 'gross_month'],
    ] as [$track, $metric]) {
        expect($this->releases->explore(compact('track', 'metric'))['available'])->toBeFalse();
    }
});
