<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE publication_batches (
                id uuid PRIMARY KEY,
                source text NOT NULL CHECK (source IN ('website', 'demo')),
                policy text NOT NULL,
                as_of timestamptz NOT NULL,
                created_at timestamptz NOT NULL DEFAULT now()
            );

            CREATE TABLE publication_snapshots (
                id uuid PRIMARY KEY REFERENCES publication_batches,
                projection jsonb NOT NULL CHECK (jsonb_typeof(projection) = 'object')
            );

            CREATE TABLE publication_state (
                id smallint PRIMARY KEY CHECK (id = 1),
                epoch bigint NOT NULL DEFAULT 0,
                active_id uuid REFERENCES publication_snapshots,
                last_id uuid REFERENCES publication_batches
            );
            INSERT INTO publication_state (id) VALUES (1);

            -- Only approved country and track editions acquire a permanent cutoff.
            CREATE TABLE publication_editions (
                country char(2) NOT NULL,
                track text NOT NULL,
                edition smallint NOT NULL CHECK (edition BETWEEN 1000 AND 9999),
                first_batch uuid NOT NULL REFERENCES publication_batches,
                PRIMARY KEY (country, track, edition)
            );

            -- Restricted publisher inputs. Current references disappear with the
            -- corresponding fact on correction or erasure.
            CREATE TABLE publication_scores (
                observation_id uuid NOT NULL,
                revision_id uuid NOT NULL REFERENCES revisions ON DELETE CASCADE,
                metric text NOT NULL,
                edition smallint NOT NULL CHECK (edition = 0 OR edition BETWEEN 1000 AND 9999),
                reference_id uuid NOT NULL REFERENCES publication_batches,
                basis text NOT NULL,
                method text NOT NULL CHECK (method IN ('mad', 'iqr', 'insufficient', 'degenerate', 'nonpositive')),
                peer_level text,
                peers integer NOT NULL CHECK (peers >= 0),
                log_median double precision,
                log_spread double precision,
                modified_z double precision,
                lower_fence double precision,
                upper_fence double precision,
                outside boolean NOT NULL,
                PRIMARY KEY (observation_id, metric, edition),
                FOREIGN KEY (observation_id, metric)
                    REFERENCES metric_facts (observation_id, metric) ON DELETE CASCADE
            );
            CREATE INDEX publication_scores_revision ON publication_scores (revision_id);

            CREATE TABLE publication_classes (
                id bigint PRIMARY KEY CHECK (id > 0),
                size integer NOT NULL CHECK (size >= 10)
            );
            CREATE TABLE publication_members (
                series_id uuid PRIMARY KEY REFERENCES entry_series ON DELETE CASCADE,
                group_id bigint NOT NULL REFERENCES publication_classes,
                versions jsonb NOT NULL CHECK (jsonb_typeof(versions) = 'object')
            );
            CREATE INDEX publication_members_class ON publication_members (group_id);

            REVOKE ALL ON publication_scores, publication_classes, publication_members,
                publication_editions, publication_snapshots, publication_state, publication_batches FROM PUBLIC;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE publication_members, publication_classes, publication_scores, publication_editions,
                publication_state, publication_snapshots, publication_batches;
            SQL);
    }
};
