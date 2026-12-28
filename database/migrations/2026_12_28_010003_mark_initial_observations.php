<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE observations ADD COLUMN is_initial boolean NOT NULL DEFAULT false;
            CREATE UNIQUE INDEX observations_one_initial ON observations (series_id) WHERE is_initial;
            UPDATE observations SET is_initial = true WHERE id IN (
                SELECT DISTINCT ON (series_id) id FROM observations
                ORDER BY series_id, submitted_at, effective_month, id
            );
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE observations DROP COLUMN is_initial');
    }
};
