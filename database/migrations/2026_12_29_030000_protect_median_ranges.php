<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            -- Last public band and private bucket totals only. No raw membership, amounts, or identifiers.
            CREATE TABLE publication_bands (
                selection text PRIMARY KEY,
                lower_amount bigint NOT NULL CHECK (lower_amount > 0),
                upper_amount bigint NOT NULL CHECK (upper_amount > lower_amount),
                buckets jsonb NOT NULL CHECK (jsonb_typeof(buckets) = 'array' AND jsonb_array_length(buckets) = 64)
            );
            REVOKE ALL ON publication_bands FROM PUBLIC;
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE publication_bands');
    }
};
