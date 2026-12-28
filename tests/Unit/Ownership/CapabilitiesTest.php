<?php

declare(strict_types=1);

use App\Domain\Ownership\Capabilities;
use Tests\TestCase;

uses(TestCase::class);

it('separates the purpose and preserves the meaning of decimal strings, lists and unknowns in confirmations', function () {
    $input = ['gross' => '1000.20', 'answers' => ['b' => false, 'a' => true], 'periods' => [1, 2]];
    $reordered = ['periods' => [1, 2], 'answers' => ['a' => true, 'b' => false], 'gross' => '1000.20'];
    $digest = Capabilities::fingerprint('one', $input);
    expect(Capabilities::fingerprint('one', $reordered))->toBe($digest)
        ->and(Capabilities::fingerprint('two', $input))->not->toBe($digest)
        ->and(Capabilities::fingerprint('one', ['gross' => '1000.2'] + $input))->not->toBe($digest)
        ->and(Capabilities::fingerprint('one', ['periods' => [2, 1]] + $input))->not->toBe($digest)
        ->and(Capabilities::fingerprint('one', ['answers' => ['a' => true]] + $input))->not->toBe($digest);
});

it('requires a separate ownership secret in deployed environments', function () {
    app()->instance('env', 'production');
    config(['app.ownership_key' => null]);
    expect(fn () => Capabilities::issue(Capabilities::ENTRY))->toThrow(LogicException::class);
});
