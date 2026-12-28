<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Publications\ReleaseService;
use Illuminate\Console\Command;

final class PublishStatistics extends Command
{
    protected $signature = 'wagewatchers:publish
        {--demo : Use only the isolated local preview database}
        {--if-revoked : Rebuild a withdrawn website release at its previous cutoff, if pending}';

    protected $description = 'Build and atomically install privacy-screened salary comparisons and annual editions';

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
