<?php

declare(strict_types=1);

use App\Domain\Ownership\Capabilities;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Ownership\Browser;

it('previews without saving and requires affirmative adult confirmation and consent for manual submissions', function () {
    $browser = new Browser($this);
    $body = Browser::submission();
    $browser->send('POST', 'preview', ['input' => $body['input']])
        ->assertOk()->assertJsonPath('input.gross', '4000.00');
    foreach ([
        ['adult' => false], ['adult' => 1], ['adult' => 'yes'], ['consent' => 'true'], ['consent' => false],
        ['website' => 'a trap'], ['idempotency_key' => null], ['input' => ['gross' => '0']],
    ] as $invalid) {
        $browser->send('POST', 'entries', $invalid + $body)->assertStatus(422);
    }
    expect(DB::table('private_drafts')->count())->toBe(0)
        ->and(DB::table('entry_series')->count())->toBe(0)
        ->and(DB::table('submission_receipts')->count())->toBe(0);

    $browser->send('PUT', 'draft', ['input' => $body['input']])->assertOk();
    $browser->send('POST', 'entries', ['source' => 'legacy'] + $body)->assertCreated();
    expect(DB::table('observations')->value('source'))->toBe('website')
        ->and(DB::table('submission_consents')->count())->toBe(1)
        ->and(DB::table('private_drafts')->count())->toBe(0);
});

it('returns a recovery key once, rotates proof sessions and scopes each series independently', function () {
    $first = new Browser($this);
    $other = new Browser($this);
    $oldCsrf = $first->csrf;
    $receipt = $first->submit(['notes' => 'Private sample note']);
    $key = $receipt['recovery_key'];
    $id = $receipt['entry']['series_id'];
    $record = DB::table('recovery_keys')->first();

    expect($key)->toMatch('/^WW1(?:-[A-F0-9]{8}){12}$/')
        ->and($record->series_id)->toBe($id)
        ->and($record->secret_digest)->toHaveLength(64)
        ->and(json_encode($record))->not->toContain($key)
        ->and(json_encode(session()->all()))->not->toContain($key)->not->toContain('Private sample note')
        ->and($first->csrf)->not->toBe($oldCsrf);
    $first->send('GET', 'entries')->assertJsonCount(1, 'entries')->assertDontSee($key);
    $second = $first->submit(['gross' => '5000']);
    expect($second['recovery_key'])->not->toBe($key);
    $first->send('GET', 'entries')->assertJsonCount(2, 'entries');
    $other->send('GET', 'entries')->assertJsonPath('entries', []);
    foreach ([$id, $record->locator, $receipt['entry']['observation_id'], $key.'0', Capabilities::issue(Capabilities::FEEDBACK)[0]] as $bad) {
        $other->send('POST', 'restore', ['key' => $bad])->assertNotFound()->assertExactJson(['code' => 'unavailable']);
    }

    $anonymous = clone $other;
    $other->send('POST', 'restore', ['key' => strtolower(str_replace('-', ' ', $key))])
        ->assertOk()->assertJsonCount(1, 'entries')->assertJsonPath('entries.0.series_id', $id)->assertDontSee($key);
    expect($other->csrf)->not->toBe($anonymous->csrf);
    $anonymous->send('GET', 'entries')->assertJsonPath('entries', []);
    $other->send('GET', 'entries')->assertJsonCount(1, 'entries')->assertJsonPath('entries.0.input.notes', 'Private sample note');
    $other->send('POST', 'feedback/status', ['key' => $key])->assertNotFound();
});

it('supports explicit same-origin recovery by HTML form without putting credentials in a redirect', function () {
    $owner = new Browser($this);
    $receipt = $owner->submit();
    $form = new Browser($this);
    $form->send('POST', 'restore', ['_token' => $form->csrf, 'key' => $receipt['recovery_key']],
        ['HTTP_X_CSRF_TOKEN' => '', 'HTTP_ACCEPT' => 'text/html'], true)
        ->assertStatus(303)->assertRedirect('/manage');
    $form->send('GET', 'entries')->assertJsonPath('entries.0.series_id', $receipt['entry']['series_id']);
});

it('recovers a lost response only with the pre-submit scope, original payload and matching UUID', function () {
    $browser = new Browser($this);
    $prior = clone $browser;
    $other = new Browser($this);
    $submission = Browser::submission();
    $lost = $browser->send('POST', 'entries', $submission)->assertCreated()->json();
    $id = $lost['entry']['series_id'];
    $other->send('POST', 'entries', $submission)->assertStatus(409)->assertDontSee($id);

    // The browser never received the rotated session cookie. Its old CSRF token is stale.
    $prior->send('POST', 'entries', $submission)->assertStatus(419);
    $prior->send('GET', 'session')->assertOk();
    $changed = $submission;
    $changed['input']['gross'] = '7000';
    $prior->send('POST', 'entries', $changed)->assertStatus(409);
    $replacement = $prior->send('POST', 'entries', $submission)->assertOk()
        ->assertJsonPath('replayed', true)->assertJsonPath('entry.series_id', $id)->json('recovery_key');
    expect($replacement)->not->toBeNull()->not->toBe($lost['recovery_key'])
        ->and(DB::table('entry_series')->count())->toBe(1)
        ->and(DB::table('recovery_keys')->whereNull('revoked_at')->count())->toBe(1);
    $browser->send('GET', 'entries')->assertJsonPath('entries', []);
    $other->send('POST', 'restore', ['key' => $lost['recovery_key']])->assertNotFound();
    $prior->send('POST', "entries/$id/ack")->assertOk();
    $prior->send('POST', 'entries', $submission)->assertOk()->assertJsonPath('recovery_key', null);
    $other->send('POST', 'restore', ['key' => $replacement])->assertOk();

    $prior->send('POST', 'lock')->assertOk();
    $prior->send('GET', 'session')->assertOk();
    $prior->send('POST', 'entries', $submission)->assertStatus(409);
});

it('expires pre-submit scopes and keeps a short tombstone after erasing an interrupted write', function () {
    $browser = new Browser($this);
    $submission = Browser::submission();
    $this->travel(601)->seconds();
    $browser->send('POST', 'entries', $submission)->assertStatus(419);
    $browser->send('GET', 'session')->assertOk();
    $id = $browser->send('POST', 'entries', $submission)->assertCreated()->json('entry.series_id');
    $browser->send('DELETE', "entries/$id", ['confirm' => true])->assertOk();
    $browser->send('POST', 'entries', $submission)->assertStatus(409);
    $row = DB::table('submission_receipts')->first();
    expect($row->series_id)->toBeNull()->and($row->payload_digest)->toBeNull()
        ->and($row->scope_digest)->toBeNull()->and(DB::table('entry_series')->count())->toBe(0);
    $this->travel(2)->days();
    $this->artisan('wagewatchers:prune')->assertSuccessful();
    expect(DB::table('submission_receipts')->count())->toBe(0)
        ->and(DB::table('deletion_ledger')->count())->toBe(1);
});

it('asks for real warnings and remembers the reason only for the confirmed input', function () {
    $browser = new Browser($this);
    $body = Browser::submission(['gross' => '48000']);
    $browser->send('POST', 'entries', $body)->assertStatus(422)
        ->assertJsonValidationErrors(['confirmed_warnings'])->assertJsonPath('warnings.0', 'check_monthly_pay');
    $body['confirmed_warnings'] = ['unrelated'];
    $browser->send('POST', 'entries', $body)->assertStatus(422);
    $body['confirmed_warnings'] = ['check_monthly_pay'];
    $entry = $browser->send('POST', 'entries', $body)->assertCreated()->json('entry');
    $path = 'entries/'.$entry['series_id'].'/'.$entry['observation_id'];
    expect(DB::table('warning_confirmations')->count())->toBe(1);
    $different = $body['input'];
    $different['gross'] = '48001';
    $browser->send('PATCH', $path, ['input' => $different, 'expected_revision' => 1])
        ->assertStatus(422)->assertJsonValidationErrors(['confirmed_warnings']);
    $browser->send('PATCH', $path, ['input' => $body['input'], 'expected_revision' => 1])->assertOk();
});

it('limits new submissions per session while identical retries and other contributors stay independent', function () {
    $browser = new Browser($this);
    foreach (range(1, 5) as $i) {
        $body = Browser::submission();
        $id = $browser->send('POST', 'entries', $body)->assertCreated()->json('entry.series_id');
    }
    $browser->send('POST', "entries/$id/ack")->assertOk();
    $browser->send('POST', 'entries', $body)->assertOk()->assertJsonPath('replayed', true);
    $browser->send('POST', 'entries', Browser::submission())->assertStatus(429)->assertHeader('Retry-After');
    (new Browser($this))->submit();
    expect(DB::table('observations')->count())->toBe(6);
    $this->travel(601)->seconds();
    $browser->send('GET', 'session')->assertOk();
    $browser->submit();
    expect(DB::table('observations')->count())->toBe(7);
});
