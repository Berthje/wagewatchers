<?php

declare(strict_types=1);

use App\Domain\Ownership\Capabilities;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Ownership\Browser;

it('protects feedback status with a separate purpose-specific key and exposes no list or message', function () {
    $browser = new Browser($this);
    $submitted = [
        'message' => 'Private fictional request',
        'category' => 'privacy',
        'contact' => 'fictional@example.net',
        'contact_consent' => true,
    ];
    $result = $browser->send('POST', 'feedback', $submitted)->assertCreated()->json();
    expect($result)->toHaveKeys(['status_key', 'status'])->toHaveCount(2);
    $first = DB::table('feedback_tickets')->first();
    $second = $browser->send('POST', 'feedback', ['message' => 'A second report', 'category' => 'bug'])
        ->assertCreated()->json('status_key');
    expect(json_encode($first))->not->toContain('fictional')->not->toContain($result['status_key'])
        ->and(json_encode(DB::table('feedback_contacts')->first()))->not->toContain('example.net');
    DB::table('feedback_tickets')->where('id', $first->id)->update([
        'status' => 'reviewing',
        'reply_ciphertext' => Crypt::encryptString('Received for review.'),
    ]);
    $other = new Browser($this);
    $other->send('GET', 'feedback')->assertStatus(405);
    $other->send('GET', 'feedback/'.$first->id)->assertNotFound();
    $other->send('GET', 'feedback/export')->assertNotFound();
    $other->send('POST', 'feedback/status', ['key' => $first->id])->assertNotFound();
    $other->send('POST', 'feedback/status', ['key' => $second, 'id' => $first->id])
        ->assertExactJson(['status' => 'received', 'reply' => null]);
    $other->send('POST', 'feedback/status', ['key' => $result['status_key']])
        ->assertExactJson(['status' => 'reviewing', 'reply' => 'Received for review.']);
    $other->send('POST', 'feedback/status', ['key' => Capabilities::issue(Capabilities::ENTRY)[0]])->assertNotFound();
});

it('requires explicit contact consent and disallows private keys, unsupported reasons and traps', function () {
    $browser = new Browser($this);
    $body = ['category' => 'calculation', 'message' => 'A test report'];
    foreach ([
        ['contact' => 'user@example.net'],
        ['contact' => 'user@example.net', 'contact_consent' => 1],
        ['message' => Capabilities::issue(Capabilities::ENTRY)[0]],
        ['category' => 'unbelievable_salary'],
        ['website' => 'https://spam.invalid'],
    ] as $invalid) {
        $browser->send('POST', 'feedback', $invalid + $body)->assertStatus(422);
    }
    expect(DB::table('feedback_tickets')->count())->toBe(0)
        ->and(DB::table('feedback_contacts')->count())->toBe(0);
});

it('limits anonymous feedback and returns a finite retry interval', function () {
    $browser = new Browser($this);
    $body = ['category' => 'idea', 'message' => 'A test idea'];
    foreach (range(1, 5) as $i) {
        $browser->send('POST', 'feedback', $body)->assertCreated();
    }
    $browser->send('POST', 'feedback', $body)->assertStatus(429)->assertHeader('Retry-After');
    $this->travel(601)->seconds();
    $browser->send('POST', 'feedback', $body)->assertCreated();
});
