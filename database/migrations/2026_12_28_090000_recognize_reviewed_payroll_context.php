<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->install(<<<'SQL'
            l.classification IN ('structured', 'verified')
            OR (
                l.classification = 'inferred'
                AND EXISTS (
                    SELECT 1 FROM legacy_issues i
                    WHERE i.run_id = l.run_id AND i.batch = l.batch AND i.source_key = l.source_key
                      AND i.source_table = 'SalaryEntry' AND i.disposition = 'imported' AND i.severity = 'review'
                      AND i.field = 'workerType' AND i.reason = 'payroll_context_reviewed'
                )
                AND NOT EXISTS (
                    SELECT 1 FROM derived_amounts d WHERE d.revision_id = target
                    AND d.metric IN ('annual_revenue', 'day_rate', 'hour_rate')
                )
                AND NOT EXISTS (
                    SELECT 1 FROM entry_breakdowns b WHERE b.revision_id = target AND b.revenue_scenario IS NOT NULL
                )
            )
            SQL);
    }

    public function down(): void
    {
        $this->install("l.classification IN ('structured', 'verified')");
    }

    /**
     * Both directions supply a literal eligibility predicate. Replace the
     * definition in place so the existing deferred triggers remain attached.
     * The employee_pay composite FK excludes a parallel business pay detail.
     */
    private function install(string $classification): void
    {
        DB::unprepared(<<<SQL
            CREATE OR REPLACE FUNCTION entry_check_legacy_payroll() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                target uuid := NEW.revision_id;
                pay record;
                missing_norm boolean;
                missing_role boolean;
            BEGIN
                SELECT e.full_time_hours, e.weekly_hours, e.period, e.gross,
                       o.source, o.id AS observation_id, o.series_id, r.revision, p.role, p.family
                  INTO pay
                  FROM employee_pay e
                  JOIN revisions r ON r.id = e.revision_id
                  JOIN observations o ON o.id = r.observation_id
                  JOIN entry_profiles p ON p.revision_id = r.id
                 WHERE e.revision_id = target;
                IF NOT FOUND THEN
                    RETURN NULL; -- revision erased within the transaction
                END IF;

                missing_norm := pay.full_time_hours IS NULL;
                IF NOT missing_norm AND pay.source <> 'legacy' THEN
                    RETURN NULL;
                END IF;
                IF EXISTS (
                    SELECT 1 FROM metric_facts f WHERE f.revision_id = target
                    AND (f.role <> pay.role OR f.family <> pay.family
                        OR f.hours_band IS DISTINCT FROM CASE
                            WHEN missing_norm THEN NULL
                            WHEN pay.weekly_hours < pay.full_time_hours THEN 'part_time'
                            ELSE 'full_time' END)
                ) THEN
                    RAISE EXCEPTION 'Invalid legacy payroll dimensions' USING ERRCODE = '23514';
                END IF;
                missing_role := pay.role = 'other' AND EXISTS (
                    SELECT 1 FROM metric_facts WHERE revision_id = target
                );
                IF NOT missing_norm AND NOT missing_role THEN
                    RETURN NULL;
                END IF;

                IF pay.source <> 'legacy' OR pay.revision <> 1
                    OR pay.period IS DISTINCT FROM 'month' OR pay.gross IS NULL
                    OR EXISTS (SELECT 1 FROM entry_private_details WHERE revision_id = target)
                    OR (missing_norm AND EXISTS (
                        SELECT 1 FROM derived_amounts WHERE revision_id = target AND metric = 'gross_fte_month'
                    ))
                THEN
                    RAISE EXCEPTION 'Invalid partial legacy payroll' USING ERRCODE = '23514';
                END IF;

                IF NOT EXISTS (
                    SELECT 1 FROM legacy_origins l
                    WHERE l.revision_id = target AND l.observation_id = pay.observation_id AND l.series_id = pay.series_id
                      AND l.disposition = 'imported' AND l.manual_state = 'manual' AND l.review_state = 'APPROVED'
                      AND ({$classification})
                      AND (NOT missing_norm OR EXISTS (
                          SELECT 1 FROM legacy_issues i
                          WHERE i.run_id = l.run_id AND i.batch = l.batch AND i.source_key = l.source_key
                            AND i.source_table = 'SalaryEntry' AND i.disposition = 'imported' AND i.severity = 'review'
                            AND i.field = 'officialHours' AND i.reason = 'full_time_norm_unknown'
                      ))
                      AND (NOT missing_role OR EXISTS (
                          SELECT 1 FROM legacy_issues i
                          WHERE i.run_id = l.run_id AND i.batch = l.batch AND i.source_key = l.source_key
                            AND i.source_table = 'SalaryEntry' AND i.disposition = 'imported' AND i.severity = 'review'
                            AND i.field = 'jobTitle' AND i.reason = 'role_unmatched'
                      ))
                ) THEN
                    RAISE EXCEPTION 'Missing partial payroll provenance' USING ERRCODE = '23514';
                END IF;
                RETURN NULL;
            END $$;
            SQL);
    }
};
