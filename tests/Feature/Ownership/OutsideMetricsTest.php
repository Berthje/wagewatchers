<?php

declare(strict_types=1);

use App\Domain\Entries\EntryService;
use App\Domain\Publications\ReleasePolicy;
use App\Domain\Publications\ReleaseService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Ownership\Browser;
use Tests\Feature\Publications\Synthetic;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-28 11:00:00 UTC'));
});

function submitReviewedPeriod(Browser $owner, array $input, string $path = 'entries'): array
{
    $submission = Browser::submission($input);
    $submission['confirmed_warnings'] = $owner->send('POST', 'preview', ['input' => $submission['input']])
        ->assertOk()->assertJsonMissingPath('outside_metrics')->json('warnings');

    return $owner->send('POST', $path, $submission)->assertCreated()
        ->assertJsonMissingPath('entry.outside_metrics')->json();
}

it('reads rolling exclusions once for all authorised periods without revealing the score or its comparison group', function () {
    Synthetic::employees(40);
    $owner = new Browser($this);
    $first = $owner->submit(['gross' => '2800'])['entry'];
    $high = submitReviewedPeriod($owner, ['gross' => '50000', 'effective_month' => '2026-04'],
        'entries/'.$first['series_id'].'/periods')['entry'];
    $normal = $owner->submit(['gross' => '3200'])['entry'];
    $other = new Browser($this);
    $unrelated = submitReviewedPeriod($other, ['gross' => '49000']);
    $owner->send('GET', 'entries')->assertDontSee('outside_metrics');

    $publisher = app(ReleaseService::class);
    $prior = $publisher->publish();
    $this->travel(1)->minute();
    $active = $publisher->publish();
    expect(DB::table('publication_scores')->where('revision_id', $high['revision_id'])
        ->where('metric', 'gross_month')->where('edition', 0)->value('reference_id'))->toBe($prior);

    $reads = 0;
    DB::listen(static function (QueryExecuted $query) use (&$reads) {
        if (str_contains($query->sql, 'publication_scores')) {
            $reads++;
        }
    });
    $response = $owner->send('GET', 'entries')->assertOk()->assertJsonCount(3, 'entries')
        ->assertDontSee($unrelated['entry']['series_id'])->assertDontSee($active)->assertDontSee($prior);
    expect($reads)->toBe(1);
    $rows = array_column($response->json('entries'), null, 'observation_id');
    expect($rows[$high['observation_id']]['outside_metrics'])->toBe(['gross_month', 'gross_year', 'gross_fte_month'])
        ->and($rows[$first['observation_id']])->not->toHaveKey('outside_metrics')
        ->and($rows[$normal['observation_id']])->not->toHaveKey('outside_metrics');
    foreach (['peer_level', 'peers', 'basis', 'method', 'log_median', 'modified_z', 'reference_id', 'lower_fence'] as $field) {
        expect($rows[$high['observation_id']])->not->toHaveKey($field);
    }
    (new Browser($this))->send('GET', 'entries')->assertOk()->assertJsonPath('entries', []);
    expect($reads)->toBe(1);
    $other->send('POST', 'restore', ['key' => $unrelated['recovery_key']])->assertOk()->assertDontSee('outside_metrics');
    $other->send('GET', 'entries')->assertJsonCount(1, 'entries')->assertJsonPath('entries.0.outside_metrics.0', 'gross_month');
});

it('pairs both package valuations and withholds exclusions from temporary grants even on a mixed device', function () {
    Synthetic::employees(40, fn () => [
        'package_complete' => true,
        'benefits' => ['company_car' => ['present' => true, 'monthly_cost' => '500']],
    ]);
    $owner = new Browser($this);
    $entry = submitReviewedPeriod($owner, [
        'gross' => '3000', 'package_complete' => true,
        'benefits' => ['company_car' => ['present' => true, 'monthly_cost' => '30000']],
    ])['entry'];
    $waiting = new Browser($this);
    $second = submitReviewedPeriod($waiting, ['gross' => '48000'])['entry'];
    app(ReleaseService::class)->publish();
    expect(DB::table('publication_scores')->where('revision_id', $entry['revision_id'])
        ->where('edition', 0)->where('outside', true)->pluck('metric')->all())->toBe(['tc_year']);
    $owner->send('GET', 'entries')->assertJsonPath('entries.0.outside_metrics', ReleasePolicy::MOBILITY_PAIR);

    $this->travel(6)->minutes();
    $invite = $waiting->send('POST', 'pairings')->assertCreated()->json();
    $payload = ['series_id' => $entry['series_id'], 'code' => $invite['code'], 'phrase' => $invite['phrase'], 'confirm' => true];
    $owner->send('POST', 'pairings/match', $payload)->assertJsonPath('mode', 'temporary');
    $owner->send('POST', 'pairings/approve', $payload)->assertOk();
    $waiting->send('POST', 'pairings/redeem', $payload)->assertOk()->assertDontSee('outside_metrics');
    $list = $waiting->send('GET', 'entries')->assertOk()->assertJsonCount(2, 'entries')->json('entries');
    $rows = array_column($list, null, 'series_id');
    expect($rows[$entry['series_id']]['access']['mode'])->toBe('temporary')
        ->and($rows[$entry['series_id']])->not->toHaveKey('outside_metrics')
        ->and($rows[$second['series_id']]['outside_metrics'])->toContain('gross_month');
});

it('omits annual, obsolete, foreign-source and revoked results even when score rows remain', function () {
    $other = Synthetic::employees(40)[0];
    $owner = new Browser($this);
    $entry = submitReviewedPeriod($owner, ['gross' => '50000'])['entry'];
    $id = app(ReleaseService::class)->publish();
    $owner->send('GET', 'entries')->assertOk()->assertJsonPath('entries.0.outside_metrics.0', 'gross_month');
    $scores = DB::table('publication_scores')->where('observation_id', $entry['observation_id']);
    expect((clone $scores)->where('edition', 2026)->where('outside', true)->exists())->toBeTrue();
    $rolling = (clone $scores)->where('edition', 0);
    $rolling->update(['outside' => false]);
    $owner->send('GET', 'entries')->assertOk()->assertDontSee('outside_metrics');
    $rolling->update(['outside' => true]);

    $batch = DB::table('publication_batches')->where('id', $id);
    $batch->update(['policy' => 'retired']);
    $owner->send('GET', 'entries')->assertOk()->assertDontSee('outside_metrics');
    $batch->update(['policy' => ReleasePolicy::VERSION, 'source' => 'demo']);
    $owner->send('GET', 'entries')->assertOk()->assertDontSee('outside_metrics');
    $batch->update(['source' => 'website']);
    DB::table('publication_state')->where('id', 1)->update(['last_id' => null]);
    $owner->send('GET', 'entries')->assertOk()->assertDontSee('outside_metrics');
    DB::table('publication_state')->where('id', 1)->update(['last_id' => $id]);
    $owner->send('GET', 'entries')->assertOk()->assertJsonPath('entries.0.outside_metrics.0', 'gross_month');

    app(EntryService::class)->deleteSeries($other['series_id']);
    expect($rolling->exists())->toBeTrue();
    $owner->send('GET', 'entries')->assertOk()->assertDontSee('outside_metrics');
});

it('discards the private response if the release is withdrawn after selecting owner flags', function () {
    Synthetic::employees(40);
    $owner = new Browser($this);
    submitReviewedPeriod($owner, ['gross' => '50000']);
    app(ReleaseService::class)->publish();
    $revoked = false;
    DB::listen(static function (QueryExecuted $query) use (&$revoked) {
        if (! $revoked && str_contains($query->sql, 'publication_scores')) {
            $revoked = true;
            ReleaseService::invalidate();
        }
    });
    $owner->send('GET', 'entries')->assertStatus(409)->assertExactJson(['code' => 'refresh']);
    expect($revoked)->toBeTrue();
    $owner->send('GET', 'entries')->assertOk()->assertDontSee('outside_metrics');
});
