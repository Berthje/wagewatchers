<?php

declare(strict_types=1);

namespace App\Support;

use App\Domain\Entries\Catalog;
use App\Domain\Publications\ReleasePolicy;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class Comparison
{
    /** Strict projection keeps free text, pay, key material and other private state out of Inertia URLs. */
    public static function filters(array $source, bool $edition = false): array
    {
        $catalog = Catalog::options();
        $country = $source['country'] ?? 'BE';
        $track = $source['track'] ?? 'employee';
        if (! is_string($country) || ! isset($catalog['countries'][$country])
            || ! is_string($track) || ! isset(ReleasePolicy::METRICS[$track])) {
            throw new BadRequestHttpException;
        }

        $metrics = ReleasePolicy::METRICS[$track];
        $metric = $source['metric'] ?? ($edition && $track === 'employee' ? 'gross_year' : $metrics[0]);
        $outliers = $source['include_outliers'] ?? false;
        if (! in_array($metric, $metrics, true) ||
            ! in_array($outliers, [true, false, 'true', 'false', 0, 1, '1', '0'], true)) {
            throw new BadRequestHttpException;
        }
        $filters = compact('country', 'track', 'metric') + ['include_outliers' => in_array($outliers, [true, 1, '1'], true)];

        foreach (array_diff_key($source, $filters) as $key => $value) {
            if (! in_array($key, ReleasePolicy::FACETS, true) || ! is_string($value)) {
                throw new BadRequestHttpException;
            }
            $options = match ($key) {
                'region' => $catalog['countries'][$country]['regions'],
                'role' => $catalog['roles'],
                'family' => $catalog['families'],
                'benefit' => $catalog['packs'][$country]['benefits'],
                'status' => $catalog['packs'][$country]['status'],
                default => $catalog[$key] ?? [],
            };
            if (! isset($options[$value]) || in_array($value, ['country_only', 'withheld'], true)
                || ($track !== 'employee' && in_array($key, ['hours_band', 'status'], true))
                || ($key === 'benefit' && ! in_array($track, $options[$value]['tracks'], true))) {
                throw new BadRequestHttpException;
            }
            $filters[$key] = $value;
        }

        if (isset($filters['role'], $filters['family']) &&
            $catalog['roles'][$filters['role']]['family'] !== $filters['family']) {
            throw new BadRequestHttpException;
        }

        return $filters;
    }

    public static function showcase(): array
    {
        return [
            'role' => 'process_operator', 'region' => 'flanders',
            'hours_band' => 'full_time', 'sector' => 'manufacturing',
        ];
    }
}
