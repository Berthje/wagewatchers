<?php

declare(strict_types=1);

namespace App\Domain\Currency;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class RefreshRates
{
    /** @return array{through: string, validated: int, appended: int} */
    public function refresh(bool $history = false): array
    {
        $started = now('UTC')->toImmutable();
        $body = EcbFeed::fetch($history);
        $today = now('Europe/Brussels')->toImmutable();
        $sets = EcbXml::parse($body, $today->toDateString(), $history);
        $latest = array_key_last($sets);
        if ($latest < $today->subDays(RateSet::MAX_AGE_DAYS)->toDateString()) {
            throw new RuntimeException('Stale ECB feed.');
        }
        if (! $history && array_key_first($sets) < $today->subDays(90 + RateSet::MAX_AGE_DAYS)->toDateString()) {
            throw new RuntimeException('Unexpected date outside the rolling ECB feed.');
        }

        $source = hash('sha256', $body);
        unset($body);

        // Fetch and validate before acquiring any database lock. A malformed
        // or partial response must leave every previous fixing intact.
        $appended = DB::transaction(function () use ($sets, $started, $source, $history, $latest): int {
            DB::selectOne('SELECT pg_advisory_xact_lock(20261228, 500)', [], false);
            $current = DB::table('exchange_rate_sets')->useWritePdo()
                ->whereBetween('fixing_date', [array_key_first($sets), $latest])
                ->selectRaw('DISTINCT ON (fixing_date) fixing_date, revision, rates_sha256, fetched_at')
                ->orderBy('fixing_date')->orderByDesc('revision')
                ->get()->keyBy('fixing_date');

            $added = 0;
            $rows = [];
            foreach ($sets as $set) {
                $prior = $current->get($set->date);
                if ($prior !== null && (hash_equals($prior->rates_sha256, $set->digest)
                    || CarbonImmutable::parse($prior->fetched_at)->isAfter($started))) {
                    // A concurrent newer refresh wins, even if it finished first.
                    continue;
                }

                $row = [
                    'fixing_date' => $set->date,
                    'revision' => ($prior->revision ?? 0) + 1,
                    'feed' => $history ? 'history' : '90d',
                    'source_sha256' => $source,
                    'rates_sha256' => $set->digest,
                    'fetched_at' => $started->format('Y-m-d H:i:s.uP'),
                ];
                foreach (RateSet::SUPPORTED as $currency) {
                    $row[strtolower($currency)] = $set->rates[$currency] ?? null;
                }
                $rows[] = $row;
                $added++;
                if (count($rows) === 250) {
                    DB::table('exchange_rate_sets')->insert($rows);
                    $rows = [];
                }
            }
            if ($rows !== []) {
                DB::table('exchange_rate_sets')->insert($rows);
            }

            return $added;
        });

        return ['through' => $latest, 'validated' => count($sets), 'appended' => $appended];
    }
}
