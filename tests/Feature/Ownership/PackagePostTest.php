<?php

declare(strict_types=1);

use App\Domain\Entries\EntryService;
use App\Domain\Posts\PostProjection;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Entries\Example;
use Tests\Feature\Ownership\Browser;

function postReviewFor(Browser $browser, array $entry): array
{
    $input = ['observation_id' => $entry['observation_id'], 'expected_revision' => $entry['revision']];
    $base = 'entries/'.$entry['series_id'].'/post';
    $review = $browser->send('POST', $base.'/preview', $input)->assertOk()->json();

    return [$base, $input + [
        'adult' => true, 'consent' => true, 'confirm' => true, 'preview_token' => $review['preview_token'],
    ], $review['post']];
}

function publishReviewedPost(Browser $browser, array $entry): array
{
    [$base, $consent, $review] = postReviewFor($browser, $entry);
    $response = $browser->send('POST', $base, $consent)->assertCreated()->json('post');
    expect($response['slug'])->toMatch('/^[a-f0-9]{32}$/D')
        ->and(['slug' => null] + $response)->toBe($review);

    return $response;
}

it('shares exactly the separate reviewed projection and keeps private details out of both public surfaces', function () {
    $owner = new Browser($this);
    $visitor = new Browser($this);
    $receipt = $owner->submit([
        'gross' => '4162.78', 'age_years' => 28, 'experience_years' => 7, 'agreement' => 'Sample private agreement',
        'company_name' => 'Fictional employer', 'raw_title' => 'Custom private title', 'notes' => 'Private note',
        'net_amount' => '3118.17', 'city' => 'antwerp',
        'benefits' => [
            'company_car' => ['present' => true, 'monthly_cost' => '613.48'],
            'bonus' => ['present' => true, 'annual_amount' => '1257.01'],
            'expenses' => ['present' => true, 'monthly_amount' => '100'],
            'future_equity' => ['present' => true, 'grant' => '160157'],
            'pension' => ['present' => false],
        ],
    ] + Example::PACKAGE);
    $entry = $receipt['entry'];
    $base = 'entries/'.$entry['series_id'].'/post';
    $owner->send('GET', $base)->assertExactJson([
        'eligible' => true, 'observation_id' => $entry['observation_id'], 'revision' => 1, 'slug' => null,
    ]);
    $visitor->send('GET', 'posts')->assertExactJson(['posts' => [], 'next_cursor' => null]);
    [, $confirm, $preview] = postReviewFor($owner, $entry);
    expect($preview)->toBe([
        'slug' => null, 'country' => 'BE', 'track' => 'employee', 'currency' => 'EUR',
        'family' => 'operations', 'role' => 'process_operator', 'sector' => 'manufacturing', 'experience' => '6_10', 'hours_band' => 'full_time',
        'metrics' => ['gross_month' => '4200', 'net_month' => '2700', 'tc_year' => '59000'],
        'benefits' => ['bonus', 'company_car', 'expenses'],
        'benefit_values' => ['bonus' => '1000-2500', 'company_car' => '5000-7500'],
    ]);
    expect(DB::table('package_posts')->count())->toBe(0);
    $post = $owner->send('POST', $base, $confirm + ['post' => ['notes' => 'untrusted', 'metrics' => ['gross_month' => '1']]])
        ->assertCreated()->json('post');
    $slug = $post['slug'];
    expect(['slug' => null] + $post)->toBe($preview)
        ->and($slug)->toMatch('/^[0-9a-f]{32}$/D')
        ->and($slug)->not->toBe(str_replace('-', '', $entry['series_id']))
        ->and(PostProjection::stillPublic([$slug]))->toBeTrue();
    $owner->send('GET', $base)->assertJsonPath('slug', $slug);
    $visitor->send('GET', 'posts/'.$slug)->assertExactJson(['post' => $post])
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeader('Cache-Control', 'no-store, private');
    $visitor->send('GET', 'posts?country=BE&track=employee&sector=manufacturing&family=operations&hours_band=full_time&experience=6_10')
        ->assertExactJson(['posts' => [$post], 'next_cursor' => null]);
    $visitor->send('GET', 'posts?sector=technology')->assertExactJson(['posts' => [], 'next_cursor' => null]);
    foreach (['company_name=foo', 'sector=made_up', 'track[]=employee', 'city=antwerp', 'cursor=bad', 'age_years=y28'] as $query) {
        $visitor->send('GET', 'posts?'.$query)->assertStatus(422);
    }
    $visitor->send('GET', 'posts/'.$entry['series_id'])->assertNotFound();
    $visitor->send('GET', 'posts/'.$entry['observation_id'])->assertNotFound();
    $owner->send('POST', $base, $confirm)->assertStatus(409)->assertJsonPath('code', 'post_changed');
    expect(DB::table('package_posts')->count())->toBe(1);
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
});

it('requires strict post consent and a fresh owner proof tied to one reviewed series and grant', function () {
    $owner = new Browser($this);
    $stranger = new Browser($this);
    $receipt = $owner->submit();
    $entry = $receipt['entry'];
    $other = $owner->submit(['gross' => '5012'])['entry'];
    [$base, $confirm] = postReviewFor($owner, $entry);
    $stranger->send('GET', $base)->assertNotFound();
    $stranger->send('POST', $base.'/preview', $confirm)->assertNotFound();
    $stranger->send('POST', $base, $confirm)->assertNotFound();
    $owner->send('POST', $base, $confirm, ['HTTP_X_CSRF_TOKEN' => ''])->assertStatus(419);
    $owner->send('POST', $base, $confirm, ['HTTP_ORIGIN' => 'https://other.invalid'])->assertForbidden();
    foreach (['adult', 'confirm', 'consent'] as $key) {
        $owner->send('POST', $base, [$key => 'true'] + $confirm)->assertStatus(422);
    }
    $owner->send('POST', $base, ['preview_token' => str_repeat('a', 64)] + $confirm)->assertStatus(409);
    $owner->send('POST', 'entries/'.$other['series_id'].'/post', ['observation_id' => $other['observation_id']] + $confirm)
        ->assertStatus(409)->assertJsonPath('code', 'post_preview_expired');
    $stranger->send('POST', 'restore', ['key' => $receipt['recovery_key']])->assertOk();
    $stranger->send('POST', $base, $confirm)->assertStatus(409)->assertJsonPath('code', 'post_preview_expired');
    $this->travel(301)->seconds();
    $owner->send('POST', $base, $confirm)->assertForbidden()->assertJsonPath('code', 'fresh_proof_required');
    $owner->send('POST', $base.'/preview', $confirm)->assertForbidden();
    $owner->send('POST', 'restore', ['key' => $receipt['recovery_key']])->assertOk();
    $owner->send('POST', $base, $confirm)->assertStatus(409)->assertJsonPath('code', 'post_preview_expired');
    expect(DB::table('package_posts')->count())->toBe(0);
});

it('forbids temporary grants and expired previews even while the owner grant remains fresh', function () {
    $owner = new Browser($this);
    $entry = $owner->submit()['entry'];
    [$base, $consent] = postReviewFor($owner, $entry);
    $grant = DB::table('entry_grants')->where('series_id', $entry['series_id']);
    $grant->update(['fresh_until' => now()->addMinutes(9)]);
    $this->travel(301)->seconds();
    $owner->send('POST', $base, $consent)->assertStatus(409)->assertJsonPath('code', 'post_preview_expired');
    $grant->update(['mode' => 'temporary', 'fresh_until' => null]);
    foreach ([['GET', ''], ['POST', '/preview'], ['POST', ''], ['POST', '/withdraw']] as [$method, $action]) {
        $owner->send($method, $base.$action, $consent)->assertForbidden()->assertJsonPath('code', 'temporary_access');
    }
    expect(DB::table('package_posts')->count())->toBe(0);
});

it('never makes prelaunch series, demo sources, imports or absent adult consent eligible', function () {
    $device = new Browser($this);
    $entry = $device->submit()['entry'];
    $series = $entry['series_id'];
    // Histories already present when this migration runs have no eligibility marker.
    DB::table('package_post_eligibility')->where('series_id', $series)->delete();
    $device->send('GET', "entries/$series/post")->assertExactJson([
        'eligible' => false, 'observation_id' => null, 'revision' => null, 'slug' => null,
    ]);
    $device->send('POST', "entries/$series/post/preview", ['observation_id' => $entry['observation_id'], 'expected_revision' => 1])
        ->assertNotFound();
    $device->send('POST', "entries/$series/periods", Browser::submission(['effective_month' => '2026-04']))->assertCreated();
    $device->send('GET', "entries/$series/post")->assertJsonPath('eligible', false);
    $fresh = $device->submit()['entry'];
    DB::table('submission_consents')->where('observation_id', $fresh['observation_id'])->delete();
    $device->send('GET', 'entries/'.$fresh['series_id'].'/post')->assertJsonPath('eligible', false);
    foreach (['legacy', 'demo'] as $source) {
        $foreign = (new EntryService)->save(Example::EMPLOYEE, $source);
        expect(DB::table('package_post_eligibility')->where('series_id', $foreign['series_id'])->exists())->toBeFalse()
            ->and(PostProjection::forOwner($foreign['series_id']))->toBeNull();
    }
    expect(DB::table('package_posts')->count())->toBe(0);
});

it('withdraws immediately and invalidates previews from other devices before a new random link can be issued', function () {
    $device = new Browser($this);
    $second = new Browser($this);
    $unrelated = new Browser($this);
    $receipt = $device->submit();
    $entry = $receipt['entry'];
    $second->send('POST', 'restore', ['key' => $receipt['recovery_key']])->assertOk();
    [$base, $pending] = postReviewFor($second, $entry);
    $post = publishReviewedPost($device, $entry);
    $slug = $post['slug'];
    $withdraw = ['confirm' => true, 'slug' => $slug];
    $unrelated->send('POST', $base.'/withdraw', $withdraw)->assertNotFound();
    $device->send('POST', $base.'/withdraw', ['confirm' => 1] + $withdraw)->assertStatus(422);
    $device->send('POST', $base.'/withdraw', ['slug' => str_repeat('a', 32)] + $withdraw)->assertStatus(409);
    $device->send('POST', $base.'/withdraw', $withdraw)->assertExactJson(['ok' => true]);
    $device->send('GET', 'posts/'.$slug)->assertNotFound();
    $device->send('GET', 'posts')->assertJsonCount(0, 'posts');
    $device->send('GET', 'entries')->assertJsonCount(1, 'entries');
    expect(PostProjection::stillPublic([$slug]))->toBeFalse();
    $second->send('POST', $base, $pending)->assertStatus(409);
    $again = publishReviewedPost($device, $entry);
    expect($again['slug'])->not->toBe($slug);
    $device->send('POST', $base.'/withdraw', $withdraw)->assertStatus(409);
    $this->travel(301)->seconds();
    $device->send('POST', $base.'/withdraw', ['slug' => $again['slug']] + $withdraw)
        ->assertForbidden()->assertJsonPath('code', 'fresh_proof_required');
    $device->send('GET', 'posts/'.$again['slug'])->assertOk();
});

it('withdraws on any timeline change and never restores an earlier post or proof when a later date is removed', function () {
    $owner = new Browser($this);
    $entry = $owner->submit()['entry'];
    $series = $entry['series_id'];
    $first = $entry['observation_id'];
    $base = "entries/$series";
    $post = publishReviewedPost($owner, $entry);
    $later = $owner->send('POST', $base.'/periods', Browser::submission(['effective_month' => '2026-04']))
        ->assertCreated()->json('entry');
    $owner->send('GET', 'posts/'.$post['slug'])->assertNotFound();
    $owner->send('POST', $base.'/post/preview', ['observation_id' => $first, 'expected_revision' => 1])
        ->assertStatus(409)->assertJsonPath('code', 'stale_revision');

    [$endpoint, $previousProof] = postReviewFor($owner, $later);
    $edit = ['input' => Browser::submission(['gross' => '5012'])['input'], 'expected_revision' => 1];
    $edited = $owner->send('PATCH', "$base/$first", $edit)->assertOk()->json('entry');
    $owner->send('POST', $endpoint, $previousProof)->assertStatus(409)->assertJsonPath('code', 'post_preview_expired');
    $post = publishReviewedPost($owner, $later);
    $owner->send('DELETE', "$base/".$later['observation_id'], ['confirm' => true, 'expected_revision' => 1])->assertOk();
    $owner->send('GET', 'posts/'.$post['slug'])->assertNotFound();
    $owner->send('GET', "$base/post")->assertJsonPath('slug', null)->assertJsonPath('revision', 2);
    $republished = publishReviewedPost($owner, $edited);
    $latest = $owner->send('PATCH', "$base/$first", ['expected_revision' => 2] + $edit)->assertOk()->json('entry');
    $owner->send('GET', 'posts/'.$republished['slug'])->assertNotFound();
    $owner->send('GET', 'posts')->assertJsonCount(0, 'posts');
    $final = publishReviewedPost($owner, $latest);
    $owner->send('DELETE', $base, ['confirm' => true])->assertOk();
    $owner->send('GET', 'posts/'.$final['slug'])->assertNotFound();
    expect(DB::table('package_posts')->count())->toBe(0)
        ->and(DB::table('package_post_eligibility')->count())->toBe(0);
});

it('fails closed on a changed projection or withdrawn adult consent', function () {
    $owner = new Browser($this);
    $entry = $owner->submit()['entry'];
    $post = publishReviewedPost($owner, $entry);
    expect(PostProjection::options(['country' => 'BE']))->not->toBe([]);
    DB::table('package_posts')->update(['projection_digest' => str_repeat('0', 64)]);
    expect(PostProjection::options(['country' => 'BE']))->toBe([]);
    $owner->send('GET', 'posts/'.$post['slug'])->assertNotFound();
    $owner->send('GET', 'posts')->assertJsonCount(0, 'posts');
    DB::table('submission_consents')->where('observation_id', $entry['observation_id'])->delete();
    expect(DB::table('package_posts')->count())->toBe(0);
});

it('separates unvalued benefits and avoids exposing a single private cost by subtraction', function () {
    $owner = new Browser($this);
    $one = publishReviewedPost($owner, $owner->submit(['package_complete' => true, 'benefits' => [
        'company_car' => ['present' => true, 'monthly_cost' => '704.53'],
    ]])['entry']);
    $unknown = publishReviewedPost($owner, $owner->submit(['benefits' => [
        'company_car' => ['present' => true, 'energy' => 'hybrid'],
        'equity' => ['present' => true, 'units' => '1.23'],
    ]])['entry']);
    expect($one['benefits'])->toBe(['company_car'])
        ->and($one['metrics'])->toBe(['gross_month' => '4000'])
        ->and($unknown['benefits'])->toBe(['company_car', 'equity'])
        ->and($unknown['benefit_values'])->toBe([])
        ->and($one['benefit_values'])->toBe(['company_car' => '7500-10000'])
        ->and($unknown['metrics'])->toBe(['gross_month' => '4000']);
});

it('publishes the reported unit for each work track without leaking any derived workload', function (array $input, array $metrics) {
    $owner = new Browser($this);
    $request = ['input' => $input + Example::PROFILE] + Browser::submission();
    $entry = $owner->send('POST', 'entries', $request)->assertCreated()->json('entry');
    $post = publishReviewedPost($owner, $entry);
    expect($post['metrics'])->toBe($metrics)
        ->and($post['track'])->toBe($input['track'])
        ->and($post['hours_band'])->toBeNull()
        ->and($post['benefits'])->toBe([]);
    $owner->send('GET', 'posts?track='.$input['track'])->assertExactJson(['posts' => [$post], 'next_cursor' => null]);
})->with([
    'sole trader' => [['track' => 'freelance_sole_trader', 'rate' => '82.51', 'rate_unit' => 'hour',
        'hours_per_day' => '7.5', 'billable_days' => '159', 'turnover' => '99999'], ['hour_rate' => '83']],
    'company' => [['track' => 'freelance_company', 'rate' => '664', 'rate_unit' => 'day',
        'hours_per_day' => '8', 'director_gross_month' => '3200'], ['day_rate' => '675']],
    'revenue only' => [['track' => 'freelance_company', 'turnover' => '76549'], ['annual_revenue' => '77000']],
    'net award' => [['track' => 'stipend_fellowship', 'award' => '2239', 'basis' => 'net'], ['award_month' => '2200']],
    'gross award' => [['track' => 'stipend_fellowship', 'award' => '2249', 'basis' => 'gross'], ['award_gross_month' => '2200']],
    'paid award' => [['track' => 'stipend_fellowship', 'award' => '2250', 'basis' => 'paid'], ['award_paid_month' => '2300']],
    'case fee' => [['track' => 'regulated_fee', 'rate' => '545', 'rate_unit' => 'case'], ['fee_case' => '550']],
    'hourly fee' => [['track' => 'regulated_fee', 'rate' => '90.15', 'rate_unit' => 'hour'], ['fee_hour' => '90']],
    'retainer' => [['track' => 'regulated_fee', 'rate' => '3100', 'rate_unit' => 'month'], ['retainer_month' => '3100']],
    'student' => [['track' => 'student', 'rate' => '14.5', 'basis' => 'gross'], ['student_gross_hour' => '15']],
    'student net' => [['track' => 'student', 'rate' => '12.3', 'basis' => 'net'], ['student_net_hour' => '12']],
]);

it('rate limits repeated preview attempts independently of entry management', function () {
    $owner = new Browser($this);
    $entry = $owner->submit()['entry'];
    for ($i = 0; $i < 20; $i++) {
        postReviewFor($owner, $entry);
    }
    $owner->send('POST', 'entries/'.$entry['series_id'].'/post/preview')->assertStatus(429)->assertHeader('Retry-After');
    $owner->send('GET', 'entries')->assertJsonCount(1, 'entries');
});

it('shows a private custom title only as a work track and honours country denomination steps', function () {
    $device = new Browser($this);
    $entry = $device->submit([
        'country' => 'CZ', 'region' => 'country_only', 'role' => 'other',
        'raw_title' => 'Private unusual title', 'gross' => '61233.42',
    ])['entry'];
    $post = publishReviewedPost($device, $entry);
    expect($post['family'])->toBeNull()->and($post['currency'])->toBe('CZK')
        ->and($post['metrics'])->toBe(['gross_month' => '62000']);
    $device->send('GET', 'posts?country=CZ')->assertJsonCount(1, 'posts')->assertDontSee('Private unusual title');
});

it('paginates only reviewed slugs without a count, private dates or positions from an earlier page', function () {
    $published = [];
    for ($i = 0; $i < 21; $i++) {
        $owner = new Browser($this);
        $published[] = publishReviewedPost($owner, $owner->submit(['gross' => (string) (2900 + $i)])['entry']);
    }
    $visitor = new Browser($this);
    $slugs = array_column($published, 'slug');
    sort($slugs);
    $first = $visitor->send('GET', 'posts?country=BE')->assertOk()->assertJsonCount(20, 'posts')->json();
    expect(array_keys($first))->toBe(['posts', 'next_cursor'])
        ->and(array_column($first['posts'], 'slug'))->toBe(array_slice($slugs, 0, 20))
        ->and($first['next_cursor'])->toBe($slugs[19]);
    $visitor->send('GET', 'posts?country=BE&cursor='.$first['next_cursor'])
        ->assertJsonCount(1, 'posts')->assertJsonPath('posts.0.slug', $slugs[20])->assertJsonPath('next_cursor', null);
    DB::table('package_posts')->where('slug', $slugs[19])->update(['projection_digest' => str_repeat('0', 64)]);
    $visitor->send('GET', 'posts?country=BE')->assertDontSee($slugs[19])->assertJsonPath('next_cursor', null)
        ->assertJsonCount(20, 'posts')->assertJsonPath('posts.19.slug', $slugs[20]);
    DB::table('package_posts')->whereIn('slug', array_slice($slugs, 0, 20))->update(['projection_digest' => str_repeat('0', 64)]);
    $visitor->send('GET', 'posts?country=BE')->assertJsonCount(1, 'posts')->assertJsonPath('posts.0.slug', $slugs[20]);
    $evidence = [];
    expect(PostProjection::options(['country' => 'BE'], $evidence))->not->toBe([])
        ->and(array_keys($evidence))->toBe([$slugs[20]]);
    DB::table('package_posts')->where('slug', $slugs[20])->update(['facets' => json_encode(['country' => 'BE', 'sector' => 'finance'])]);
    expect(PostProjection::options(['country' => 'BE']))->toBe([]);
    $visitor->send('GET', 'posts/'.$slugs[20])->assertNotFound();
});

it('drops public links and pending approvals when restoring a backup without deleting salary histories', function () {
    $owner = new Browser($this);
    $post = publishReviewedPost($owner, $owner->submit()['entry']);
    [$base, $pending] = postReviewFor($owner, $owner->submit()['entry']);
    // Exercise only the individual-post fence, never the restore script itself.
    $sql = file_get_contents(base_path('docker/production/reconcile.sql'));
    expect(preg_match('/DO \$\$\s+BEGIN\s+IF to_regclass\(\'package_posts\'\).*?END \$\$;/s', $sql, $fence))->toBe(1);
    DB::unprepared($fence[0]);
    $owner->send('GET', 'posts/'.$post['slug'])->assertNotFound();
    $owner->send('POST', $base, $pending)->assertStatus(409)->assertJsonPath('code', 'post_preview_expired');
    $owner->send('GET', 'entries')->assertJsonCount(2, 'entries');
});
