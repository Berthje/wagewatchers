<?php

declare(strict_types=1);

namespace App\Domain\Publications;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use JsonException;
use PDOException;
use Throwable;

/** Authoritative PostgreSQL checks surround even a warm Redis read. */
final class SnapshotReader
{
    private bool $cacheAvailable = true;

    public function read(string $source, array $filters, bool $annual, callable $render): array
    {
        $this->cacheAvailable = true;
        try {
            $before = $this->active($source);
            if ($before !== null) {
                $data = $this->load($before, $filters, $annual);
                if ($data !== null) {
                    $response = $render(new PublishedView($before, $data));
                    if ($this->active($source) === $before) {
                        return $response;
                    }
                }
            }
        } catch (PDOException|JsonException) {
            // A failed barrier or projection cannot fall back to a stale view.
        }

        return $render(new PublishedView);
    }

    public function isCurrent(string $id, string $source): bool
    {
        try {
            return $id !== '' && $this->active($source) === $id;
        } catch (PDOException) {
            return false;
        }
    }

    public function warm(string $id, SnapshotPages $snapshot): void
    {
        foreach ($snapshot->popular() as $part => $json) {
            $this->cache($id, $part, $json);
        }
    }

    private function cache(string $id, string $part, string $json): void
    {
        try {
            Cache::put($this->key($id, $part), gzencode($json, 3), 900);
        } catch (Throwable) {
            $this->cacheAvailable = false;
        }
    }

    private function active(string $source): ?string
    {
        return DB::table('publication_state as s')->useWritePdo()
            ->join('publication_batches as b', 'b.id', '=', 's.active_id')
            ->where('s.id', 1)->where('b.source', $source)->where('b.policy', ReleasePolicy::VERSION)
            ->value('s.active_id');
    }

    private function key(string $id, string $part): string
    {
        // All page names come from the approved manifest. Unsupported
        // requests can never create new cache keys.
        return 'publications:'.ReleasePolicy::VERSION.':'.$id.':'.$part;
    }

    private function load(string $id, array $filters, bool $annual): ?array
    {
        $data = $this->page($id, SnapshotPages::MANIFEST);
        if ($data === null || isset($data['cells'])) {
            // A still-active, single-page generation can remain in service
            // while the first partitioned publication is being calculated.
            return $data;
        }

        $selection = Selection::key(Selection::facets($filters));
        $scope = Selection::scope($filters);
        $needed = [$scope];
        if ($selection !== '') {
            $part = SnapshotPages::indexFor($selection);
            if (isset($data['indexes'][$part])) {
                $index = $this->page($id, $part);
                if ($index === null) {
                    return null;
                }
                $data['matches'] = array_intersect($data['scopes'], $index[$selection] ?? []);
                $data['selection'] = $selection;
                if ($annual) {
                    $prior = Selection::scope(['year' => $filters['year'] - 1] + $filters);
                    if (isset($data['matches'][$prior])) {
                        $needed[] = $prior;
                    }
                }
            }
        }
        // Changing employment type drops its workweek, payroll status and benefit.
        // Consult one extra public index only if this changes the canonical facet key.
        if (! $annual && $selection !== '') {
            $trackSelection = Selection::key(array_diff_key(Selection::facets($filters),
                array_flip(['status', 'hours_band', 'weekly_hours', 'telework_days', 'benefit'])));
            if ($trackSelection !== '' && $trackSelection !== $selection) {
                $part = SnapshotPages::indexFor($trackSelection);
                if (isset($data['indexes'][$part])) {
                    $index = $this->page($id, $part);
                    if ($index === null) {
                        return null;
                    }
                    $data['track_matches'] = array_intersect($data['scopes'], $index[$trackSelection] ?? []);
                    $data['track_selection'] = $trackSelection;
                }
            }
        }
        $data['summaries'] = [];
        $data['cells'] = [];
        foreach ($needed as $root) {
            $part = $data['scopes'][$root] ?? null;
            if ($part === null) {
                continue;
            }
            $page = $this->page($id, $part);
            if ($page === null) {
                return null;
            }
            $data['cells'][$root] = $page['cells'];
            $data['summaries'] += $page['summaries'];
        }
        unset($data['scopes'], $data['indexes']);

        return $data;
    }

    private function page(string $id, string $part): ?array
    {
        $key = $this->key($id, $part);
        $lock = null;
        if ($this->cacheAvailable) {
            try {
                $cached = Cache::get($key);
                if (is_string($cached)) {
                    $json = gzdecode($cached);
                    if ($json !== false) {
                        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
                    }
                }
                // One writer warms a missing page. Concurrent readers can
                // use the approved SQL copy without waiting on that writer.
                $candidate = Cache::lock($key.':fill', 5);
                if ($candidate->get()) {
                    $lock = $candidate;
                }
            } catch (Throwable) {
                // A failed cache should cost at most one connection attempt
                // per read. The PostgreSQL barrier is always mandatory.
                $this->cacheAvailable = false;
            }
        }

        try {
            $json = $part === SnapshotPages::MANIFEST
                ? DB::table('publication_snapshots')->useWritePdo()->where('id', $id)->value('projection')
                : DB::table('publication_pages')->useWritePdo()->where('snapshot_id', $id)->where('part', $part)->value('payload');
            if (! is_string($json)) {
                return null;
            }
            $projection = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
            if ($lock !== null) {
                $this->cache($id, $part, $json);
            }

            return $projection;
        } finally {
            try {
                $lock?->release();
            } catch (Throwable) {
                $this->cacheAvailable = false;
            }
        }
    }
}
