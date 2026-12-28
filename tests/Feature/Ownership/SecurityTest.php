<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Feature\Ownership\Browser;

it('requires a valid web CSRF token even with same-origin fetch metadata', function () {
    $browser = new Browser($this);
    $browser->send('POST', 'pairings', [], ['HTTP_X_CSRF_TOKEN' => 'wrong'])->assertStatus(419);
    $browser->send('POST', 'pairings', [], ['HTTP_X_CSRF_TOKEN' => ''])->assertStatus(419);
    $browser->send('POST', 'pairings', [], [
        'HTTP_X_CSRF_TOKEN' => '',
        'HTTP_X_XSRF_TOKEN' => $browser->cookies['XSRF-TOKEN'],
    ])->assertCreated();
    expect(DB::table('device_pairings')->count())->toBe(1);
});

it('rejects external and sibling origins, URL proofs, preflights and unexpected content types', function () {
    $browser = new Browser($this);
    $browser->send('GET', 'session', [], ['HTTP_ORIGIN' => 'https://other.invalid'])->assertForbidden();
    $browser->send('POST', 'pairings', [], ['HTTP_SEC_FETCH_SITE' => 'same-site'])->assertForbidden();
    $browser->send('POST', 'pairings', [], ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->assertForbidden();
    $browser->send('POST', 'pairings?code=fake')->assertStatus(400);
    $browser->send('POST', 'pairings', [], ['HTTP_PRECOGNITION' => 'true'])->assertStatus(400);
    $browser->send('POST', 'pairings', [], ['CONTENT_TYPE' => 'text/plain'])->assertStatus(415);
    $browser->send('POST', 'pairings', ['data' => str_repeat('x', 50000)])->assertStatus(413);
    expect(DB::table('device_pairings')->count())->toBe(0);
});

it('sends no-store for private successes and errors and confines pre-submit cookies to the API', function () {
    $browser = new Browser($this);
    $response = $browser->send('GET', 'session')->assertHeader('Referrer-Policy', 'no-referrer');
    expect($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
    $cookie = $response->getCookie('ww_submit', false);
    expect($cookie->getPath())->toBe('/api')
        ->and($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getDomain())->toBeNull()
        ->and($cookie->getSameSite())->toBe('strict');
    $error = $browser->send('POST', 'pairings/status')->assertNotFound();
    expect($error->headers->get('Cache-Control'))->toContain('no-store');
});

it('binds polling and cancellation to one waiting browser with an absolute expiry', function () {
    $first = new Browser($this);
    $other = new Browser($this);
    $invitation = $first->send('POST', 'pairings')->assertCreated()->json();
    $record = json_encode(DB::table('device_pairings')->first());
    expect($record)->not->toContain($invitation['code'])->not->toContain($invitation['phrase']);
    $other->send('POST', 'pairings/status', $invitation)->assertNotFound();
    $other->send('DELETE', 'pairings')->assertOk();
    $first->send('POST', 'pairings/status')->assertExactJson(['status' => 'waiting']);
    $first->send('DELETE', 'pairings')->assertOk();
    $first->send('POST', 'pairings/status')->assertNotFound();
    $first->send('POST', 'pairings')->assertCreated();
    $this->travel(121)->seconds();
    $first->send('POST', 'pairings/status')->assertNotFound();
});

it('encrypts the optional draft independently of the owner session and never slides its expiry', function () {
    $first = new Browser($this);
    $other = new Browser($this);
    $draft = ['input' => ['company_name' => 'Made Up Firm', 'gross' => '6123.45']];
    $expiry = $first->send('PUT', 'draft', $draft)->assertOk()->json('expires_at');
    $encrypted = DB::table('private_drafts')->value('ciphertext');
    expect($encrypted)->not->toContain('Made Up Firm')->not->toContain('6123.45');
    $other->send('GET', 'draft')->assertExactJson(['input' => null, 'expires_at' => null]);
    $this->travel(12)->hours();
    $first->send('GET', 'session')->assertOk();
    $first->send('GET', 'draft')->assertJson($draft);
    $first->send('PUT', 'draft', ['input' => ['gross' => '5100']])->assertJsonPath('expires_at', $expiry);
    $this->travel(12)->hours();
    $first->send('GET', 'draft')->assertExactJson(['input' => null, 'expires_at' => null]);
    expect(DB::table('private_drafts')->count())->toBe(0);
});

it('erases drafts and outstanding pairings on lock and rejects the old CSRF token', function () {
    $browser = new Browser($this);
    $browser->send('PUT', 'draft', ['input' => ['gross' => '9050']])->assertOk();
    $browser->send('DELETE', 'draft')->assertOk();
    $browser->send('GET', 'draft')->assertJsonPath('input', null);
    $browser->send('PUT', 'draft', ['input' => ['gross' => '8300']])->assertOk();
    $browser->send('POST', 'pairings')->assertCreated();
    $old = clone $browser;
    $browser->send('POST', 'lock')->assertOk();
    expect($browser->csrf)->not->toBe($old->csrf)
        ->and($browser->cookies)->not->toHaveKeys(['ww_draft', 'ww_submit'])
        ->and(DB::table('private_drafts')->count())->toBe(0)
        ->and(DB::table('device_pairings')->count())->toBe(0);
    $old->send('POST', 'pairings')->assertStatus(419);
    $old->send('GET', 'draft')->assertJsonPath('input', null);
});
