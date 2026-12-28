<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Older immutable fixings lack the optional currencies. Never backfill an assumed quote. */
    private const array CURRENCIES = ['gbp', 'chf', 'isk', 'nok', 'try'];

    public function up(): void
    {
        foreach (self::CURRENCIES as $code) {
            DB::statement("ALTER TABLE exchange_rate_sets ADD COLUMN \"$code\" numeric(24,12)
                CHECK (\"$code\" > 0 AND \"$code\" < 'Infinity')");
        }
    }

    public function down(): void
    {
        foreach (self::CURRENCIES as $code) {
            if (DB::table('exchange_rate_sets')->whereNotNull($code)->exists()) {
                throw new LogicException('A stored fixing depends on these currencies.');
            }
            DB::statement("ALTER TABLE exchange_rate_sets DROP COLUMN \"$code\"");
        }
    }
};
