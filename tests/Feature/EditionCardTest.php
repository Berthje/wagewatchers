<?php

declare(strict_types=1);

use App\Domain\Publications\ReleasePolicy;
use Carbon\CarbonImmutable;

it('opens an edition at Brussels midnight and keeps the previous edition until then', function () {
    expect(ReleasePolicy::latestEdition(CarbonImmutable::parse('2026-12-14T22:59:59Z')))->toBe(2025)
        ->and(ReleasePolicy::latestEdition(CarbonImmutable::parse('2026-12-14T23:00:00Z')))->toBe(2026)
        ->and(ReleasePolicy::latestEdition(CarbonImmutable::parse('2027-01-03T11:00:00Z')))->toBe(2026);
});

it('renders canonical social images without reading any salary report', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 12:00:00Z'));
    $images = [];
    foreach (['nl', 'fr', 'de', 'en'] as $locale) {
        $path = "/$locale/wrapped/2026/card.png";
        $response = $this->get($path)->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Content-Language', $locale);
        $bytes = $response->getContent();
        expect(array_slice(getimagesizefromstring($bytes), 0, 2))->toBe([1200, 630]);
        $images[] = hash('sha256', $bytes);
    }
    expect(array_unique($images))->toHaveCount(4);
    $this->get('/en/wrapped/2026/card.png?region=flanders')->assertBadRequest();
    $this->get('/en/wrapped/2027/card.png')->assertNotFound();
    $this->get('/pt/wrapped/2026/card.png')->assertNotFound();
    $older = $this->get('/en/wrapped/2025/card.png')->assertOk();
    expect(hash('sha256', $older->getContent()))->not->toBe($images[3]);
});

it('rejects private or incompatible comparison parameters before rendering', function (string $url) {
    $this->get($url)->assertBadRequest()->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertDontSee('Secret Test');
})->with([
    '/en/compare?gross=5428', '/en/share?company_name=Secret%20Test',
    '/nl/explore?country=BE&region=drenthe', '/en/explore?by=benefit', '/en/explore?track=student&metric=gross_month',
    '/fr/explore?role[]=nurse', '/de/explore?age=withheld', '/nl/manage?key=Secret%20Test',
    '/en/wrapped/2020?query=Secret%20Test',
]);
