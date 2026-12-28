<?php

declare(strict_types=1);

use App\Domain\Entries\EntryService;
use App\Domain\Publications\ReleaseService;
use Illuminate\Cache\Events\CacheHit;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Publications\Synthetic;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-28 11:00:00 UTC'));
    $this->releases = app(ReleaseService::class);
    $this->entries = app(EntryService::class);
});

it('revokes cached comparisons and the annual edition transactionally on a correction', function () {
    $saved = Synthetic::employees(30);
    $previous = $this->releases->publish();
    expect($this->releases->explore()['release'])->toBe($previous)
        ->and($this->releases->isCurrent($previous))->toBeTrue()
        ->and($this->releases->isCurrent(''))->toBeFalse()
        ->and($this->releases->wrapped(2026)['available'])->toBeTrue();
    DB::beginTransaction();
    ReleaseService::invalidate();
    expect($this->releases->explore()['available'])->toBeFalse();
    DB::rollBack();
    expect($this->releases->explore()['release'])->toBe($previous);

    $entry = $saved[0];
    $this->entries->save(['gross' => '3100'] + $entry['input'], 'website', $entry['series_id'], $entry['observation_id'], 1);
    expect($this->releases->explore()['available'])->toBeFalse()
        ->and($this->releases->isCurrent($previous))->toBeFalse()
        ->and($this->releases->wrapped(2026)['countries'])->toBe([])
        ->and($this->releases->browse([]))->toBe([])
        ->and(DB::table('publication_snapshots')->where('id', $previous)->exists())->toBeFalse()
        ->and(DB::table('publication_scores')->where('revision_id', $entry['revision_id'])->exists())->toBeFalse();
    $this->releases->publish();
    expect($this->releases->explore()['available'])->toBeFalse();

    foreach (array_slice($saved, 1, 9) as $entry) {
        $this->entries->save(['gross' => '3100'] + $entry['input'], 'website', $entry['series_id'], $entry['observation_id'], 1);
    }
    $this->releases->publish();
    expect($this->releases->explore()['available'])->toBeTrue();
    expect($this->releases->isCurrent($previous))->toBeFalse();
});

it('forgets erased identity links while retaining the historical complement size', function () {
    $saved = Synthetic::employees(30);
    $this->releases->publish();
    $this->releases->explore();
    $this->entries->deleteSeries($saved[0]['series_id']);
    expect($this->releases->explore()['available'])->toBeFalse()
        ->and(DB::table('publication_members')->where('series_id', $saved[0]['series_id'])->exists())->toBeFalse()
        ->and(DB::table('publication_scores')->where('observation_id', $saved[0]['observation_id'])->exists())->toBeFalse()
        ->and(DB::table('publication_classes')->sum('size'))->toBe(30);
    $this->releases->publish();
    expect($this->releases->explore()['available'])->toBeFalse();
    foreach (array_slice($saved, 1, 9) as $entry) {
        $this->entries->deleteSeries($entry['series_id']);
    }
    $this->releases->publish();
    expect($this->releases->explore()['sample'])->toBe('20–49');
});

it('keeps new submissions private until a safe batch and withholds an isolating addition', function () {
    Synthetic::employees(20);
    $first = $this->releases->publish();
    $this->travel(1)->minute();
    Synthetic::employees(1);
    expect($this->releases->explore()['release'])->toBe($first);
    $this->releases->publish();
    expect($this->releases->explore()['available'])->toBeFalse()
        ->and($this->releases->wrapped(2026)['available'])->toBeTrue();
    Synthetic::employees(9);
    $this->releases->publish();
    expect($this->releases->explore()['available'])->toBeTrue();
});

it('discards a build invalidated after opening its facts cursor', function () {
    Synthetic::employees(20);
    $this->releases->publish();
    $triggered = false;
    DB::listen(static function (QueryExecuted $query) use (&$triggered) {
        if (! $triggered && str_contains($query->sql, 'FROM metric_facts f')) {
            $triggered = true;
            ReleaseService::invalidate();
        }
    });
    expect(fn () => $this->releases->publish())->toThrow(RuntimeException::class, 'changed during the build');
    expect($triggered)->toBeTrue()
        ->and(DB::table('publication_batches')->count())->toBe(1)
        ->and($this->releases->explore()['available'])->toBeFalse();
});

it('rolls back every staged table if the generation changes just before the swap', function () {
    Synthetic::employees(30);
    $current = $this->releases->publish();
    $before = DB::table('publication_scores')->count();
    $this->travel(1)->minute();
    Synthetic::employees(10);
    $interrupted = false;
    DB::listen(static function (QueryExecuted $query) use (&$interrupted) {
        if (! $interrupted && str_contains($query->sql, 'insert into "publication_members"')) {
            $interrupted = true;
            // This injected race is in the staged transaction. The synthetic
            // epoch change itself should therefore also roll back.
            DB::table('publication_state')->increment('epoch');
        }
    });
    expect(fn () => $this->releases->publish())->toThrow(RuntimeException::class, 'changed during the build');
    expect($interrupted)->toBeTrue()
        ->and($this->releases->isCurrent($current))->toBeTrue()
        ->and(DB::table('publication_batches')->count())->toBe(1)
        ->and(DB::table('publication_scores')->count())->toBe($before)
        ->and(DB::table('publication_pages')->where('snapshot_id', '<>', $current)->exists())->toBeFalse();
});

it('checks the live barrier again after a cache hit and falls back to safe SQL if cache is lost', function () {
    Synthetic::employees(20);
    $this->releases->publish();
    $default = config('cache.default');
    config(['cache.default' => 'intentionally_absent_cache']);
    expect($this->releases->explore()['available'])->toBeTrue();
    config(['cache.default' => $default]);
    $this->releases->explore();
    $interrupted = false;
    Event::listen(CacheHit::class, static function (CacheHit $event) use (&$interrupted) {
        if (! $interrupted && str_starts_with($event->key, 'publications:')) {
            $interrupted = true;
            ReleaseService::invalidate();
        }
    });
    expect($this->releases->explore()['available'])->toBeFalse()
        ->and($interrupted)->toBeTrue();
});

it('never accepts a warm cache without its authoritative state row', function () {
    Synthetic::employees(20);
    $id = $this->releases->publish();
    expect($this->releases->explore()['available'])->toBeTrue();
    DB::table('publication_state')->delete();
    expect($this->releases->isCurrent($id))->toBeFalse()
        ->and($this->releases->explore()['available'])->toBeFalse()
        ->and($this->releases->browse([]))->toBe([])
        ->and($this->releases->wrapped(2026)['locations'])->toBe([])
        ->and(fn () => $this->releases->publish())->toThrow(RuntimeException::class, 'barrier');
});
