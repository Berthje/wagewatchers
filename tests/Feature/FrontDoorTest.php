<?php

use App\Support\Language;
use Carbon\CarbonImmutable;

it('negotiates language by quality then order on neutral pages', function ($header, $locale) {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 00:00:00 Europe/Brussels'));
    $this->withHeader('Accept-Language', $header)->withCookie('ww_language', 'fr')
        ->get('/wrapped/2026')->assertRedirect("/$locale/wrapped/2026");
})->with([
    ['fr;q=0.1, nl-BE;q=0.9, de;q=0.9', 'nl'],
    ['es-ES, en-US;q=0.8, de-DE;q=0.6', 'en'],
    ['fr;q=0, *;q=0.5, de-AT;q=0.5', 'de'],
    ['--de, fr;q=1.1, nl;q=0.01', 'nl'],
]);

it('can discover browser languages with a plain fallback link', function () {
    $this->withHeader('Accept-Language', '')->withCookie('ww_language', 'de')->get('/')
        ->assertOk()->assertSee('/de/explore')->assertSee('/choose.js');
    $this->withServerVariables(['WW_COUNTRY' => 'NL'])->withCookie('ww_language', 'de')->get('/')
        ->assertOk()->assertSee('/nl/explore');
    $this->withServerVariables(['WW_COUNTRY' => 'BE'])->withHeader('WW-Country', 'NL')->withCookie('ww_language', 'de')
        ->withHeader('Accept-Language', 'de;q=0')->get('/')
        ->assertOk()->assertSee('/en/explore');
    expect(Language::candidates('fr_CA;q=1, de;q=0.42, nl;q=0.42')[0])->toBe('de');
});

it('does not expose feedback or cache private errors', function () {
    $this->getJson('/api/reports')->assertNotFound()
        ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeader('Referrer-Policy', 'no-referrer')->assertHeaderMissing('Access-Control-Allow-Origin');
    $this->getJson('/api/reports/1')->assertNotFound();
});

it('prevents owner operations on the synthetic preview host', function () {
    config(['app.preview' => true]);
    $this->getJson('/api/vocabulary/en/GB')->assertOk()->assertJsonPath('packs.GB.currency', 'GBP');
    $this->getJson('/api/vocabulary/nl/jobs')->assertOk()->assertJsonPath('roles.dentist.label', 'Tandarts');
    $this->getJson('/api/vocabulary/fr/terms-BE')->assertOk()->assertJsonStructure(['terms']);
    $this->getJson('/api/entries')->assertForbidden()->assertJsonPath('code', 'read_only_preview');
    $this->postJson('/api/feedback', [])->assertForbidden();
});
