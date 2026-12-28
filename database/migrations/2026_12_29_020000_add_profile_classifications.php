<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            -- Approved categorical refinements are revision-scoped. The original signed
            -- source, sealed target and calculated monetary amounts are immutable.
            CREATE TABLE profile_classifications (
                revision_id uuid PRIMARY KEY REFERENCES entry_profiles (revision_id) ON DELETE CASCADE,
                role text CHECK (role ~ '^[a-z0-9_]{1,90}$' AND role <> 'other'),
                family text CHECK (family ~ '^[a-z0-9_]{1,40}$' AND family <> 'other'),
                sector text CHECK (sector ~ '^[a-z0-9_]{1,40}$' AND sector <> 'other'),
                company_size text CHECK (company_size ~ '^[a-z0-9_]{1,32}$'),
                seniority text CHECK (seniority ~ '^[a-z0-9_]{1,32}$'),
                telework_days numeric(3,2) CHECK (telework_days BETWEEN 0 AND 7),
                education text CHECK (education ~ '^[a-z0-9_]{1,32}$'),
                study text CHECK (study ~ '^[a-z0-9_]{1,32}$'),
                province text CHECK (province ~ '^[a-z0-9_]{1,48}$'),
                CHECK (role IS NULL OR family IS NOT NULL),
                CHECK (study IS NULL OR education IS NOT NULL)
            );
            REVOKE ALL ON profile_classifications FROM PUBLIC;
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE profile_classifications');
    }
};
