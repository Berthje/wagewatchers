<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE publication_state
                ADD COLUMN refresh_cutoff timestamptz,
                ADD CONSTRAINT publication_refresh_requires_revocation
                    CHECK (refresh_cutoff IS NULL OR (active_id IS NULL AND last_id IS NOT NULL))
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE publication_state DROP COLUMN refresh_cutoff');
    }
};
