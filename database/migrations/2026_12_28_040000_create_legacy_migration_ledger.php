<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE legacy_runs (
                id char(64) PRIMARY KEY,
                source_namespace text NOT NULL,
                identity_digest char(64) NOT NULL,
                manifest_file text NOT NULL,
                source_digest char(64) NOT NULL,
                policy_digest char(64) NOT NULL,
                business_digest char(64) NOT NULL,
                target_digest char(64) NOT NULL,
                status text NOT NULL CHECK (status IN ('loading', 'complete', 'rolled_back')),
                as_of timestamptz NOT NULL,
                started_at timestamptz NOT NULL DEFAULT now(),
                completed_at timestamptz,
                rolled_back_at timestamptz
            );
            CREATE UNIQUE INDEX legacy_one_shadow_generation ON legacy_runs ((1)) WHERE status <> 'rolled_back';

            CREATE TABLE legacy_checkpoints (
                run_id char(64) NOT NULL REFERENCES legacy_runs,
                batch integer NOT NULL CHECK (batch > 0),
                parent_count integer NOT NULL CHECK (parent_count BETWEEN 0 AND 200),
                child_count integer NOT NULL CHECK (child_count >= 0),
                business_digest char(64) NOT NULL,
                committed_at timestamptz NOT NULL DEFAULT now(),
                PRIMARY KEY (run_id, batch)
            );

            CREATE TABLE legacy_origins (
                source_key char(64) PRIMARY KEY,
                run_id char(64) NOT NULL REFERENCES legacy_runs,
                batch integer NOT NULL,
                source_digest char(64) NOT NULL,
                output_digest char(64) NOT NULL,
                target_digest char(64),
                disposition text NOT NULL CHECK (disposition IN ('imported', 'held', 'quarantined', 'excluded', 'suppressed')),
                source_version integer,
                manual_state text NOT NULL CHECK (manual_state IN ('manual', 'non_manual', 'unverified')),
                review_state text NOT NULL,
                ownership text NOT NULL CHECK (ownership IN ('missing', 'expired', 'unknown_expiry', 'unverified', 'excluded')),
                month_evidence text CHECK (month_evidence IN ('verified', 'submitted_proxy')),
                classification text CHECK (classification IN ('structured', 'verified', 'inferred')),
                series_id uuid UNIQUE REFERENCES entry_series ON DELETE SET NULL,
                observation_id uuid UNIQUE REFERENCES observations ON DELETE SET NULL,
                revision_id uuid UNIQUE REFERENCES revisions ON DELETE SET NULL,
                CHECK ((target_digest IS NOT NULL) = (disposition = 'imported')),
                CHECK (disposition <> 'imported' OR manual_state = 'manual'),
                FOREIGN KEY (run_id, batch) REFERENCES legacy_checkpoints DEFERRABLE INITIALLY DEFERRED
            );

            CREATE TABLE legacy_children (
                source_key char(64) PRIMARY KEY,
                parent_key char(64) NOT NULL,
                run_id char(64) NOT NULL REFERENCES legacy_runs,
                batch integer NOT NULL,
                source_digest char(64) NOT NULL,
                disposition text NOT NULL CHECK (disposition IN ('mapped', 'merged', 'held', 'excluded')),
                component text,
                FOREIGN KEY (run_id, batch) REFERENCES legacy_checkpoints DEFERRABLE INITIALLY DEFERRED
            );
            CREATE INDEX legacy_children_parent ON legacy_children (parent_key);

            CREATE TABLE legacy_issues (
                run_id char(64) NOT NULL REFERENCES legacy_runs,
                batch integer NOT NULL,
                source_key char(64) NOT NULL,
                source_table text NOT NULL CHECK (source_table IN ('SalaryEntry', 'EntryBenefit')),
                field text NOT NULL,
                reason text NOT NULL,
                severity text NOT NULL CHECK (severity IN ('info', 'review', 'blocking')),
                disposition text NOT NULL,
                rule_version text NOT NULL,
                PRIMARY KEY (run_id, source_key, field, reason),
                FOREIGN KEY (run_id, batch) REFERENCES legacy_checkpoints DEFERRABLE INITIALLY DEFERRED
            );

            -- Erasure wins over a later copy of the same frozen source.
            CREATE TABLE legacy_suppressions (
                source_key char(64) PRIMARY KEY,
                reason text NOT NULL CHECK (reason IN ('policy', 'erased')),
                recorded_at timestamptz NOT NULL DEFAULT now()
            );

            CREATE OR REPLACE FUNCTION legacy_guard_origin() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF (to_jsonb(OLD) - ARRAY['series_id','observation_id','revision_id'])
                    IS DISTINCT FROM (to_jsonb(NEW) - ARRAY['series_id','observation_id','revision_id'])
                    OR (NEW.series_id IS NOT NULL AND NEW.series_id IS DISTINCT FROM OLD.series_id)
                    OR (NEW.observation_id IS NOT NULL AND NEW.observation_id IS DISTINCT FROM OLD.observation_id)
                    OR (NEW.revision_id IS NOT NULL AND NEW.revision_id IS DISTINCT FROM OLD.revision_id)
                THEN
                    RAISE EXCEPTION 'Immutable legacy origin' USING ERRCODE = '23514';
                END IF;
                IF (OLD.series_id IS NOT NULL AND NEW.series_id IS NULL)
                    OR (OLD.observation_id IS NOT NULL AND NEW.observation_id IS NULL)
                THEN
                    INSERT INTO legacy_suppressions (source_key, reason) VALUES (OLD.source_key, 'erased')
                    ON CONFLICT DO NOTHING;
                END IF;
                RETURN NEW;
            END $$;

            CREATE TRIGGER legacy_origin_guard BEFORE UPDATE ON legacy_origins
                FOR EACH ROW EXECUTE FUNCTION legacy_guard_origin();

            REVOKE ALL ON legacy_runs, legacy_checkpoints, legacy_origins, legacy_children,
                legacy_issues, legacy_suppressions FROM PUBLIC;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE legacy_issues, legacy_children, legacy_origins, legacy_checkpoints, legacy_runs, legacy_suppressions;
            DROP FUNCTION legacy_guard_origin();
            SQL);
    }
};
