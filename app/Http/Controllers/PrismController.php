<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Entries\Catalog;
use App\Domain\Publications\ReleasePolicy;
use App\Domain\Publications\ReleaseService;
use App\Support\Comparison;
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
        $axes = array_values(array_diff(
            ReleasePolicy::FACETS, ['benefit'], array_keys($filters),
            isset($filters['role']) ? ['family'] : [],
            $filters['track'] === 'employee' ? [] : ['hours_band', 'status']
        ));
        if ($by !== null && ! in_array($by, $axes, true)) {
            abort(400);
        }
        $by ??= collect(['role', 'experience', 'region', ...$axes])->first(fn ($key) => in_array($key, $axes, true));
        $service = app(ReleaseService::class);
        $report = $service->explore($filters);
        $request->attributes->set('ww_release', $report['release']);

        return $this->page('Explore', [
            'report' => $report,
            'by' => $by,
            'axes' => $axes,
            'rows' => function () use ($service, $filters, $report, $by) {
                if (! $by || ! $report['available']) {
                    return [];
                }
                $rows = $service->browse($filters, $by);

                // A concurrent publication must never put two releases on the same screen.
                return array_filter($rows, static fn ($row) => $row['release'] === $report['release']);
            },
        ]);
    }

    public function share(Request $request): Response
    {
        return $this->page('Share', [
            'compare' => $request->is('*/compare'),
            'filters' => Comparison::filters($request->query()),
        ]);
    }

    public function wrapped(Request $request, string $locale, int $year): Response
    {
        abort_unless($year >= 2000 && $year <= $this->edition(), 404);
        $filters = Comparison::filters($request->query(), true);

        $report = app(ReleaseService::class)->wrapped($year, $filters);
        $request->attributes->set('ww_release', $report['release']);

        return $this->page('Wrapped', ['report' => $report]);
    }

    public function vocabulary(): array
    {
        return Catalog::options();
    }

    public function peers(Request $request)
    {
        $filters = Comparison::filters($request->json()->all());

        $report = app(ReleaseService::class)->explore($filters);
        $request->attributes->set('ww_release', $report['release']);

        return response()->json($report);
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
        return Inertia::render($name, $props + [
            'catalog' => static fn () => Catalog::options(),
            'trackMetrics' => static fn () => ReleasePolicy::METRICS,
            'edition' => $this->edition(),
        ]);
    }

    private function edition(): int
    {
        $today = now('Europe/Brussels');

        return $today->year - (int) ($today->format('m-d') < '12-15');
    }
}
