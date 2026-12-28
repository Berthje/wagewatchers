<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Publications\ReleaseService;
use Illuminate\Console\Command;

final class PublishStatistics extends Command
{
    protected $signature = 'wagewatchers:publish {--demo : Use only the isolated local preview database}';

    protected $description = 'Build and atomically install privacy-screened salary comparisons and annual editions';

    public function handle(ReleaseService $releases): int
    {
        $id = $releases->publish((bool) $this->option('demo'));
        $this->info("Completed publication batch $id.");

        return self::SUCCESS;
    }
}
