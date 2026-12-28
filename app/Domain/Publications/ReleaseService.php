<?php

declare(strict_types=1);

namespace App\Domain\Publications;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class ReleaseService
{
    public function __construct(private readonly SnapshotReader $reader) {}

    /** Called inside the correction or deletion transaction, before commit. */
    public static function invalidate(?string $firstSubmitted = null): void
    {
        (new PublicationStore)->revoke($firstSubmitted);
    }

    public function publish(bool $demo = false): string
    {
        return $this->build($demo, false) ?? throw new RuntimeException('Publication skipped.');
    }

    public function rebuildRevoked(): ?string
    {
        return $this->build(false, true);
    }

    private function build(bool $demo, bool $revokedOnly): ?string
    {
        $source = $demo ? 'demo' : 'website';
        if ($this->allowedSource() !== $source) {
            throw new RuntimeException('The requested publication source is disabled in this environment.');
        }
        $store = new PublicationStore;
        $id = (string) Str::uuid();
        $read = static function () use ($store, $source, $demo, $revokedOnly) {
            $initial = $store->state();
            if ($revokedOnly && $initial->refresh_cutoff === null) {
                return null;
            }
            // A withdrawal must not accelerate the weekly release for newer submissions.
            $asOf = $revokedOnly ? CarbonImmutable::parse($initial->refresh_cutoff) : now('UTC')->toImmutable();
            if ($demo && DB::table('observations')->useWritePdo()->where('source', '<>', 'demo')->exists()) {
                throw new RuntimeException('A preview requires an isolated, demo-only database.');
            }

            return [$initial, $asOf, $store->history(), $store->protectedRanges(), (new FactReader($asOf, $source))->load()];
        };
        // The schedule runs outside an existing transaction. Keep a single
        // PostgreSQL snapshot for its inputs, then release it before fitting.
        $batch = DB::transactionLevel() > 0 ? $read() : DB::transaction(static function () use ($read) {
            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');

            return $read();
        });
        if ($batch === null) {
            return null;
        }
        [$initial, $asOf, $ledger, $bands, $input] = $batch;
        $scores = new ScoredBatch($input, $id, $initial->last_id);
        $compiler = new ReleaseCompiler($ledger, $bands);
        $projection = $compiler->compile($input, $scores);
        $editions = $compiler->editions();
        unset($compiler);
        $pages = $projection['cells'] === [] ? null : new SnapshotPages($projection);
        unset($projection);
        $store->install($initial, $id, $source, $asOf, $pages, $editions, $scores, $ledger, $bands);
        if ($pages !== null && DB::transactionLevel() === 0) {
            $this->reader->warm($id, $pages);
        }

        return $id;
    }

    public function explore(array $filters = []): array
    {
        return $this->query($filters, null, static fn (PublishedView $view, array $exact) => $view->explore($exact));
    }

    public function browse(array $filters, string $by = 'role'): array
    {
        return $this->query($filters, null, static fn (PublishedView $view, array $exact) => $view->browse($exact, $by));
    }

    /** A single snapshot for the headline, filters and list, including during publication. */
    public function listing(array $filters, ?string $by, array $axes): array
    {
        return $this->query($filters, null, static function (PublishedView $view, array $exact) use ($by, $axes): array {
            $report = $view->explore($exact);
            $axes = $view->groupable($report, $axes);
            $rows = [];
            if ($report['available']) {
                if ($by !== null) {
                    $rows = $view->browse($exact, $by);
                } else {
                    $preferred = array_unique(['role', 'experience', 'family', 'region', 'sector', ...$axes]);
                    foreach ($preferred as $axis) {
                        if (! in_array($axis, $axes, true)) {
                            continue;
                        }
                        $groups = $view->browse($exact, $axis);
                        if (count($groups) > count($rows)) {
                            $rows = $groups;
                            $by = $axis;
                        }
                        if (count($rows) > 1) {
                            break;
                        }
                    }
                    if ($rows === []) {
                        $rows = ['selection' => array_intersect_key($report, Statistics::EMPTY + ['median_band' => true, 'typical' => true, 'benefit_ranges' => true])
                            + ['filters' => $exact, 'release' => $report['release']]];
                    }
                }
            }

            return compact('report', 'rows', 'by', 'axes');
        });
    }

    public function wrapped(int $year, array $filters = []): array
    {
        return $this->query($filters, $year, static fn (PublishedView $view, array $exact) => $view->wrapped($year, $exact));
    }

    /** Final delivery check after any additional SSR, sharing or HTTP work. */
    public function isCurrent(string $id): bool
    {
        $source = $this->allowedSource();

        return $source !== null && $this->reader->isCurrent($id, $source);
    }

    private function query(array $filters, ?int $year, callable $render): array
    {
        [$exact, $valid] = Selection::parse($filters, $year);
        $source = $this->allowedSource();
        if (! $valid || $source === null) {
            return $render(new PublishedView, $exact);
        }

        return $this->reader->read($source, $exact, $year !== null, static fn (PublishedView $view) => $render($view, $exact));
    }

    private function allowedSource(): ?string
    {
        $preview = config('app.preview') === true;
        $demoDatabase = DB::connection()->getDatabaseName() === 'ww_demo';
        if ($preview || $demoDatabase) {
            return $preview && $demoDatabase && in_array(config('app.env'), ['local', 'testing'], true) ? 'demo' : null;
        }

        return 'website';
    }
}
