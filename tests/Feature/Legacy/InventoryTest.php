<?php

declare(strict_types=1);

use App\Domain\Legacy\Inventory;
use App\Domain\Legacy\LegacyEnvironment;
use App\Domain\Legacy\SourceReader;
use Tests\Feature\Legacy\LegacyFixture;

beforeEach(function () {
    $this->fixture = new LegacyFixture;
});
afterEach(function () {
    $this->fixture->close();
});

it('matches every supplied column and reads only permitted evidence in a read-only repeatable snapshot', function () {
    $fixture = $this->fixture;
    $fixture->salary([
        'ownerToken' => 'synthetic-secret-sentinel', 'sourceUrl' => 'synthetic-address-sentinel',
        'extraNotes' => 'synthetic-note-sentinel', 'jobDescription' => 'synthetic-title-sentinel',
    ]);
    $fixture->source->table('Admin')->insert(['id' => 1, 'email' => 'synthetic-contact-sentinel', 'password' => 'synthetic-password-sentinel']);
    $fixture->source->table('Comment')->insert(['id' => 1, 'salaryEntryId' => 1, 'body' => 'synthetic-comment-sentinel']);
    $fixture->source->enableQueryLog();
    $snapshot = (new SourceReader)->read(LegacyEnvironment::configured(false));
    $report = $snapshot->inventory;
    expect($report['schema']['drift'])->toBe([])
        ->and($report['schema']['columns'])->toBe(149)
        ->and($report['schema']['tables'])->toBe(11)
        ->and($report['enums'])->toHaveCount(14)
        ->and($report['counts']['Comment'])->toBe(1)
        ->and($snapshot->parents[1]['owner_present'])->toBeTrue()
        ->and($snapshot->parents[1]['url_present'])->toBeTrue()
        ->and($snapshot->parents[1]['grossSalary'])->toBe('4000')
        ->and($snapshot->parents[1]['createdAt'])->toBe('2026-03-15T16:00:01.123456Z')
        ->and(json_encode($snapshot))->not->toContain('-sentinel')
        ->and($fixture->source->getQueryLog()[1]['query'])->toContain('REPEATABLE READ READ ONLY')
        ->and((new Inventory)->columns['SalaryEntry'])->toHaveCount(77);
});

it('detects an added, missing or retyped field before querying the affected data', function () {
    $this->fixture->source->statement('ALTER TABLE "SalaryEntry" ADD COLUMN unreviewed_column text, DROP COLUMN "sourceUrl", ALTER COLUMN "age" TYPE bigint');
    $snapshot = (new SourceReader)->read(LegacyEnvironment::configured(false));
    expect($snapshot->inventory['schema']['drift'])->toHaveCount(3)
        ->and($snapshot->parents)->toBe([])
        ->and(json_encode($snapshot))->not->toContain('unreviewed_column');
});
