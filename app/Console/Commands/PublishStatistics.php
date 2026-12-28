<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Publications\ReleasePolicy;
use App\Domain\Publications\ReleaseService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class PublishStatistics extends Command
{
    protected $signature = 'wagewatchers:publish
        {--demo : Use only the isolated local preview database}
        {--if-revoked : Rebuild a withdrawn website release at its previous cutoff, if pending}';

    protected $description = 'Build and atomically install privacy-screened salary comparisons and annual editions';

    /** Retry a missed opening at the next local midnight, without turning weekly releases into daily ones. */
    public static function due(bool $opening): bool
    {
        $local = now(ReleasePolicy::EDITION_ZONE);
        $year = ReleasePolicy::publicEdition($local);
        if ($year === null) {
            return ! $opening;
        }

        // A successful batch counts even when every cell was suppressed or the snapshot was later withdrawn.
        // Monday's normal job also skips a duplicate if midnight already published on that day.
        $cutoff = $opening ? ReleasePolicy::opensAt($year) : $local->startOfDay()->utc();

        return ! DB::table('publication_state as state')->useWritePdo()
            ->join('publication_batches as batch', 'batch.id', '=', 'state.last_id')
            ->where('state.id', 1)->where('batch.source', 'website')
            ->where('batch.as_of', '>=', $cutoff->format('Y-m-d H:i:sP'))->exists();
    }

    public function handle(ReleaseService $releases): int
    {
        if ($this->option('if-revoked') && $this->option('demo')) {
            $this->error('Only a website release can be rebuilt after a withdrawal.');

            return self::FAILURE;
        }
        $id = $this->option('if-revoked')
            ? $releases->rebuildRevoked()
            : $releases->publish((bool) $this->option('demo'));
        if ($id === null) {
            return self::SUCCESS;
        }

        $this->info("Completed publication batch $id.");

        return self::SUCCESS;
    }
}
