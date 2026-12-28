<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\WrappedSeason;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class CurrentEdition
{
    public function handle(Request $request, Closure $next): Response
    {
        $season = new WrappedSeason;
        abort_unless((int) $request->route('year') === $season->year, 404);

        $response = $next($request);

        // A slow SSR response, language redirect or image render can span the last second.
        abort_unless((new WrappedSeason)->year === $season->year, 404);

        return $response;
    }
}
