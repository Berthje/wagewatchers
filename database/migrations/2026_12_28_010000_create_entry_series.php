<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The circular FK is deferred so a new observation can have a non-null
        // current revision from its first INSERT through its final DELETE.
        DB::unprepared(<<<'SQL'
            CREATE TABLE pack_versions (
                country char(2) NOT NULL,
                version text NOT NULL,
                currency char(3) NOT NULL,
                effective_from date NOT NULL,
                effective_until date CHECK (effective_until > effective_from),
                reviewed_on date NOT NULL,
                policy_source text NOT NULL,
                content_checksum char(64) NOT NULL,
                PRIMARY KEY (country, version),
                UNIQUE (country, version, currency)
            );

            CREATE TABLE entry_series (
                id uuid PRIMARY KEY,
                created_at timestamptz NOT NULL DEFAULT now()
            );

            CREATE TABLE observations (
                id uuid PRIMARY KEY,
                series_id uuid NOT NULL REFERENCES entry_series ON DELETE CASCADE,
                effective_month date NOT NULL CHECK (EXTRACT(DAY FROM effective_month) = 1),
                ends_before date CHECK (ends_before > effective_month AND EXTRACT(DAY FROM ends_before) = 1),
                submitted_at timestamptz NOT NULL DEFAULT now(),
                source text NOT NULL CHECK (source IN ('website', 'legacy', 'demo')),
                current_revision_id uuid NOT NULL,
                UNIQUE (series_id, effective_month),
                UNIQUE (id, series_id, current_revision_id, effective_month, source)
            );
            CREATE INDEX observations_current ON observations (current_revision_id);

            CREATE TABLE revisions (
                id uuid PRIMARY KEY,
                observation_id uuid NOT NULL REFERENCES observations ON DELETE CASCADE,
                revision integer NOT NULL CHECK (revision > 0),
                effective_month date NOT NULL CHECK (EXTRACT(DAY FROM effective_month) = 1),
                country char(2) NOT NULL,
                currency char(3) NOT NULL,
                pack_version text NOT NULL,
                calculation_version text NOT NULL,
                track text NOT NULL CHECK (track IN (
                    'employee', 'freelance_sole_trader', 'freelance_company',
                    'stipend_fellowship', 'regulated_fee', 'student'
                )),
                created_at timestamptz NOT NULL DEFAULT now(),
                UNIQUE (observation_id, revision),
                UNIQUE (id, observation_id, effective_month),
                UNIQUE (id, track),
                UNIQUE (id, country, track),
                UNIQUE (id, country, pack_version, track),
                FOREIGN KEY (country, pack_version, currency) REFERENCES pack_versions (country, version, currency)
            );
            ALTER TABLE observations ADD CONSTRAINT observations_current_revision_fk
                FOREIGN KEY (current_revision_id, id, effective_month)
                REFERENCES revisions (id, observation_id, effective_month) DEFERRABLE INITIALLY DEFERRED;

            CREATE TABLE entry_profiles (
                revision_id uuid PRIMARY KEY REFERENCES revisions ON DELETE CASCADE,
                region text NOT NULL,
                city text,
                role text NOT NULL,
                family text NOT NULL,
                experience text NOT NULL,
                age text NOT NULL,
                education text NOT NULL,
                seniority text,
                sector text,
                status text,
                work_mode text,
                company_size text,
                leave_days numeric(5,2) CHECK (leave_days BETWEEN 0 AND 366),
                adv_days numeric(5,2) CHECK (adv_days BETWEEN 0 AND 366),
                commute_km numeric(8,2) CHECK (commute_km BETWEEN 0 AND 40075),
                commute_minutes integer CHECK (commute_minutes BETWEEN 0 AND 1440),
                CHECK (region <> 'country_only' OR city IS NULL)
            );

            CREATE TABLE entry_private_details (
                revision_id uuid PRIMARY KEY REFERENCES revisions ON DELETE CASCADE,
                raw_title text,
                company_name text,
                notes text
            );

            CREATE TABLE entry_warnings (
                revision_id uuid NOT NULL REFERENCES revisions ON DELETE CASCADE,
                warning text NOT NULL,
                position smallint NOT NULL,
                PRIMARY KEY (revision_id, warning)
            );

            CREATE TABLE derived_amounts (
                revision_id uuid NOT NULL REFERENCES revisions ON DELETE CASCADE,
                metric text NOT NULL,
                amount numeric(28,6) NOT NULL CHECK (amount > 0 AND amount <> 'NaN'),
                position smallint NOT NULL,
                PRIMARY KEY (revision_id, metric),
                UNIQUE (revision_id, metric, amount)
            );

            CREATE TABLE entry_breakdowns (
                revision_id uuid PRIMARY KEY REFERENCES revisions ON DELETE CASCADE,
                known_tc_year numeric(28,6),
                gross_cash_year numeric(28,6),
                revenue_scenario numeric(28,6)
            );

            CREATE TABLE metric_facts (
                series_id uuid NOT NULL,
                observation_id uuid NOT NULL,
                revision_id uuid NOT NULL,
                source text NOT NULL,
                effective_month date NOT NULL,
                country char(2) NOT NULL,
                region text NOT NULL,
                city text,
                track text NOT NULL,
                role text NOT NULL CHECK (role <> 'other'),
                family text NOT NULL,
                experience text NOT NULL,
                age text NOT NULL,
                education text NOT NULL,
                seniority text,
                sector text,
                status text,
                work_mode text,
                company_size text,
                hours_band text,
                metric text NOT NULL,
                amount numeric(28,6) NOT NULL,
                benefits jsonb NOT NULL DEFAULT '{}'::jsonb,
                PRIMARY KEY (observation_id, metric),
                CHECK (jsonb_typeof(benefits) = 'object'
                    AND NOT jsonb_path_exists(benefits, '$.* ? (@.type() != "boolean")')),
                CHECK ((track = 'employee' AND hours_band IS NOT NULL AND hours_band IN ('part_time', 'full_time'))
                    OR (track <> 'employee' AND hours_band IS NULL)),
                FOREIGN KEY (observation_id, series_id, revision_id, effective_month, source)
                    REFERENCES observations (id, series_id, current_revision_id, effective_month, source) ON DELETE CASCADE,
                FOREIGN KEY (revision_id, country, track) REFERENCES revisions (id, country, track) ON DELETE CASCADE,
                FOREIGN KEY (revision_id, metric, amount)
                    REFERENCES derived_amounts (revision_id, metric, amount) ON DELETE CASCADE
            );
            CREATE INDEX metric_facts_cohort ON metric_facts (country, track, metric, effective_month, family);
            CREATE INDEX metric_facts_revision ON metric_facts (revision_id);
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE metric_facts, entry_breakdowns, derived_amounts, entry_warnings,
                entry_private_details, entry_profiles, revisions, observations, entry_series, pack_versions;
            SQL);
    }
};
