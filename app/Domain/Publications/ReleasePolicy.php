<?php

declare(strict_types=1);

namespace App\Domain\Publications;

use App\Domain\Entries\Packs\MarketPack;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Every channel uses this one release policy, including the annual edition. */
final class ReleasePolicy
{
    public const string VERSION = '2026.3';

    public const int MINIMUM = 10;

    public const int DETAIL = 20;

    public const int DECILES = 50;

    public const int CITY = 50;

    public const int PEERS = 30;

    public const string EDITION_ZONE = 'Europe/Brussels';

    public static function opensAt(int $year): CarbonImmutable
    {
        return CarbonImmutable::create($year, 12, 20, 0, 0, 0, self::EDITION_ZONE)->utc();
    }

    public static function closesAt(int $year): CarbonImmutable
    {
        return self::opensAt($year)->addWeeks(3);
    }

    /** Last eligible distribution, including off-season data used for matched comparisons. */
    public static function latestEdition(?CarbonInterface $asOf = null): int
    {
        $local = ($asOf ?? now())->toImmutable()->setTimezone(self::EDITION_ZONE);

        return $local->year - (int) $local->lt(self::opensAt($local->year));
    }

    /** Public access ends at the exclusive upper boundary, even for an already cached release. */
    public static function publicEdition(?CarbonInterface $asOf = null): ?int
    {
        $at = $asOf ?? now();
        $year = self::latestEdition($at);

        return $at->lt(self::closesAt($year)) ? $year : null;
    }

    public const array METRICS = [
        'employee' => [
            'gross_month', 'gross_year', 'gross_fte_month', 'net_month', 'net_year',
            'tc_year', 'tc_without_mobility_year',
        ],
        'freelance_sole_trader' => ['day_rate', 'hour_rate', 'annual_revenue'],
        'freelance_company' => ['day_rate', 'hour_rate', 'annual_revenue'],
        'stipend_fellowship' => ['award_month', 'award_gross_month', 'award_paid_month'],
        'regulated_fee' => ['retainer_month', 'fee_hour', 'fee_case'],
        'student' => ['student_gross_hour', 'student_net_hour'],
    ];

    public const array FACETS = [
        'family', 'role', 'hours_band', 'weekly_hours', 'experience', 'region', 'sector', 'seniority',
        'status', 'work_mode', 'telework_days', 'company_size', 'age', 'education', 'benefit',
        'experience_years', 'age_years', 'study', 'province', 'city',
    ];

    public const array EXPERIENCE = ['0_2', '3_5', '6_10', '11_14', '15_19', '20_24', '25_29', '30_34', '35_39', '40_plus'];

    public const array MOBILITY_PAIR = ['tc_year', 'tc_without_mobility_year'];

    public static function sample(int $n): ?string
    {
        return match (true) {
            $n < self::MINIMUM => null,
            $n < 20 => '10–19',
            $n < 50 => '20–49',
            $n < 100 => '50–99',
            $n < 250 => '100–249',
            $n < 500 => '250–499',
            $n < 1000 => '500–999',
            $n < 2500 => '1,000–2,499',
            $n < 5000 => '2,500–4,999',
            default => '5,000+',
        };
    }

    /** Quantisation in local units, distinct from the cent resolution of reported amounts. */
    public static function increment(string $metric, string $country = 'BE'): string
    {
        $step = match ($metric) {
            'gross_year', 'net_year', 'tc_year', 'tc_without_mobility_year', 'annual_revenue' => '500',
            'gross_month', 'gross_fte_month', 'net_month', 'award_month',
            'award_gross_month', 'award_paid_month', 'retainer_month' => '50',
            'day_rate', 'fee_case' => '10',
            'fee_hour', 'hour_rate', 'student_net_hour', 'student_gross_hour' => '0.5',
        };

        $scale = MarketPack::scale($country);

        return $scale === 1 ? $step : bcmul($step, (string) $scale, 2);
    }
}
