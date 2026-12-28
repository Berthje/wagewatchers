<?php

declare(strict_types=1);

namespace App\Support;

use App\Domain\Publications\ReleasePolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The public clock is authoritative. Only the local, fictional preview has a permanent edition. */
final readonly class WrappedSeason
{
    public ?int $year;

    public ?CarbonImmutable $expiresAt;

    public function __construct()
    {
        $at = now('UTC');
        $demo = app()->environment('local') && config('app.preview') === true
            && config('database.default') === 'pgsql' && ! config('database.connections.pgsql.url')
            && DB::connection()->getDatabaseName() === 'ww_demo';

        $this->year = $demo ? ReleasePolicy::latestEdition($at) : ReleasePolicy::publicEdition($at);
        $this->expiresAt = $demo || $this->year === null ? null : ReleasePolicy::closesAt($this->year);
    }
}
