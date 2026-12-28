<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            -- The operating role cannot grant its own admission. The run is
            -- pinned to a reconciled manifest and its original current revision.
            CREATE TABLE publication_admissions (
                run_id char(64) PRIMARY KEY REFERENCES legacy_runs(id),
                accepted_at timestamptz NOT NULL DEFAULT now()
            );
            REVOKE ALL ON publication_admissions FROM PUBLIC;

            CREATE VIEW publication_inputs AS
              SELECT id, series_id, current_revision_id, submitted_at, is_initial, source
              FROM observations
              WHERE source IN ('website', 'demo')
              UNION ALL
              SELECT o.id, o.series_id, o.current_revision_id, o.submitted_at, o.is_initial, 'website'::text
              FROM publication_admissions a
              JOIN legacy_runs b ON b.id = a.run_id AND b.status = 'complete' AND b.completed_at IS NOT NULL
              JOIN legacy_origins l ON l.run_id = b.id
              JOIN observations o ON o.id = l.observation_id AND o.series_id = l.series_id
                   AND o.current_revision_id = l.revision_id AND o.source = 'legacy'
              JOIN employee_pay e ON e.revision_id = o.current_revision_id
              WHERE l.disposition = 'imported' AND l.manual_state = 'manual' AND l.review_state = 'APPROVED'
                AND l.classification IN ('structured', 'inferred', 'verified')
                AND l.month_evidence IN ('verified', 'submitted_proxy')
                AND e.period = 'month' AND e.gross > 0 AND e.weekly_hours > 0
                AND EXISTS (
                    SELECT 1 FROM legacy_issues i
                    WHERE i.run_id = l.run_id AND i.batch = l.batch AND i.source_key = l.source_key
                      AND i.source_table = 'SalaryEntry' AND i.disposition = 'imported'
                      AND i.field = 'workerType' AND i.reason = 'payroll_context_reviewed' AND i.severity = 'review'
                )
                AND NOT EXISTS (SELECT 1 FROM legacy_suppressions s WHERE s.source_key = l.source_key)
                AND NOT EXISTS (
                    SELECT 1 FROM legacy_issues i WHERE i.run_id = l.run_id
                    AND i.source_key = l.source_key AND i.severity = 'blocking'
                );
            REVOKE ALL ON publication_inputs FROM PUBLIC;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP VIEW publication_inputs; DROP TABLE publication_admissions;');
    }
};
