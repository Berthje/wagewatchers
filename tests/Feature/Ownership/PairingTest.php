<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Feature\Ownership\Browser;

it('requires matching and deliberate confirmation on each browser, with single-use waiting-session redemption', function () {
    $owner = new Browser($this);
    $waiting = new Browser($this);
    $stranger = new Browser($this);
    $selected = $owner->submit();
    $id = $selected['entry']['series_id'];
    $other = $owner->submit(['gross' => '5300']);
    $invitation = $waiting->send('POST', 'pairings')->assertCreated()->json();
    $request = ['code' => $invitation['code'], 'series_id' => $id];
    $confirmation = ['confirm' => true, 'phrase' => $invitation['phrase']];
    $stranger->send('POST', 'pairings/match', $request)->assertNotFound();
    $owner->send('POST', 'pairings/approve', $request + $confirmation)->assertNotFound();
    $owner->send('POST', 'pairings/match', $request)->assertOk()
        ->assertJsonPath('phrase', $invitation['phrase'])->assertJsonPath('mode', 'owner');
    $waiting->send('POST', 'pairings/status')->assertExactJson(['status' => 'waiting']);
    $waiting->send('POST', 'pairings/redeem', $confirmation)->assertNotFound();
    $owner->send('POST', 'pairings/approve', $request)->assertStatus(422);
    $owner->send('POST', 'pairings/approve', ['phrase' => 'wrong'] + $request + $confirmation)->assertNotFound();
    $owner->send('POST', 'pairings/approve', ['series_id' => $other['entry']['series_id']] + $request + $confirmation)
        ->assertNotFound();
    $owner->send('POST', 'pairings/approve', $request + $confirmation)
        ->assertExactJson(['status' => 'approved', 'mode' => 'owner']);
    $waiting->send('POST', 'pairings/status')->assertExactJson(['status' => 'approved', 'mode' => 'owner']);
    $stranger->send('POST', 'pairings/redeem', $request + $confirmation)->assertNotFound();
    $waiting->send('POST', 'pairings/redeem')->assertStatus(422);
    $waiting->send('POST', 'pairings/redeem', ['phrase' => 'wrong'] + $confirmation)->assertNotFound();
    $waiting->send('POST', 'pairings/redeem', $confirmation)->assertOk()
        ->assertJsonCount(1, 'entries')->assertJsonPath('entries.0.series_id', $id)
        ->assertJsonPath('entries.0.access.mode', 'owner')->assertJsonPath('entries.0.access.fresh_until', null)
        ->assertDontSee($selected['recovery_key'])->assertDontSee($other['entry']['series_id']);
    $waiting->send('POST', 'pairings/redeem', $confirmation)->assertNotFound();
    $waiting->send('POST', "entries/$id/remember", ['confirm' => true])->assertForbidden();
    $owner->send('POST', 'pairings/approve', $request + $confirmation)->assertNotFound();
    expect(DB::table('device_pairings')->count())->toBe(0);
});

it('closes an invitation after five failed confirmations and forbids a browser from approving itself', function () {
    $owner = new Browser($this);
    $id = $owner->submit()['entry']['series_id'];
    $self = $owner->send('POST', 'pairings')->assertCreated()->json();
    $owner->send('POST', 'pairings/match', ['series_id' => $id, 'code' => $self['code']])->assertNotFound();
    $waiting = new Browser($this);
    $invitation = $waiting->send('POST', 'pairings')->assertCreated()->json();
    $request = ['code' => $invitation['code'], 'series_id' => $id, 'confirm' => true];
    $owner->send('POST', 'pairings/match', $request)->assertOk();
    foreach (range(1, 5) as $i) {
        $owner->send('POST', 'pairings/approve', $request + ['phrase' => 'wrong'])->assertNotFound();
    }
    $owner->send('POST', 'pairings/approve', $request + ['phrase' => $invitation['phrase']])->assertNotFound();
    $waiting->send('POST', 'pairings/status')->assertNotFound();
    $waiting->send('GET', 'entries')->assertJsonPath('entries', []);
});

it('invalidates an approved invitation at rotation, lock, cancellation or expiry', function (string $operation) {
    $owner = new Browser($this);
    $id = $owner->submit()['entry']['series_id'];
    $waiting = new Browser($this);
    $invite = $waiting->send('POST', 'pairings')->assertCreated()->json();
    $request = ['series_id' => $id, 'code' => $invite['code'], 'confirm' => true, 'phrase' => $invite['phrase']];
    $owner->send('POST', 'pairings/match', $request)->assertOk();
    $owner->send('POST', 'pairings/approve', $request)->assertOk();
    match ($operation) {
        'rotate' => $owner->send('POST', "entries/$id/rotate", ['confirm' => true])->assertOk(),
        'lock' => $owner->send('POST', 'lock')->assertOk(),
        'cancel' => $waiting->send('DELETE', 'pairings')->assertOk(),
        'expire' => $this->travel(121)->seconds(),
    };
    $waiting->send('POST', 'pairings/redeem', $request)->assertNotFound();
    $waiting->send('GET', 'entries')->assertJsonPath('entries', []);
})->with(['rotate', 'lock', 'cancel', 'expire']);

it('restricts a transfer without fresh proof to ordinary corrections and a nonrenewable fifteen minutes', function () {
    $owner = new Browser($this);
    $entry = $owner->submit()['entry'];
    $id = $entry['series_id'];
    $this->travel(6)->minutes();
    $waiting = new Browser($this);
    $invite = $waiting->send('POST', 'pairings')->assertCreated()->json();
    $request = ['series_id' => $id, 'code' => $invite['code'], 'confirm' => true, 'phrase' => $invite['phrase']];
    $owner->send('POST', 'pairings/match', $request)->assertJsonPath('mode', 'temporary');
    $owner->send('POST', 'pairings/approve', $request)->assertJsonPath('mode', 'temporary');
    $waiting->send('POST', 'pairings/redeem', $request)->assertJsonPath('entries.0.access.mode', 'temporary');
    foreach (['remember', 'revoke', 'rotate', 'ack'] as $action) {
        $waiting->send('POST', "entries/$id/$action", ['confirm' => true])
            ->assertForbidden()->assertJsonPath('code', 'temporary_access');
    }
    $waiting->send('DELETE', "entries/$id", ['confirm' => true])->assertForbidden();
    $waiting->send('DELETE', "entries/$id/".$entry['observation_id'], ['confirm' => true, 'expected_revision' => 1])
        ->assertForbidden();
    $waiting->send('POST', "entries/$id/periods", Browser::submission(['effective_month' => '2026-04']))->assertForbidden();
    $waiting->send('POST', 'pairings/match', $request)->assertForbidden();
    $this->travel(14)->minutes();
    $waiting->send('PATCH', "entries/$id/".$entry['observation_id'], [
        'expected_revision' => 1, 'input' => ['gross' => '5150'] + $entry['input'],
    ])->assertOk()->assertJsonPath('entry.revision', 2);
    $owner->send('GET', 'entries')->assertJsonPath('entries.0.input.gross', '5150.00');
    $this->travel(61)->seconds();
    $waiting->send('GET', 'entries')->assertJsonPath('entries', []);
});
