<?php

declare(strict_types=1);

namespace App\Domain\Posts;

use App\Domain\Entries\Catalog\Choices;
use App\Domain\Entries\Catalog\Roles;
use App\Domain\Entries\Packs\MarketPack;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The review and the public read use one explicit projection. Neither path
 * reads notes, private context, receipt lines, exact age, location or title.
 */
final class PostProjection
{
    public const string NOTICE = 'public-package-1';

    private const array BENEFITS = [
        'meal_vouchers', 'lunch', 'meal_cash', 'workplace_meals', 'eco_vouchers', 'pension', 'insurance',
        'bonus', 'holiday_pay', 'year_end', 'thirteenth_month', 'fourteenth_month', 'extra_payments',
        'company_car', 'employer_bike', 'mobility_budget', 'ikb', 'equity', 'stock_options', 'share_purchase',
        'travelcard', 'car_allowance', 'commute', 'home_office', 'expenses', 'business_mileage',
        'commission', 'performance_bonus', 'performance_share', 'profit_share', 'productivity_bonus',
        'overtime', 'night_work', 'night_shift', 'weekend_holiday', 'on_call', 'shift_premium',
        'holiday_supplement', 'feriepenge', 'holiday_bonus', 'holiday_vouchers', 'extra_months',
        'extra_leave', 'savings_plan', 'statutory_bonus', 'fritvalg', 'gift_vouchers', 'sports_card',
        'cultural_vouchers', 'phone', 'staff_shuttle', 'taxsaver', 'season_ticket_loan', 'fitness',
    ];

    private const string HOURS = <<<'SQL'
        CASE WHEN e.full_time_hours IS NULL THEN NULL
             WHEN e.weekly_hours < e.full_time_hours THEN 'part_time'
             ELSE 'full_time' END
        SQL;

    public static function choices(?string $country = null): array
    {
        $labels = Choices::GROUPS;

        return [
            'country' => array_fill_keys(MarketPack::countries(), true),
            'track' => $labels['tracks'],
            'role' => array_diff_key(Roles::ALL, ['other' => true]),
            'benefit' => in_array($country, MarketPack::countries(), true)
                ? array_intersect_key(MarketPack::definitions($country), array_flip(self::BENEFITS)) : [],
            'family' => array_diff_key($labels['families'], ['other' => true]),
            'sector' => array_diff_key($labels['sector'], ['other' => true]),
            'experience' => $labels['experience'],
            'hours_band' => $labels['hours_band'],
        ];
    }

    /** Fetch the current, still-open website period, never an old public snapshot. */
    private static function current(): Builder
    {
        return DB::table('package_post_eligibility as h')->useWritePdo()
            ->join('observations as o', 'o.series_id', '=', 'h.series_id')
            ->join('submission_consents as c', 'c.observation_id', '=', 'o.id')
            ->join('revisions as r', 'r.id', '=', 'o.current_revision_id')
            ->join('entry_profiles as p', 'p.revision_id', '=', 'r.id')
            ->leftJoin('employee_pay as e', 'e.revision_id', '=', 'r.id')
            ->leftJoin('business_pay as b', 'b.revision_id', '=', 'r.id')
            ->where('o.source', 'website')->whereNull('o.ends_before')
            ->where('c.notice_version', 'manual-adult-v1')
            ->select([
                'h.generation', 'o.series_id', 'o.id as observation_id', 'o.effective_month',
                'r.id as revision_id', 'r.revision', 'r.country', 'r.track', 'r.currency',
                'p.family', 'p.role', 'p.sector', 'p.experience', 'b.rate_unit',
            ])
            ->selectRaw(self::HOURS.' AS hours_band')
            ->selectRaw(<<<'SQL'
                (SELECT jsonb_object_agg(d.metric, d.amount::text)
                    FROM derived_amounts d WHERE d.revision_id = r.id) AS amounts,
                (SELECT jsonb_object_agg(a.component, CASE WHEN a.pricing = 'priced' AND a.annual_value > 0
                    THEN a.annual_value::text END) FROM components a
                    WHERE a.revision_id = r.id AND a.present) AS extras
                SQL);
    }

    public static function forOwner(string $series): ?object
    {
        return self::current()->where('h.series_id', $series)->first();
    }

    /** Recheck after rendering. Withdrawn slugs are never reissued. */
    public static function stillPublic(array $slugs): bool
    {
        return $slugs === [] || DB::table('package_posts')->useWritePdo()
            ->where('notice_version', self::NOTICE)->whereIn('slug', $slugs)->count() === count($slugs);
    }

    /** Caller holds a transaction until public JSON is materialised. */
    public static function published(array $filters): Builder
    {
        $query = self::current()
            ->join('package_posts as post', 'post.series_id', '=', 'h.series_id')
            ->whereColumn('post.revision_id', 'r.id')
            ->whereColumn('post.observation_id', 'o.id')
            ->where('post.notice_version', self::NOTICE)
            ->addSelect(['post.slug', 'post.projection_digest', 'post.facets'])
            ->lock('FOR SHARE OF post');

        // Match only the exact, approved filter values from the reviewed post.
        // A private component or an unusually specific occupation is never a search predicate.
        $fields = array_intersect_key($filters, self::choices($filters['country'] ?? null));
        if (isset($fields['benefit'])) {
            $fields['benefit'] = [$fields['benefit']];
        }
        if ($fields) {
            $query->whereRaw('post.facets @> ?::jsonb', [json_encode($fields, JSON_THROW_ON_ERROR)]);
        }

        return $query;
    }

    /** Return a public witness only for deciding which empty state to show. */
    public static function anyVisibleSlug(): ?string
    {
        foreach (self::published([])->lazyById(20, 'post.slug', 'slug') as $row) {
            if (self::visible($row) !== null) {
                return $row->slug;
            }
        }

        return null;
    }

    /** Select a single reported rate, avoiding inferred hours or billable days. */
    private static function increments(object $row, int $priced): array
    {
        return match ($row->track) {
            'employee' => ['gross_month' => 100, 'net_month' => 100]
                // A sole extra can disclose a private cost by subtraction.
                + ($priced >= 2 ? ['tc_year' => 1000] : []),
            'freelance_sole_trader', 'freelance_company' => match ($row->rate_unit) {
                'day' => ['day_rate' => 25],
                'hour' => ['hour_rate' => 1],
                default => ['annual_revenue' => 1000],
            },
            'stipend_fellowship' => ['award_month' => 100, 'award_gross_month' => 100, 'award_paid_month' => 100],
            'regulated_fee' => ['retainer_month' => 100, 'fee_hour' => 1, 'fee_case' => 25],
            'student' => ['student_gross_hour' => 1, 'student_net_hour' => 1],
            default => [],
        };
    }

    public static function review(object $row): ?array
    {
        $choices = self::choices($row->country);
        if (! isset($choices['country'][$row->country], $choices['track'][$row->track])
            || MarketPack::currency($row->country) !== $row->currency) {
            return null;
        }
        $amounts = json_decode($row->amounts ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $extras = json_decode($row->extras ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $priced = array_filter($extras, static fn (?string $value): bool => $value !== null);
        $metrics = [];
        foreach (self::increments($row, count($priced)) as $code => $step) {
            if (isset($amounts[$code])) {
                $unit = $step * MarketPack::scale($row->country);
                $amount = BigDecimal::of($amounts[$code])->dividedBy($unit, 0, RoundingMode::HalfUp)->multipliedBy($unit);
                if ($amount->isPositive()) {
                    $metrics[$code] = (string) $amount;
                }
            }
        }
        if ($metrics === []) {
            return null;
        }

        $result = ['slug' => null, 'country' => $row->country, 'track' => $row->track, 'currency' => $row->currency];
        foreach (['family', 'role', 'sector', 'experience', 'hours_band'] as $name) {
            $result[$name] = isset($choices[$name][$row->{$name}]) ? $row->{$name} : null;
        }
        $benefits = array_values(array_intersect(self::BENEFITS, array_keys($extras), array_keys($choices['benefit'])));
        $values = [];
        foreach ($benefits as $code) {
            if (isset($priced[$code])) {
                $values[$code] = self::valueBand($priced[$code], MarketPack::scale($row->country));
            }
        }

        return $result + ['metrics' => $metrics, 'benefits' => $benefits, 'benefit_values' => $values];
    }

    private static function valueBand(string $annual, int $scale): string
    {
        $low = 0;
        foreach ([500, 1000, 2500, 5000, 7500, 10000] as $limit) {
            $high = $limit * $scale;
            if (bccomp($annual, (string) $high, 6) < 0) {
                return $low.'-'.$high;
            }
            $low = $high;
        }

        return $low.'+';
    }

    public static function facets(array $review): array
    {
        return array_filter(array_intersect_key($review, self::choices($review['country'])))
            + ['benefit' => $review['benefits']];
    }

    /**
     * Scan only the opted-in category index. For each offered value, verify that
     * at least one visible card still has the reviewed content and facets.
     * Batches bound memory. A stale card cannot hide a valid later match.
     */
    public static function options(array $filters, array &$evidence = []): array
    {
        $options = [];
        $choices = self::choices($filters['country'] ?? null);
        unset($choices['country']);
        $selected = array_intersect_key($filters, $choices);
        $query = DB::table('package_posts')->useWritePdo()->where('notice_version', self::NOTICE);
        if (isset($filters['country'])) {
            $query->whereRaw("facets->>'country' = ?", [$filters['country']]);
        }
        $query->select('slug', 'facets')->chunkById(1024, static function ($batch) use ($selected, $choices, &$options, &$evidence) {
            $candidates = [];
            foreach ($batch as $row) {
                $facets = json_decode($row->facets, true, flags: JSON_THROW_ON_ERROR);
                $miss = [];
                foreach ($selected as $field => $value) {
                    if (! in_array($value, (array) ($facets[$field] ?? []), true)) {
                        $miss[$field] = true;
                    }
                }
                if (count($miss) > 1) {
                    continue;
                }
                foreach ($miss ?: $choices as $field => $_) {
                    foreach ((array) ($facets[$field] ?? []) as $value) {
                        if (is_string($value) && isset($choices[$field][$value]) && ! isset($options[$field][$value])) {
                            $candidates[$field][$value][] = $row->slug;
                        }
                    }
                }
            }

            // Start with just one witness per category. If it is stale,
            // progressively try more of the matching cards in this batch.
            for ($offset = 0, $limit = 1; $candidates !== []; $offset += $limit, $limit *= 2) {
                $slugs = [];
                foreach ($candidates as $values) {
                    foreach ($values as $ids) {
                        foreach (array_slice($ids, $offset, $limit) as $slug) {
                            $slugs[$slug] = true;
                        }
                    }
                }
                if (! $slugs) {
                    break;
                }
                $visible = [];
                foreach (self::published([])->whereIn('post.slug', array_keys($slugs))->get() as $row) {
                    if (self::visible($row) !== null) {
                        $visible[$row->slug] = true;
                    }
                }
                foreach ($candidates as $field => $values) {
                    foreach ($values as $value => $ids) {
                        foreach (array_slice($ids, $offset, $limit) as $slug) {
                            if (isset($visible[$slug])) {
                                $options[$field][$value] = true;
                                $evidence[$slug] = true;
                                unset($candidates[$field][$value]);
                                break;
                            }
                        }
                    }
                    if (! $candidates[$field]) {
                        unset($candidates[$field]);
                    }
                }
            }
        }, 'slug');

        return array_map(array_keys(...), $options);
    }

    /** Bind consent to the exact reviewed fields, even across code changes. */
    public static function digest(array $review): string
    {
        return hash('sha256', json_encode([self::NOTICE, $review], JSON_THROW_ON_ERROR));
    }

    public static function visible(object $row): ?array
    {
        $post = self::review($row);
        if (! $post || ! hash_equals($row->projection_digest, self::digest($post))) {
            return null;
        }

        $facets = json_decode($row->facets, true, flags: JSON_THROW_ON_ERROR);
        $expected = self::facets($post);
        ksort($expected);
        ksort($facets);
        if ($facets !== $expected) {
            return null;
        }

        return ['slug' => $row->slug] + $post;
    }
}
