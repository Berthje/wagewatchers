<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Entries\EntryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class Prune extends Command
{
    protected $signature = 'wagewatchers:prune';

    protected $description = 'Remove expired access proofs, drafts, ticket data and deletion markers';

    public function handle(EntryService $entries): int
    {
        $entries->pruneCorrections();
        DB::transaction(function () {
            foreach (['private_drafts', 'remembered_devices', 'device_pairings', 'feedback_contacts'] as $table) {
                DB::table($table)->where('expires_at', '<=', now())->delete();
            }
            DB::table('entry_grants')->where('expires_at', '<=', now())
                ->orWhere('last_used_at', '<=', now()->subMinutes(30))->delete();
            DB::table('submission_receipts')->where('created_at', '<=', now()->subDay())->delete();
            DB::table('submission_receipts')->where('created_at', '<=', now()->subMinutes(10))
                ->whereNotNull('scope_digest')->update(['scope_digest' => null, 'payload_digest' => null]);
            DB::table('feedback_access_log')->where('created_at', '<=', now()->subDays(30))->delete();
            DB::table('feedback_tickets')->where('closed_at', '<=', now()->subDays(90))->delete();
            DB::table('deletion_ledger')->where('erased_at', '<=', now()->subDays(35))->delete();
        });
        $this->info('Private data retention sweep completed.');

        return self::SUCCESS;
    }
}
