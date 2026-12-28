<?php

declare(strict_types=1);

namespace Tests\Feature\Publications;

use App\Domain\Entries\EntryService;

/** Generated in a rolled-back test transaction, never a public data source. */
final class Synthetic
{
    public const array PROFILE = [
        'country' => 'BE', 'role' => 'process_operator', 'experience' => '3_5',
        'age' => '25_34', 'education' => 'vocational',
        'region' => 'flanders', 'city' => 'antwerp',
        'sector' => 'manufacturing', 'work_mode' => 'onsite',
        'effective_month' => '2026-03',
    ];

    public const array EMPLOYEE = self::PROFILE + [
        'track' => 'employee', 'period' => 'month', 'weekly_hours' => '38', 'full_time_hours' => '38',
    ];

    public static function employees(int $count, ?callable $change = null, string $source = 'website'): array
    {
        $service = app(EntryService::class);
        $results = [];
        for ($i = 0; $i < $count; $i++) {
            $input = ($change ? $change($i) : []) + ['gross' => (string) (2000 + 100 * ($i % 20))] + self::EMPLOYEE;
            $results[] = $service->save($input, $source);
        }

        return $results;
    }
}
