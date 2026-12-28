<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // A fixing is one indivisible set. The EUR base always equals one.
        DB::unprepared(<<<'SQL'
            CREATE TABLE exchange_rate_sets (
                id uuid PRIMARY KEY DEFAULT uuidv7(),
                fixing_date date NOT NULL CHECK (fixing_date >= DATE '2005-07-01' AND isfinite(fixing_date)),
                revision integer NOT NULL CHECK (revision > 0),
                provider text NOT NULL DEFAULT 'ECB' CHECK (provider = 'ECB'),
                feed text NOT NULL CHECK (feed IN ('90d', 'history')),
                fetched_at timestamptz NOT NULL,
                source_sha256 char(64) NOT NULL CHECK (source_sha256 ~ '^[0-9a-f]{64}$'),
                rates_sha256 char(64) NOT NULL CHECK (rates_sha256 ~ '^[0-9a-f]{64}$'),
                czk numeric(24,12) NOT NULL CHECK (czk > 0 AND czk < 'Infinity'),
                dkk numeric(24,12) NOT NULL CHECK (dkk > 0 AND dkk < 'Infinity'),
                huf numeric(24,12) NOT NULL CHECK (huf > 0 AND huf < 'Infinity'),
                pln numeric(24,12) NOT NULL CHECK (pln > 0 AND pln < 'Infinity'),
                ron numeric(24,12) NOT NULL CHECK (ron > 0 AND ron < 'Infinity'),
                sek numeric(24,12) NOT NULL CHECK (sek > 0 AND sek < 'Infinity'),
                UNIQUE (fixing_date, revision)
            );

            CREATE OR REPLACE FUNCTION preserve_exchange_rate_set() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'Exchange rate sets are immutable. Append a revision.';
            END;
            $$;

            CREATE TRIGGER preserve_exchange_rate_set
                BEFORE UPDATE OR DELETE ON exchange_rate_sets
                FOR EACH ROW EXECUTE FUNCTION preserve_exchange_rate_set();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE exchange_rate_sets;
            DROP FUNCTION preserve_exchange_rate_set();
        SQL);
    }
};
