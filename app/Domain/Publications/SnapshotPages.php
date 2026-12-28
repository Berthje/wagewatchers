<?php

declare(strict_types=1);

namespace App\Domain\Publications;

/**
 * One page per compatible pay scope, plus a small cross-scope availability
 * index partitioned by facet names. A salary query need never download or
 * inflate every salary measure, every prior year and both countries.
 */
final class SnapshotPages
{
    public const string MANIFEST = 'manifest';

    private array $manifest;

    private array $pages = [];

    public function __construct(array $projection)
    {
        $this->manifest = [
            'period' => $projection['period'], 'years' => $projection['years'],
            'submissions' => $projection['submissions'], 'locations' => $projection['locations'],
            'headlines' => [], 'scopes' => [], 'indexes' => [],
        ];
        foreach ($projection['cells'] as $scope => $cells) {
            if (isset($cells[''])) {
                $this->manifest['headlines'][$scope] = $projection['summaries'][$cells['']];
            }
            // Summary indices are unique across scopes. Aliases of the
            // identical inclusive view can reuse the same immutable page.
            $part = 'scope:'.$cells[array_key_first($cells)];
            // Only reuse a page for genuinely identical cell maps. Ordinary
            // comparisons can carry protected bands absent in the outlier view.
            if (isset($this->pages[$part]) && $this->pages[$part]['cells'] !== $cells) {
                $part .= ':'.count($this->manifest['scopes']);
            }
            $this->manifest['scopes'][$scope] = $part;
            if (isset($this->pages[$part])) {
                continue;
            }
            $summaries = [];
            foreach ($cells as $key => $index) {
                $summaries[$index] = $projection['summaries'][$index];
                if ($key === '') {
                    continue;
                }
                $page = self::indexFor($key);
                $this->manifest['indexes'][$page] = true;
                $this->pages[$page][$key][] = $part;
            }
            $this->pages[$part] = ['cells' => $cells, 'summaries' => $summaries];
        }
    }

    public static function indexFor(string $selectionKey): string
    {
        // Canonical dimension keys are already alphabetically sorted.
        $names = [];
        foreach (explode('&', $selectionKey) as $pair) {
            $names[] = explode('=', $pair, 2)[0];
        }

        return 'choices:'.implode('+', $names);
    }

    public function manifest(): string
    {
        return self::encode($this->manifest);
    }

    public function rows(string $id): iterable
    {
        foreach ($this->pages as $part => $page) {
            yield ['snapshot_id' => $id, 'part' => $part, 'payload' => self::encode($page)];
        }
    }

    public function popular(): iterable
    {
        yield self::MANIFEST => $this->manifest();
        foreach (['BE', 'NL'] as $country) {
            $scope = Selection::root($country, 'employee', 'gross_month', 0, false);
            $part = $this->manifest['scopes'][$scope] ?? null;
            if ($part !== null) {
                yield $part => self::encode($this->pages[$part]);
            }
        }
    }

    private static function encode(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
