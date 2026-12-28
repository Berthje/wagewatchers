<?php

declare(strict_types=1);

use App\Domain\Ownership\Capabilities;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Ownership\Browser;

it('fails closed without a provisioned operator, the requested permission and a valid passphrase', function () {
    config(['app.triage_operators' => []]);
    $this->artisan('wagewatchers:triage', ['operator' => 'operator', 'action' => 'inbox'])
        ->expectsOutput('Access denied.')->assertFailed();
    $secret = Capabilities::secret();
    config(['app.triage_operators' => [
        'operator' => ['hash' => password_hash($secret, PASSWORD_BCRYPT, ['cost' => 4]), 'permissions' => ['inbox']],
    ]]);
    $this->artisan('wagewatchers:triage', ['operator' => 'operator', 'action' => 'contact'])
        ->expectsOutput('Access denied.')->assertFailed();
    $this->artisan('wagewatchers:triage', ['operator' => 'operator', 'action' => 'inbox'])
        ->expectsQuestion('Operator passphrase', 'wrong')->expectsOutput('Access denied.')->assertFailed();
    $this->artisan('wagewatchers:triage', ['operator' => 'operator', 'action' => 'inbox'])
        ->expectsQuestion('Operator passphrase', $secret)->assertSuccessful();
    expect(DB::table('feedback_access_log')->where('action', 'denied')->count())->toBe(3)
        ->and(DB::table('feedback_access_log')->where('action', 'inbox')->count())->toBe(1)
        ->and(json_encode(DB::table('feedback_access_log')->get()))->not->toContain($secret);
});

it('authorises message, reply and contact separately and removes closed data after retention', function () {
    $secret = Capabilities::secret();
    config(['app.triage_operators' => [
        'operator' => ['hash' => password_hash($secret, PASSWORD_BCRYPT, ['cost' => 4]), 'permissions' => ['show', 'reply', 'contact']],
    ]]);
    $browser = new Browser($this);
    $status = $browser->send('POST', 'feedback', [
        'category' => 'idea', 'contact' => 'fictional@example.net', 'contact_consent' => true,
        'message' => 'A fictional sample message.',
    ])->assertCreated()->json('status_key');
    $args = ['operator' => 'operator', 'ticket' => DB::table('feedback_tickets')->value('id')];

    $this->artisan('wagewatchers:triage', $args + ['action' => 'show'])
        ->expectsQuestion('Operator passphrase', $secret)
        ->expectsOutput('A fictional sample message.')->doesntExpectOutput('fictional@example.net')
        ->assertSuccessful();
    $this->artisan('wagewatchers:triage', $args + ['action' => 'contact'])
        ->expectsQuestion('Operator passphrase', $secret)
        ->expectsOutput('fictional@example.net')->doesntExpectOutput('A fictional sample message.')
        ->assertSuccessful();
    $this->artisan('wagewatchers:triage', $args + ['action' => 'reply'])
        ->expectsQuestion('Operator passphrase', $secret)
        ->expectsChoice('Status', 'closed', ['received', 'reviewing', 'resolved', 'closed'])
        ->expectsQuestion('Public reply without contact details, links, private facts or keys', 'Thanks for your feedback.')
        ->expectsConfirmation('Replace the visible status and reply for this ticket?', 'yes')
        ->assertSuccessful();
    $browser->send('POST', 'feedback/status', ['key' => $status])
        ->assertExactJson(['status' => 'closed', 'reply' => 'Thanks for your feedback.']);
    expect(DB::table('feedback_access_log')->count())->toBe(3)
        ->and(json_encode(DB::table('feedback_access_log')->get()))->not->toContain('fictional');
    $this->travel(91)->days();
    $browser->send('GET', 'session')->assertOk();
    $browser->send('POST', 'feedback/status', ['key' => $status])->assertNotFound();
    $this->artisan('wagewatchers:prune')->assertSuccessful();
    expect(DB::table('feedback_tickets')->count())->toBe(0)
        ->and(DB::table('feedback_contacts')->count())->toBe(0)
        ->and(DB::table('feedback_access_log')->count())->toBe(0);
});

it('verifies earlier ticket secrets during a managed digest-key rotation', function () {
    $browser = new Browser($this);
    $original = config('app.ownership_key') ?: config('app.key');
    $status = $browser->send('POST', 'feedback', ['category' => 'abuse', 'message' => 'A sample report.'])
        ->assertCreated()->json('status_key');
    config([
        'app.ownership_key' => Capabilities::secret(),
        'app.ownership_key_version' => 2,
        'app.ownership_previous_keys' => [1 => $original],
    ]);
    $browser->send('POST', 'feedback/status', ['key' => $status])->assertOk();
    config(['app.ownership_previous_keys' => []]);
    $browser->send('POST', 'feedback/status', ['key' => $status])->assertNotFound();
});
