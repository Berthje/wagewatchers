<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE entry_profiles
              ADD COLUMN age_years smallint CHECK (age_years BETWEEN 18 AND 120),
              ADD COLUMN experience_years smallint CHECK (experience_years BETWEEN 0 AND 110),
              ADD COLUMN study text,
              ADD COLUMN province text,
              ADD CONSTRAINT age_proportion CHECK (experience_years IS NULL OR age_years IS NULL OR experience_years <= age_years),
              ADD CONSTRAINT withheld_age CHECK (age_years IS NULL OR age <> 'withheld'),
              ADD CONSTRAINT withheld_study CHECK (study IS NULL OR education <> 'withheld'),
              ADD CONSTRAINT country_level CHECK (province IS NULL OR region <> 'country_only');

            CREATE TABLE additional_degrees (
              revision_id uuid NOT NULL REFERENCES revisions ON DELETE CASCADE,
              position smallint NOT NULL CHECK (position BETWEEN 1 AND 12),
              education text NOT NULL CHECK (education <> 'withheld'),
              study text,
              PRIMARY KEY (revision_id, position)
            );
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE additional_degrees;
            ALTER TABLE entry_profiles
              DROP COLUMN age_years, DROP COLUMN experience_years, DROP COLUMN study, DROP COLUMN province;
            SQL);
    }
};
