<?php

declare(strict_types=1);

namespace App\Domain\Posts;

use App\Domain\Ownership\AbuseControl;
use App\Domain\Ownership\PrivateRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Cursor order is random, never the submission or publication date. */
final readonly class PostController
{
    private const int PAGE = 20;

    public function __construct(private AbuseControl $abuse) {}

    public function index(Request $request): JsonResponse
    {
        $this->abuse->limit('post-feed', 90, 1800, 300);
        $filters = $request->query();
        $choices = PostProjection::choices(is_string($filters['country'] ?? null) ? $filters['country'] : null);
        foreach ($filters as $field => $value) {
            if (! is_string($value) || ($field === 'cursor'
                ? ! preg_match('/^[a-f0-9]{32}$/D', $value)
                : ! isset($choices[$field][$value]))) {
                PrivateRequest::deny(422, 'invalid_filter');
            }
        }

        return DB::transaction(function () use ($request, $filters) {
            $query = PostProjection::published($filters);
            if (isset($filters['cursor'])) {
                $query->where('post.slug', '>', $filters['cursor']);
            }
            $more = false;
            $posts = [];
            foreach ($query->lazyById(self::PAGE + 1, 'post.slug', 'slug') as $row) {
                if ($post = PostProjection::visible($row)) {
                    if (count($posts) === self::PAGE) {
                        $more = true;
                        break;
                    }
                    $posts[] = $post;
                }
            }

            $request->attributes->set('ww_post_slugs', array_column($posts, 'slug'));

            return response()->json([
                'posts' => $posts,
                // A changed projection must not leak its slug as a cursor.
                'next_cursor' => $more && $posts !== [] ? $posts[array_key_last($posts)]['slug'] : null,
            ]);
        });
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $this->abuse->limit('post-detail', 120, 2400, 300);
        if (! preg_match('/^[a-f0-9]{32}$/D', $slug) || $request->query->count()) {
            PrivateRequest::deny();
        }

        return DB::transaction(function () use ($request, $slug) {
            $row = PostProjection::published([])->where('post.slug', $slug)->first() ?? PrivateRequest::deny();
            $request->attributes->set('ww_post_slugs', [$slug]);

            return response()->json(['post' => PostProjection::visible($row) ?? PrivateRequest::deny()]);
        });
    }
}
