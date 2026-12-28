<?php

declare(strict_types=1);

namespace App\Domain\Publications;

/** An immutable reference population for one metric and one effective window. */
final class OutlierScorer
{
    /** @var array<string,PeerDistribution|array<string,float>> */
    private array $groups = [];

    /** @param  iterable<PayRecord>  $reference */
    public function __construct(private readonly string $metric, iterable $reference)
    {
        foreach ($reference as $row) {
            $basis = $row->basis($metric);
            $amount = (float) ($row->amounts[$basis] ?? 0);
            if (! is_finite($amount) || $amount <= 0) {
                continue;
            }
            $log = log($amount);
            foreach ($this->keys($row, $basis, true) as $key) {
                $this->groups[$key][$row->series] = $log;
            }
        }
    }

    public function score(PayRecord $row): OutlierScore
    {
        $basis = $row->basis($this->metric);
        $amount = (float) ($row->amounts[$basis] ?? 0);
        if (! is_finite($amount) || $amount <= 0) {
            return new OutlierScore('nonpositive');
        }

        $largest = 0;
        foreach ($this->keys($row, $basis, false) as $level => $key) {
            if (! isset($this->groups[$key])) {
                continue;
            }
            if (is_array($this->groups[$key])) {
                $this->groups[$key] = new PeerDistribution($this->groups[$key]);
            }
            $peers = $this->groups[$key];
            $largest = max($largest, $peers->others($row->series));
            $score = $peers->fit($row->series, $amount, $level);
            if ($score !== null) {
                return $score;
            }
        }

        return new OutlierScore($largest < ReleasePolicy::PEERS ? 'insufficient' : 'degenerate', $largest);
    }

    private function keys(PayRecord $row, string $basis, bool $indexing): iterable
    {
        $d = $row->dimensions;
        $experience = array_search($d['experience'], ReleasePolicy::EXPERIENCE, true);
        $bands = [$d['hours_band'] ?? '-'];
        if ($basis === 'gross_fte_month') {
            $bands[] = '*';
        }

        foreach ($bands as $band) {
            $root = implode('|', [$row->country, $row->track, $basis, $band]);
            $suffix = $band === '*' ? '_fte' : '';
            $classified = isset($d['role'], $d['family']);
            if ($indexing || ! $classified) {
                yield 'country_experience'.$suffix => "$root|*|experience|$experience";
                yield 'country'.$suffix => "$root|*";
            }
            if (! $classified) {
                continue;
            }
            $role = $d['role'];
            $prefix = $root.'|'.$d['family'];
            yield 'role_experience'.$suffix => "$prefix|role|$role|$experience";
            yield 'family_experience'.$suffix => "$prefix|experience|$experience";
            // A band contributes to its own and immediately adjacent windows.
            $neighbours = $indexing ? [$experience - 1, $experience, $experience + 1] : [$experience];
            foreach ($neighbours as $index) {
                if (isset(ReleasePolicy::EXPERIENCE[$index])) {
                    yield 'family_adjacent'.$suffix => "$prefix|adjacent|$index";
                }
            }
            yield 'family'.$suffix => $prefix;
        }
    }
}
