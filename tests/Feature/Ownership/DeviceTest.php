<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Ownership\Browser;

it('requires fresh proof to replace or disconnect access and revokes devices atomically by series', function () {
    $owner = new Browser($this);
    $receipt = $owner->submit();
    $key = $receipt['recovery_key'];
    $id = $receipt['entry']['series_id'];
    $other = new Browser($this);
    $otherId = $other->submit(['gross' => '5100'])['entry']['series_id'];
    $other->send('POST', 'restore', ['key' => $key])->assertOk();
    $other->send('POST', "entries/$id/remember", ['confirm' => true])->assertOk();
    $this->travel(301)->seconds();
    foreach (['rotate', 'revoke', 'remember'] as $action) {
        $owner->send('POST', "entries/$id/$action", ['confirm' => true])
            ->assertForbidden()->assertJsonPath('code', 'fresh_proof_required');
    }
    $owner->send('DELETE', "entries/$id", ['confirm' => true])->assertForbidden();
    $owner->send('POST', 'restore', ['key' => $key])->assertOk();
    $owner->send('POST', "entries/$id/revoke")->assertStatus(422);
    $owner->send('POST', "entries/$id/revoke", ['confirm' => true])->assertOk();
    $other->send('GET', 'entries')->assertJsonCount(1, 'entries')->assertJsonPath('entries.0.series_id', $otherId);
    expect(DB::table('remembered_devices')->count())->toBe(0);
    $other->send('POST', 'restore', ['key' => $key])->assertOk();

    $new = $owner->send('POST', "entries/$id/rotate", ['confirm' => true])->assertOk()->json('recovery_key');
    expect($new)->not->toBe($key)
        ->and(DB::table('recovery_keys')->where('series_id', $id)->whereNotNull('revoked_at')->count())->toBe(1);
    $other->send('GET', 'entries')->assertJsonCount(1, 'entries')->assertJsonPath('entries.0.series_id', $otherId);
    $owner->send('GET', 'entries')->assertJsonPath('entries.0.series_id', $id);
    $other->send('POST', 'restore', ['key' => $key])->assertNotFound();
    $other->send('POST', 'restore', ['key' => $new])->assertOk();
});

it('rotates opt-in device credentials on resume and does not silently grant fresh proof or extend 90 days', function () {
    $owner = new Browser($this);
    $id = $owner->submit()['entry']['series_id'];
    expect($owner->cookies)->not->toHaveKey('ww_devices');
    $expires = $owner->send('POST', "entries/$id/remember", ['confirm' => true])->assertOk()->json('remembered_until');
    $stolen = new Browser($this);
    $stolen->cookies['ww_devices'] = $owner->cookies['ww_devices'];
    $oldDigest = DB::table('remembered_devices')->value('digest');

    $this->travel(1)->days();
    $owner->send('GET', 'entries')->assertJsonCount(1, 'entries')
        ->assertJsonPath('entries.0.access.remembered_until', $expires)->assertJsonPath('entries.0.access.fresh_until', null);
    expect(DB::table('remembered_devices')->value('digest'))->not->toBe($oldDigest);
    $stolen->send('GET', 'entries')->assertJsonPath('entries', []);
    $owner->send('POST', "entries/$id/rotate", ['confirm' => true])->assertForbidden();
    $this->travel(88)->days();
    $owner->send('GET', 'entries')->assertJsonCount(1, 'entries')->assertJsonPath('entries.0.access.remembered_until', $expires);
    $this->travel(2)->days();
    $owner->send('GET', 'entries')->assertJsonPath('entries', []);
    $this->artisan('wagewatchers:prune')->assertSuccessful();
    expect(DB::table('remembered_devices')->count())->toBe(0);
});

it('locks all local grants and remembered proofs without disconnecting an unrelated device', function () {
    $browser = new Browser($this);
    $other = new Browser($this);
    $first = $browser->submit();
    $second = $browser->submit(['gross' => '5400']);
    foreach ([$first, $second] as $entry) {
        $browser->send('POST', 'entries/'.$entry['entry']['series_id'].'/remember', ['confirm' => true])->assertOk();
    }
    $other->send('POST', 'restore', ['key' => $first['recovery_key']])->assertOk();
    $beforeLock = clone $browser;
    $browser->send('POST', 'lock')->assertOk();
    $browser->send('GET', 'entries')->assertJsonPath('entries', []);
    $beforeLock->send('GET', 'entries')->assertJsonPath('entries', []);
    $other->send('GET', 'entries')->assertJsonCount(1, 'entries');
    expect(DB::table('entry_grants')->count())->toBe(1)
        ->and(DB::table('remembered_devices')->count())->toBe(0);
});

it('enforces a 30-minute idle limit even with an otherwise active session', function () {
    $browser = new Browser($this);
    $entry = $browser->submit()['entry'];
    $until = Carbon::parse($entry['access']['expires_at']);
    expect((int) round(now()->diffInMinutes($until)))->toBe(30);
    $this->travel(25)->minutes();
    $browser->send('GET', 'session')->assertOk();
    $this->travel(6)->minutes();
    $browser->send('GET', 'entries')->assertJsonPath('entries', []);
});

it('expires continuously used ordinary grants after eight hours', function () {
    $browser = new Browser($this);
    $browser->submit();
    foreach (range(1, 19) as $i) {
        $this->travel(25)->minutes();
        $browser->send('GET', 'entries')->assertJsonCount(1, 'entries');
    }
    $this->travel(6)->minutes();
    $browser->send('GET', 'entries')->assertJsonPath('entries', []);
});

it('declines guessed credentials consistently and throttles repeated recovery requests', function () {
    $browser = new Browser($this);
    foreach (range(1, 10) as $i) {
        $browser->send('POST', 'restore', ['key' => 'a guessed credential'])->assertNotFound();
    }
    $browser->send('POST', 'restore', ['key' => 'guess again'])->assertStatus(429)->assertHeader('Retry-After');
    $browser->send('GET', 'entries')->assertJsonPath('entries', []);
});
