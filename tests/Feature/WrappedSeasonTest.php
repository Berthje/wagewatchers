<?php

declare(strict_types=1);

use App\Domain\Publications\ReleasePolicy;
use App\Domain\Publications\ReleaseService;
use App\Http\Middleware\CurrentEdition;
use App\Http\Middleware\HandleInertiaRequests;
use App\Support\Comparison;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Feature\Ownership\Browser;
use Tests\Feature\Publications\Synthetic;

beforeEach(function () {
    $this->withoutVite();
    $this->inertia = [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()) ?? '',
    ];
});

it('uses a half-open three-week interval at Brussels midnight, including leap years', function (int $year) {
    $open = CarbonImmutable::parse("$year-12-19T23:00:00Z");
    $close = CarbonImmutable::parse(($year + 1).'-01-09T23:00:00Z');
    expect(ReleasePolicy::opensAt($year)->equalTo($open))->toBeTrue()
        ->and(ReleasePolicy::closesAt($year)->equalTo($close))->toBeTrue()
        ->and(ReleasePolicy::latestEdition($open->subMicrosecond()))->toBe($year - 1)
        ->and(ReleasePolicy::publicEdition($open->subMicrosecond()))->toBeNull()
        ->and(ReleasePolicy::publicEdition($open))->toBe($year)
        ->and(ReleasePolicy::publicEdition($open->setTimezone('Pacific/Auckland')))->toBe($year)
        ->and(ReleasePolicy::publicEdition($close->subMicrosecond()))->toBe($year)
        ->and(ReleasePolicy::publicEdition($close))->toBeNull()
        ->and(ReleasePolicy::latestEdition($close))->toBe($year)
        ->and(ReleasePolicy::publicEdition($close->addMonths(6)))->toBeNull();
})->with([2026, 2027, 2028]);

it('shows just one localized link, redirect and report during the season', function (string $locale) {
    foreach ([
        '2026-12-19T22:59:59Z' => false,
        '2026-12-19T23:00:00Z' => true,
        '2027-01-09T22:59:59Z' => true,
        '2027-01-09T23:00:00Z' => false,
    ] as $instant => $open) {
        $this->travelTo(CarbonImmutable::parse($instant));
        $path = "/$locale/wrapped/2026";
        $home = $this->get("/$locale/explore")->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get("/$locale/explore", $this->inertia + [
            'X-Inertia-Partial-Component' => 'Explore',
            'X-Inertia-Partial-Data' => 'report',
        ])->assertOk()->assertJsonPath('props.edition', $open ? 2026 : null)
            ->assertJsonPath('props.editionEndsAt', $open ? ReleasePolicy::closesAt(2026)->getTimestampMs() : null)
            ->assertJsonStructure(['props' => ['edition', 'editionEndsAt']]);

        $redirect = $this->get('/wrapped/2026?country=NL&private=discard', ['Accept-Language' => $locale]);
        if ($open) {
            $home->assertSee('href="'.$path.'"', false)->assertDontSee('wrapped/2025');
            $redirect->assertRedirect($path.'?country=NL');
            $this->get($path)->assertOk()->assertSee(';url=/'.$locale.'/explore', false);
            $this->get($path, $this->inertia)->assertOk()->assertJsonPath('component', 'Wrapped')
                ->assertJsonPath('props.report.year', 2026)->assertJsonMissingPath('props.report.years')
                ->assertJsonMissingPath('props.report.options.year');
        } else {
            $home->assertDontSee('wrapped/')->assertDontSee('http-equiv="refresh"', false);
            $redirect->assertNotFound()->assertHeaderMissing('Location')->assertDontSee('/wrapped/');
            $this->get($path)->assertNotFound()->assertDontSee('og:image')->assertDontSee('/wrapped/');
            $this->get($path, $this->inertia)->assertNotFound()->assertHeaderMissing('X-Inertia-Location');
        }
    }
})->with(['en', 'nl', 'fr', 'de']);

it('rejects all archive, future and malformed paths before parsing filters or reading cache', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-02T12:00:00Z'));
    foreach (['2025', '2027', '2026old', '02026', '2026.0'] as $edition) {
        foreach (["/wrapped/$edition", "/nl/wrapped/$edition", "/de/wrapped/$edition/card.png"] as $path) {
            $this->get($path.'?unexpected=private', ['Accept-Language' => 'en'])
                ->assertNotFound()->assertHeaderMissing('Location')->assertHeader('Cache-Control', 'no-store, private')
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertDontSee('/wrapped/');
        }
    }
    $this->get('/fr/wrapped/2026?year=2025')->assertBadRequest();
    $this->get('/fr/explore?year=2025')->assertBadRequest();
    $this->get('/wrapped/2026', ['Accept-Language' => ''])->assertOk()->assertSee('/en/wrapped/2026');
});

it('expires social cards at the same instant even with a warm or stale cache', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-09T22:59:59Z'));
    $path = '/nl/wrapped/2026/card.png';
    $this->get($path)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    expect(Cache::has('card:v3:nl:2026'))->toBeTrue();
    $this->travel(1)->second();
    expect(Cache::has('card:v3:nl:2026'))->toBeFalse();
    Cache::put('card:v3:nl:2026', base64_encode('expired-image'), 120);
    $this->get($path)->assertNotFound()->assertDontSee('expired-image');
    $this->head($path)->assertNotFound();
});

it('withholds a response which began just before the cutoff and finished just after it', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-09T22:59:59Z'));
    $request = Request::create('/en/wrapped/2026');
    $route = app('router')->getRoutes()->match($request);
    $request->setRouteResolver(fn () => $route);
    $rendered = false;
    $render = function () use (&$rendered) {
        $rendered = true;
        $this->travel(1)->second();

        return response('stale');
    };
    expect(fn () => (new CurrentEdition)->handle($request, $render))->toThrow(NotFoundHttpException::class);
    expect($rendered)->toBeTrue();
});

it('never accepts a preview flag from an arbitrary host, browser or non-demo database', function () {
    $this->travelTo(CarbonImmutable::parse('2027-06-01T10:00:00Z'));
    $this->get('/en/wrapped/2026?preview=1', ['X-Preview' => 'true'])->assertNotFound();
    config(['app.preview' => true, 'app.env' => 'production']);
    $this->get('/en/wrapped/2026')->assertNotFound();
    $this->get('/wrapped/2026')->assertNotFound();
    $this->get('/en/wrapped/2026/card.png')->assertNotFound();
    $this->get('/en/explore', $this->inertia)->assertJsonPath('props.edition', null);
});

it('retains the internal comparison but exposes no edition directory or unmatched historic figures', function () {
    $this->travelTo(CarbonImmutable::parse('2025-11-20T12:00:00Z'));
    Synthetic::employees(20, fn ($i) => ['effective_month' => '2025-03', 'gross' => (string) (1500 + 100 * $i)]);
    $this->travelTo(CarbonImmutable::parse('2026-11-20T12:00:00Z'));
    Synthetic::employees(20);
    $this->travelTo(CarbonImmutable::parse('2026-12-20T12:00:00Z'));
    $publisher = app(ReleaseService::class);
    $publisher->publish();
    expect($publisher->explore()['options']['year'])->toBe([2026, 2025]);
    $public = $this->get('/en/wrapped/2026', $this->inertia)->assertOk()
        ->assertJsonMissingPath('props.report.options.year')->assertJsonMissingPath('props.report.years')
        ->assertJsonMissingPath('props.report.previous.p25')->assertJsonPath('props.report.previous.p50', 29500)
        ->assertJsonPath('props.report.change_percent', 20.3)->json('props.report');
    expect(array_keys($public['tracks']['employee']['previous']))->toEqualCanonicalizing(['sample', 'p50']);
    $browser = new Browser($this);
    $browser->send('POST', 'peers', ['year' => '2025'])->assertBadRequest();
    foreach (['2026-12-20T13:00:00Z', '2027-01-09T23:00:00Z'] as $instant) {
        $this->travelTo(CarbonImmutable::parse($instant));
        $this->get('/en/explore', $this->inertia)->assertOk()
            ->assertJsonMissingPath('props.report.options.year')->assertJsonMissingPath('props.report.years');
        (new Browser($this))->send('POST', 'peers')->assertOk()->assertJsonMissingPath('options.year');
    }

    $this->get('/en/wrapped/2026', $this->inertia)->assertNotFound();
    $publisher->publish();
    expect($publisher->wrapped(2026)['years'])->toBe([2026, 2025])
        ->and($publisher->wrapped(2026)['previous']['p50'])->toEqual(2450);
});

it('keeps only benefit pairs present in both comparison periods', function () {
    $summary = [
        'benefits' => ['car' => 80, 'bonus' => 30],
        'benefit_samples' => ['car' => '20–49', 'bonus' => '50–99'],
        'previous' => [
            'p50' => 1000, 'sample' => '50–99', 'p10' => 500,
            'benefits' => ['bonus' => 10, 'pension' => 60], 'benefit_samples' => ['bonus' => '20–49', 'pension' => '20–49'],
        ],
    ];
    expect(Comparison::publicReport($summary)['previous'])->toBe([
        'p50' => 1000, 'sample' => '50–99', 'benefits' => ['bonus' => 10], 'benefit_samples' => ['bonus' => '20–49'],
    ]);
});
