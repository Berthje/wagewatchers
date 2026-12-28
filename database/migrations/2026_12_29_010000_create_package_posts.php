<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            -- Deliberately empty at launch. Only future, initial website
            -- submissions can enrol a history. Enrolment never publishes it.
            CREATE TABLE package_post_eligibility (
                series_id uuid PRIMARY KEY REFERENCES entry_series ON DELETE CASCADE,
                generation bigint NOT NULL DEFAULT 0 CHECK (generation >= 0)
            );

            -- A post is a revocable consent for one specific projection of
            -- one revision. Its search index contains only approved public categories.
            CREATE TABLE package_posts (
                series_id uuid PRIMARY KEY REFERENCES package_post_eligibility ON DELETE CASCADE,
                slug text NOT NULL UNIQUE CHECK (slug ~ '^[0-9a-f]{32}$'),
                observation_id uuid NOT NULL REFERENCES submission_consents ON DELETE CASCADE,
                revision_id uuid NOT NULL REFERENCES revisions ON DELETE CASCADE,
                effective_month date NOT NULL,
                source text NOT NULL DEFAULT 'website' CHECK (source = 'website'),
                notice_version text NOT NULL,
                projection_digest text NOT NULL CHECK (projection_digest ~ '^[0-9a-f]{64}$'),
                consented_at timestamptz NOT NULL,
                facets jsonb NOT NULL CHECK (jsonb_typeof(facets) = 'object'),
                FOREIGN KEY (observation_id, series_id, revision_id, effective_month, source)
                    REFERENCES observations (id, series_id, current_revision_id, effective_month, source)
                    ON DELETE CASCADE
            );

            CREATE INDEX package_post_facets_idx ON package_posts USING gin (facets jsonb_path_ops);

            -- Covers corrections, appends, date changes, deletion of a
            -- different period and restoration of a previous latest period.
            CREATE OR REPLACE FUNCTION invalidate_package_post() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                history uuid;
            BEGIN
                IF TG_OP = 'INSERT' AND NEW.is_initial AND NEW.source = 'website' THEN
                    INSERT INTO package_post_eligibility (series_id) VALUES (NEW.series_id);
                    RETURN NEW;
                END IF;
                history := CASE WHEN TG_OP = 'INSERT' THEN NEW.series_id ELSE OLD.series_id END;
                -- A whole-series cascade already removes both dependent
                -- rows. Updating one after the parent vanished violates its FK.
                IF TG_OP = 'DELETE' AND NOT EXISTS (SELECT 1 FROM entry_series WHERE id = history) THEN
                    RETURN OLD;
                END IF;
                DELETE FROM package_posts WHERE series_id = history;
                UPDATE package_post_eligibility SET generation = generation + 1 WHERE series_id = history;
                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER package_post_timeline BEFORE INSERT OR UPDATE OR DELETE ON observations
                FOR EACH ROW EXECUTE FUNCTION invalidate_package_post();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER package_post_timeline ON observations;
            DROP FUNCTION invalidate_package_post();
            DROP TABLE package_posts, package_post_eligibility;
            SQL);
    }
};
