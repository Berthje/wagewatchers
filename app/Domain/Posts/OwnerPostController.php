<?php

declare(strict_types=1);

namespace App\Domain\Posts;

use App\Domain\Ownership\AbuseControl;
use App\Domain\Ownership\Capabilities;
use App\Domain\Ownership\OwnerAccess;
use App\Domain\Ownership\PrivateRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Posting has a separate, one-use review. Saving a salary never opts anyone in. */
final readonly class OwnerPostController
{
    public function __construct(private OwnerAccess $access, private AbuseControl $abuse) {}

    public function status(string $series): array
    {
        $this->abuse->limit('post-status', 90, 1800, 300);

        return DB::transaction(function () use ($series) {
            $this->access->requireGrant($series, 'owner');
            $row = PostProjection::forOwner($series);
            $eligible = $row !== null && PostProjection::review($row) !== null;

            return [
                'eligible' => $eligible,
                'observation_id' => $eligible ? $row->observation_id : null,
                'revision' => $eligible ? $row->revision : null,
                'slug' => DB::table('package_posts')->where('series_id', $series)->value('slug'),
            ];
        });
    }

    public function preview(Request $request, string $series): array
    {
        $this->abuse->limit('post-review', 20, 400, 300);

        return DB::transaction(function () use ($request, $series) {
            [$grant, $row, $post] = $this->review($request, $series);
            $token = Capabilities::secret();
            $request->session()->put('package_post_preview.'.$series, [
                'proof' => self::proof($grant, $row, $post, $token),
                'expires' => now()->addMinutes(5)->timestamp,
            ]);

            return ['post' => $post, 'preview_token' => $token];
        });
    }

    public function publish(Request $request, string $series): JsonResponse
    {
        $this->abuse->limit('post-publish', 10, 160);
        $this->abuse->honeypot();

        return DB::transaction(function () use ($request, $series) {
            [$grant, $row, $post] = $this->review($request, $series);
            PrivateRequest::confirm($request);
            if ($request->input('adult') !== true || $request->input('consent') !== true) {
                PrivateRequest::deny(422, 'confirmation_required');
            }
            $review = $request->session()->get('package_post_preview.'.$series);
            $token = $request->input('preview_token');
            if (! is_string($token) || strlen($token) !== 64 || ! $review || $review['expires'] <= now()->timestamp
                || ! hash_equals($review['proof'], self::proof($grant, $row, $post, $token))) {
                PrivateRequest::deny(409, 'post_preview_expired');
            }

            $slug = bin2hex(random_bytes(16));
            DB::table('package_posts')->insert([
                'series_id' => $series,
                'observation_id' => $row->observation_id,
                'revision_id' => $row->revision_id,
                'effective_month' => $row->effective_month,
                'slug' => $slug,
                'notice_version' => PostProjection::NOTICE,
                'projection_digest' => PostProjection::digest($post),
                'facets' => json_encode(PostProjection::facets($post), JSON_THROW_ON_ERROR),
                'consented_at' => now(),
            ]);
            $request->session()->forget('package_post_preview.'.$series);
            OwnerAccess::acknowledge($series);

            return response()->json(['post' => ['slug' => $slug] + $post], 201);
        });
    }

    public function withdraw(Request $request, string $series): array
    {
        $this->abuse->limit('post-withdraw', 20, 400);

        return DB::transaction(function () use ($request, $series) {
            $this->access->requireGrant($series, 'fresh');
            PrivateRequest::confirm($request);
            $slug = $request->input('slug');
            if (! is_string($slug) || ! preg_match('/^[a-f0-9]{32}$/D', $slug)
                || ! DB::table('package_posts')->where('series_id', $series)->where('slug', $slug)->delete()) {
                PrivateRequest::deny(409, 'post_changed');
            }

            // Invalidate every other device's pending proof for the old post.
            DB::table('package_post_eligibility')->where('series_id', $series)->increment('generation');
            $request->session()->forget('package_post_preview.'.$series);

            return ['ok' => true];
        });
    }

    private function review(Request $request, string $series): array
    {
        $grant = $this->access->requireGrant($series, 'fresh');
        $row = PostProjection::forOwner($series) ?? PrivateRequest::deny();
        if ($request->input('observation_id') !== $row->observation_id || $request->input('expected_revision') !== $row->revision) {
            PrivateRequest::deny(409, 'stale_revision');
        }
        if (DB::table('package_posts')->where('series_id', $series)->exists()) {
            PrivateRequest::deny(409, 'post_changed');
        }

        return [$grant, $row, PostProjection::review($row) ?? PrivateRequest::deny()];
    }

    private static function proof(object $grant, object $row, array $post, string $token): string
    {
        return Capabilities::fingerprint('package-post-preview', [
            $grant->digest, $row->series_id, $row->revision_id, $row->generation, PostProjection::digest($post), $token,
        ]);
    }
}
