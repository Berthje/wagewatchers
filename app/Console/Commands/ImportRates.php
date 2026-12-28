<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Currency\RefreshRates;
use Illuminate\Console\Command;
use Throwable;

final class ImportRates extends Command
{
    protected $signature = 'wagewatchers:rates {--history : Backfill all available complete ECB baskets}';

    protected $description = 'Validate and append dated ECB reference rates for display conversion';

    public function handle(RefreshRates $import): int
    {
        try {
            $result = $import->refresh((bool) $this->option('history'));
            $this->info("ECB rates through {$result['through']}. Validated {$result['validated']}, appended {$result['appended']}.");

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('ECB refresh failed. No rate sets changed.');

            return self::FAILURE;
        }
    }
}
