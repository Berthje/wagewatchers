<?php

declare(strict_types=1);

namespace App\Domain\Publications;

use App\Domain\Entries\Catalog;
use App\Domain\Entries\Catalog\Locations;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The batch writer alone reads current facts and private references. */
final class FactReader
{
    private readonly int $lastEdition;

    private readonly array $calendar;

    private readonly array $catalog;

    private array $cutoffs = [];

    private array $choices = [];

    public function __construct(private readonly CarbonImmutable $asOf, private readonly string $source)
    {
        $local = $asOf->setTimezone('Europe/Brussels');
        $this->lastEdition = ReleasePolicy::latestEdition($local);
        $this->calendar = [
            'from' => $local->startOfMonth()->subMonths(23)->format('Y-m'),
            'to' => $local->format('Y-m'),
        ];
        $this->catalog = Catalog::options();
        foreach (array_keys($this->catalog['countries']) as $country) {
            $this->choices[$country] = Selection::choices($country, $this->catalog);
        }
    }

    public function load(): PublicationInput
    {
        $input = new PublicationInput($this->calendar);
        foreach (DB::table('publication_editions as e')->useWritePdo()
            ->join('publication_batches as b', 'b.id', '=', 'e.first_batch')
            ->where('b.source', $this->source)
            ->selectRaw('e.country, e.track, e.edition, extract(epoch from b.as_of) as cutoff')
            ->get() as $row) {
            $this->cutoffs[$row->country][$row->track][$row->edition] = (float) $row->cutoff;
        }

        $parameters = [$this->source, $this->asOf->format('Y-m-d H:i:s.uP')];
        foreach (DB::cursor(<<<'SQL'
            SELECT f.series_id, f.observation_id, f.revision_id, f.effective_month,
                   f.country, f.track, coalesce(c.role, f.role) AS role, coalesce(c.family, f.family) AS family,
                   f.experience, f.hours_band, f.region, f.city, f.age,
                   coalesce(c.education, f.education) AS education, coalesce(c.sector, f.sector) AS sector,
                   coalesce(c.seniority, f.seniority) AS seniority, f.status, f.work_mode,
                   coalesce(c.company_size, f.company_size) AS company_size, f.benefits,
                   p.experience_years, p.age_years, coalesce(c.study, p.study) AS study,
                   coalesce(c.province, p.province) AS province, coalesce(tw.telework_days, c.telework_days) AS telework_days,
                   CASE WHEN e.weekly_hours IS NULL THEN NULL
                        WHEN e.weekly_hours < 30 THEN 'under_30'
                        WHEN e.weekly_hours < 35 THEN '30_34'
                        WHEN e.weekly_hours < 38 THEN '35_37'
                        WHEN e.weekly_hours < 40 THEN '38_39'
                        ELSE '40_plus' END AS weekly_hours,
                   (SELECT jsonb_agg(jsonb_build_object('education', d.education, 'study', d.study) ORDER BY d.position)
                    FROM additional_degrees d WHERE d.revision_id = f.revision_id) AS qualifications,
                   extract(epoch from o.submitted_at) AS submitted,
                   jsonb_object_agg(f.metric, f.amount::text) AS amounts,
                   jsonb_object_agg(f.metric, true) FILTER (WHERE rolling.observation_id IS NOT NULL) AS prior_rolling,
                   jsonb_object_agg(f.metric, true) FILTER (WHERE annual.observation_id IS NOT NULL) AS prior_annual
            FROM metric_facts f
            JOIN publication_inputs o ON o.id = f.observation_id AND o.current_revision_id = f.revision_id
            JOIN entry_profiles p ON p.revision_id = f.revision_id
            LEFT JOIN profile_classifications c ON c.revision_id = f.revision_id AND f.source = 'legacy'
            LEFT JOIN employee_pay e ON e.revision_id = f.revision_id
            LEFT JOIN employee_telework tw ON tw.revision_id = f.revision_id
            LEFT JOIN publication_scores rolling ON rolling.observation_id = f.observation_id
                AND rolling.revision_id = f.revision_id AND rolling.metric = f.metric AND rolling.edition = 0
            LEFT JOIN publication_scores annual ON annual.observation_id = f.observation_id
                AND annual.revision_id = f.revision_id AND annual.metric = f.metric
                AND annual.edition = extract(year from f.effective_month)::int
            WHERE o.source = ? AND o.submitted_at <= ?::timestamptz
            GROUP BY f.series_id, f.observation_id, f.revision_id, f.effective_month,
                f.country, f.track, f.role, f.family, f.experience, f.hours_band,
                f.region, f.city, f.age, f.education, f.sector, f.seniority,
                f.status, f.work_mode, f.company_size, f.benefits, o.submitted_at, p.revision_id, p.experience_years, p.age_years, p.study, p.province, e.weekly_hours, tw.telework_days, c.revision_id
            ORDER BY f.effective_month DESC, f.country, f.series_id, f.observation_id
            SQL, $parameters, false) as $row) {
            $month = substr($row->effective_month, 0, 7);
            $year = (int) substr($month, 0, 4);
            $rolling = $month >= $this->calendar['from'] && $month <= $this->calendar['to'];
            $annual = substr($month, 5) !== '12'
                && $this->eligibleEdition($row->country, $row->track, $year, (float) $row->submitted);
            if (! $rolling && ! $annual) {
                continue;
            }
            $record = $this->record($row);
            if ($record === null) {
                continue;
            }
            if ($rolling) {
                $input->add($record, 0, json_decode($row->prior_rolling ?? '{}', true, flags: JSON_THROW_ON_ERROR));
            }
            if ($annual) {
                $input->add($record, $year, json_decode($row->prior_annual ?? '{}', true, flags: JSON_THROW_ON_ERROR));
            }
        }

        // Count first manual contributions independently of classification,
        // metric eligibility, later raises and the effective date of pay.
        foreach (DB::cursor(<<<'SQL'
            SELECT o.series_id, r.country, r.track,
                extract(epoch from o.submitted_at) AS submitted,
                to_char(o.submitted_at AT TIME ZONE 'Europe/Brussels', 'YYYY-MM') AS month
            FROM publication_inputs o
            JOIN revisions r ON r.id = o.current_revision_id
            WHERE o.source = ? AND o.submitted_at <= ?::timestamptz AND o.is_initial
            ORDER BY o.series_id
            SQL, $parameters, false) as $row) {
            $year = (int) substr($row->month, 0, 4);
            if (substr($row->month, 5) !== '12'
                && $this->eligibleEdition($row->country, $row->track, $year, (float) $row->submitted)) {
                $key = implode('|', [$row->country, $row->track, $year]);
                $input->submissions[$key][$row->series_id] = null;
            }
        }

        return $input;
    }

    private function eligibleEdition(string $country, string $track, int $year, float $submitted): bool
    {
        return $year >= 1000 && $year <= $this->lastEdition
            && $submitted <= ($this->cutoffs[$country][$track][$year] ?? INF);
    }

    private function record(object $row): ?PayRecord
    {
        $choices = $this->choices[$row->country] ?? null;
        if ($choices === null || ! isset(ReleasePolicy::METRICS[$row->track])
            || ! isset($choices['family'][$row->family])
            || ($row->role !== 'other' && ($choices['role'][$row->role]['family'] ?? null) !== $row->family)
            || ! isset($choices['experience'][$row->experience])) {
            return null;
        }
        $dimensions = [];
        foreach (ReleasePolicy::FACETS as $name) {
            // An unclassified salary can inform its country or sector.
            // There is no meaningful collective occupation called "other".
            if (in_array($name, ['role', 'family'], true) && $row->$name === 'other') {
                continue;
            }
            $value = $row->{$name} ?? null;
            if ($value !== null && in_array($name, ['age_years', 'experience_years'], true)) {
                $value = 'y'.$value;
            }
            if ($name === 'telework_days' && $value !== null) {
                $days = (float) $value;
                $value = match (true) {
                    $days < 0 || $days > 7 => null,
                    $days > 5 => 'd5_plus',
                    floor($days) === $days => 'd'.(int) $days,
                    default => 'd'.(int) $days.'_'.(int) ceil($days),
                };
            }
            if ($value !== null && isset($choices[$name][$value]) && ! in_array($value, ['withheld', 'country_only', 'national'], true)) {
                $dimensions[$name] = $value;
            }
        }
        $profile = $this->catalog['countries'][$row->country];
        if (isset($dimensions['province']) && ($profile['parents'][$row->province] ?? null) !== $row->region) {
            unset($dimensions['province']);
        }
        if ($row->city !== null) {
            $city = ($profile['cities'] ?: Locations::cities($row->country))[$row->city] ?? null;
            if (($city['region'] ?? null) === $row->region) {
                $dimensions['city'] = $row->city;
            }
        }
        $qualifications = [];
        foreach (json_decode($row->qualifications ?? '[]', true, flags: JSON_THROW_ON_ERROR) as $degree) {
            if (isset($choices['education'][$degree['education']]) && $degree['education'] !== 'withheld') {
                $qualifications[] = ['education' => $degree['education']]
                    + (isset($choices['study'][$degree['study']]) ? ['study' => $degree['study']] : []);
            }
        }

        return new PayRecord(
            $row->series_id, $row->observation_id, $row->revision_id, $row->country, $row->track, $dimensions,
            json_decode($row->amounts, true, flags: JSON_THROW_ON_ERROR),
            array_intersect_key(json_decode($row->benefits, true, flags: JSON_THROW_ON_ERROR), $choices['benefit']),
            $qualifications,
        );
    }
}
