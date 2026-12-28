<?php

declare(strict_types=1);

use App\Domain\Ownership\Capabilities;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Ownership\Browser;

it('refuses private keys in feedback, saved drafts and entry fields', function () {
    $device = new Browser($this);
    $key = Capabilities::issue(Capabilities::ENTRY)[0];
    $device->send('PUT', 'draft', ['input' => ['notes' => $key]])->assertStatus(422);
    $device->send('POST', 'entries', Browser::submission(['company_name' => $key]))->assertStatus(422);
    $device->send('POST', 'feedback', ['message' => $key, 'category' => 'privacy'])->assertStatus(422);
    expect(DB::table('private_drafts')->count())->toBe(0)
        ->and(DB::table('feedback_tickets')->count())->toBe(0)
        ->and(DB::table('entry_series')->count())->toBe(0);
});

it('slows a burst of identical normalised submissions without treating a pay figure as identity', function () {
    foreach (range(1, 12) as $i) {
        (new Browser($this))->submit(['notes' => "Sample $i"]);
    }
    $device = new Browser($this);
    $device->send('POST', 'entries', Browser::submission(['gross' => '4000.00']))->assertStatus(429);
    $device->submit(['experience' => '6_10']);
    $this->travel(121)->seconds();
    $device->submit();
    expect(DB::table('observations')->count())->toBe(14);
});

it('expires unacknowledged recovery before an old retry can extend fresh proof', function () {
    $device = new Browser($this);
    $submission = Browser::submission();
    $original = $device->send('POST', 'entries', $submission)->assertCreated()->json('recovery_key');
    $this->travel(301)->seconds();
    $device->send('POST', 'entries', $submission)->assertJsonPath('recovery_key', null);
    expect(DB::table('recovery_keys')->count())->toBe(1);
    $device->send('POST', 'restore', ['key' => $original])->assertOk();
    $this->travel(301)->seconds();
    $this->artisan('wagewatchers:prune')->assertSuccessful();
    $device->send('GET', 'session')->assertOk();
    $device->send('POST', 'entries', $submission)->assertStatus(409);
    expect(DB::table('observations')->count())->toBe(1);
});

it('does not reinsert a submitted entry after an ownership secret rotation', function () {
    $device = new Browser($this);
    $submission = Browser::submission();
    $key = $device->send('POST', 'entries', $submission)->assertCreated()->json('recovery_key');
    config([
        'app.ownership_previous_keys' => [1 => config('app.ownership_key') ?: config('app.key')],
        'app.ownership_key_version' => 2,
        'app.ownership_key' => Capabilities::secret(),
    ]);
    $device->send('POST', 'entries', $submission)->assertStatus(409);
    $device->send('POST', 'restore', ['key' => $key])->assertOk()->assertJsonCount(1, 'entries');
    expect(DB::table('observations')->count())->toBe(1);
});
