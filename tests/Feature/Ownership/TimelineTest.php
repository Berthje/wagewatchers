<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Feature\Ownership\Browser;

it('rejects cross-series changes, guessed paths and stale revisions even on a connected browser', function () {
    $browser = new Browser($this);
    $first = $browser->submit()['entry'];
    $other = new Browser($this);
    $second = $other->submit(['gross' => '5200'])['entry'];
    $target = 'entries/'.$first['series_id'];
    $period = $target.'/'.$first['observation_id'];
    $edit = ['input' => ['gross' => '6100'] + $first['input'], 'expected_revision' => 1];

    $other->send('PATCH', $period, $edit)->assertNotFound();
    $other->send('DELETE', $target, ['confirm' => true])->assertNotFound();
    $other->send('POST', $target.'/periods', Browser::submission(['effective_month' => '2026-04']))->assertNotFound();
    $other->send('POST', $target.'/rotate', ['confirm' => true])->assertNotFound();
    $browser->send('PATCH', $target.'/'.$second['observation_id'], $edit)->assertNotFound();
    $browser->send('PATCH', $target.'/invalid', $edit)->assertNotFound();
    $browser->send('PATCH', $period, $edit)->assertOk()->assertJsonPath('entry.revision', 2);
    $browser->send('PATCH', $period, $edit)->assertStatus(409)->assertJsonPath('code', 'stale_revision');
    $browser->send('DELETE', $period, ['confirm' => true, 'expected_revision' => 1])->assertStatus(409);
    $browser->send('GET', 'entries')->assertJsonPath('entries.0.input.gross', '6100.00');
    $other->send('GET', 'entries')->assertJsonPath('entries.0.input.gross', '5200.00');
    expect(DB::table('revisions')->count())->toBe(3);
});

it('links only an explicit later period and erases one observation or the full private history', function () {
    $owner = new Browser($this);
    $other = new Browser($this);
    $receipt = $owner->submit(['notes' => 'Fictional note']);
    $series = $receipt['entry']['series_id'];
    $first = $receipt['entry']['observation_id'];
    $key = $receipt['recovery_key'];
    $other->send('POST', 'restore', ['key' => $key])->assertOk();

    $later = Browser::submission(['effective_month' => '2026-04', 'gross' => '4400']);
    $owner->send('POST', "entries/$series/periods", Browser::submission(['effective_month' => '2026-02']))->assertStatus(422);
    $saved = $owner->send('POST', "entries/$series/periods", $later)->assertCreated()
        ->assertJsonPath('entry.series_id', $series)->assertJsonMissingPath('recovery_key')->json('entry');
    $owner->send('POST', "entries/$series/periods", $later)->assertOk()->assertJsonPath('replayed', true);
    $other->send('GET', 'entries')->assertJsonCount(2, 'entries')
        ->assertJsonPath('entries.0.input.gross', '4400.00')->assertJsonPath('entries.1.input.gross', '4000.00');
    $owner->send('DELETE', "entries/$series/$first", ['confirm' => 'true', 'expected_revision' => 1])->assertStatus(422);
    $owner->send('DELETE', "entries/$series/$first", ['confirm' => true, 'expected_revision' => 1])->assertOk();
    $other->send('GET', 'entries')->assertJsonCount(1, 'entries');
    $owner->send('DELETE', "entries/$series/".$saved['observation_id'], ['confirm' => true, 'expected_revision' => 1])
        ->assertStatus(422);
    $owner->send('DELETE', "entries/$series")->assertStatus(422);
    $owner->send('DELETE', "entries/$series", ['confirm' => true])->assertOk();
    $owner->send('GET', 'entries')->assertJsonPath('entries', []);
    $other->send('GET', 'entries')->assertJsonPath('entries', []);
    $other->send('POST', 'restore', ['key' => $key])->assertNotFound();
    foreach (['entry_series', 'observations', 'revisions', 'entry_private_details', 'metric_facts', 'submission_consents',
        'recovery_keys', 'entry_grants', 'remembered_devices', 'device_pairings'] as $table) {
        expect(DB::table($table)->count())->toBe(0);
    }
    expect(DB::table('deletion_ledger')->count())->toBe(2);
});
