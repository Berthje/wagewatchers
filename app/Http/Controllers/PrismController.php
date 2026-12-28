<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Currency\ExchangeRates;
use App\Domain\Entries\Catalog;
use App\Domain\Publications\ReleasePolicy;
use App\Domain\Publications\ReleaseService;
use App\Support\Comparison;
use App\Support\WrappedSeason;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PrismController
{
    public function explore(Request $request): Response
    {
        $source = $request->query() ?: (config('app.preview') ? Comparison::showcase() : []);
        $by = $source['by'] ?? null;
        unset($source['by']);
        $filters = Comparison::filters($source);
        $axes = Comparison::axes($filters);
        if ($by !== null && ! in_array($by, $axes, true)) {
            abort(400);
        }
        $listing = app(ReleaseService::class)->listing($filters, $by, $axes);
        $listing['report'] = Comparison::publicReport($listing['report']);
        $request->attributes->set('ww_release', $listing['report']['release']);

        return $this->page('Explore', $listing + [
            'fx' => static fn () => ExchangeRates::display(),
            'axes' => $axes,
        ]);
    }

    public function share(Request $request): Response
    {
        return $this->page('Share', [
            'compare' => $request->is('*/compare'),
            'targeted' => $request->is('*/compare') && array_diff_key($request->query(), ['country' => true, 'track' => true]) !== [],
            'filters' => Comparison::filters($request->query()),
        ]);
    }

    public function wrapped(Request $request, string $locale, int $year): Response
    {
        $filters = Comparison::filters($request->query(), true);

        $report = Comparison::publicReport(app(ReleaseService::class)->wrapped($year, $filters));
        $request->attributes->set('ww_release', $report['release']);

        return $this->page('Wrapped', ['report' => $report]);
    }

    public function vocabulary(): array
    {
        return Catalog::options();
    }

    public function directory(string $locale, string $part): array
    {
        return Catalog::directory($part);
    }

    public function peers(Request $request)
    {
        $filters = Comparison::filters($request->json()->all());

        $report = app(ReleaseService::class)->explore($filters);
        $request->attributes->set('ww_release', $report['release']);

        return response()->json(Comparison::publicReport($report));
    }

    public function information(Request $request): Response
    {
        abort_if($request->query(), 400);

        return $this->page(match (last($request->segments())) {
            'manage' => 'Manage',
            'method' => 'Method',
            'donate' => 'Donate',
            'feedback' => 'Feedback',
        });
    }

    private function page(string $name, array $props = []): Response
    {
        $season = new WrappedSeason;

        return Inertia::render($name, $props + [
            'catalog' => static fn () => Catalog::client(
                $props['filters'] ?? $props['report']['filters'] ?? [],
                $props['report'] ?? [],
                is_array($props['rows'] ?? null) ? $props['rows'] : [],
            ),
            'trackMetrics' => static fn () => ReleasePolicy::METRICS,
            'edition' => Inertia::always($season->year),
            'editionEndsAt' => Inertia::always($season->expiresAt?->getTimestampMs()),
        ]);
    }
}
