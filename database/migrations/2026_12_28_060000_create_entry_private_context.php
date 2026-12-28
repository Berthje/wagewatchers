<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Sparse by design. Existing revisions need no defaults or backfill.
        DB::unprepared(<<<'SQL'
            CREATE TABLE entry_private_context (
                revision_id uuid PRIMARY KEY,
                track text NOT NULL,
                working_days numeric(3,2),
                remote_days numeric(3,2),
                work_life smallint CHECK (work_life BETWEEN 1 AND 5),
                agreement text,
                pay_scale text,
                director_gross_month numeric(14,2),
                FOREIGN KEY (revision_id, track) REFERENCES revisions (id, track) ON DELETE CASCADE,
                CHECK (num_nonnulls(working_days, remote_days, work_life, agreement, pay_scale, director_gross_month) > 0),
                CHECK ((working_days IS NULL AND remote_days IS NULL)
                    OR (working_days IS NOT NULL AND remote_days IS NOT NULL
                        AND working_days > 0 AND working_days <= 7
                        AND remote_days BETWEEN 0 AND working_days)),
                CHECK (track = 'employee' OR (agreement IS NULL AND pay_scale IS NULL)),
                CHECK (director_gross_month IS NULL OR (track = 'freelance_company'
                    AND director_gross_month >= 0 AND director_gross_month < 'Infinity'))
            );
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE entry_private_context');
    }
};
