<?php

use App\Support\Comparison;

it('keeps only valid public selectors across neutral and localised links', function () {
    $this->withHeader('Accept-Language', 'nl-BE')
        ->get('/explore?country=NL&by=age&role=process_operator&secret=never&name=ignored')
        ->assertRedirect('/nl/explore?country=NL&role=process_operator&by=age');
    $this->withHeader('Accept-Language', 'de-DE')
        ->get('/fr?track=student&metric=student_gross_hour')
        ->assertRedirect('/fr/explore?track=student&metric=student_gross_hour');
    $this->withHeader('Accept-Language', '')
        ->get('/compare?track=freelance_sole_trader&metric=hour_rate&key=private-value')
        ->assertOk()->assertSee('/en/compare?track=freelance_sole_trader&amp;metric=hour_rate', false)
        ->assertDontSee('private-value')->assertSee('/choose.js');
    $this->withHeader('Accept-Language', 'fr-FR')->get('/feedback?key=private-value')
        ->assertRedirect('/fr/feedback');
});

it('treats a textual or numeric outlier option consistently', function () {
    foreach (['true', true, '1', 1] as $choice) {
        expect(Comparison::filters(['include_outliers' => $choice])['include_outliers'])->toBeTrue();
    }
    foreach (['false', false, '0', 0] as $choice) {
        expect(Comparison::filters(['include_outliers' => $choice])['include_outliers'])->toBeFalse();
    }
});

it('localises stale and invalid web links without reflecting the requested path', function ($url, $status, $lang, $text) {
    $this->withHeader('Accept-Language', 'nl')->get($url)
        ->assertStatus($status)->assertHeader('Content-Language', $lang)
        ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee($text)->assertSee('href="/'.$lang.'/explore"', false)
        ->assertDontSee('private-value')->assertDontSee('choose.js');
})->with([
    ['/fr/invalid/private-value', 404, 'fr', 'Page introuvable'],
    ['/de/wrapped/2099', 404, 'de', 'Seite nicht gefunden'],
    ['/en/explore?role=other', 400, 'en', 'invalid filter'],
    ['/en/explore?family=other', 400, 'en', 'invalid filter'],
    ['/en/compare?key=private-value', 400, 'en', 'invalid filter'],
    ['/explore?region=private-value', 400, 'nl', 'ongeldig filter'],
    ['/private-value', 404, 'nl', 'Pagina niet gevonden'],
]);

it('keeps the branded 404 usable without JavaScript and gives other errors their real number', function () {
    $this->get('/nl/verkeerde-link')
        ->assertNotFound()->assertSee('/prism.webp')->assertSee('/support.webp')
        ->assertSee('>404</span>', false)->assertSee('prefers-reduced-motion')
        ->assertSee('href="/nl/explore"', false)->assertSee('Bekijk lonen');
    $this->get('/en/explore?role=other')
        ->assertStatus(400)->assertSee('>400</span>', false)->assertDontSee('/support.webp');
});

it('keeps JSON errors machine-readable', function () {
    $this->getJson('/api/reports')->assertNotFound()->assertHeader('Content-Type', 'application/json')
        ->assertDontSee('prism.webp');
    $this->getJson('/fr/explore?role=other')->assertStatus(400)->assertHeader('Content-Type', 'application/json');
});
