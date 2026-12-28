<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE employee_pay
                ALTER COLUMN full_time_hours DROP NOT NULL,
                ADD CONSTRAINT employee_pay_norm_terms CHECK (
                    full_time_hours IS NOT NULL OR (period IS NOT DISTINCT FROM 'month' AND gross IS NOT NULL)
                );

            ALTER TABLE metric_facts
                DROP CONSTRAINT metric_facts_role_check,
                DROP CONSTRAINT metric_facts_check,
                ADD CONSTRAINT metric_facts_role_check CHECK (
                    role <> 'other' OR (source = 'legacy' AND track = 'employee' AND family = 'other')
                ),
                ADD CONSTRAINT metric_facts_check CHECK (
                    (track <> 'employee' AND hours_band IS NULL)
                    OR (track = 'employee' AND (
                        (hours_band IS NOT NULL AND hours_band IN ('part_time', 'full_time'))
                        OR (source = 'legacy' AND hours_band IS NULL AND metric <> 'gross_fte_month')
                    ))
                );

            -- The import writes the origin and its reviewed issues at the end of
            -- the same transaction. Source = legacy on its own grants no exception.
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
                      AND l.classification IN ('structured', 'verified')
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

            CREATE CONSTRAINT TRIGGER entry_legacy_missing_norm AFTER INSERT ON employee_pay
                DEFERRABLE INITIALLY DEFERRED FOR EACH ROW WHEN (NEW.full_time_hours IS NULL)
                EXECUTE FUNCTION entry_check_legacy_payroll();
            CREATE CONSTRAINT TRIGGER entry_legacy_pay_update AFTER UPDATE ON employee_pay
                DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION entry_check_legacy_payroll();
            CREATE CONSTRAINT TRIGGER entry_legacy_dimensions AFTER INSERT OR UPDATE ON metric_facts
                DEFERRABLE INITIALLY DEFERRED FOR EACH ROW WHEN (NEW.source = 'legacy' AND NEW.track = 'employee')
                EXECUTE FUNCTION entry_check_legacy_payroll();
            CREATE CONSTRAINT TRIGGER entry_fte_needs_norm AFTER INSERT OR UPDATE ON derived_amounts
                DEFERRABLE INITIALLY DEFERRED FOR EACH ROW WHEN (NEW.metric = 'gross_fte_month')
                EXECUTE FUNCTION entry_check_legacy_payroll();
            SQL);
    }

    public function down(): void
    {
        // Restoring NOT NULL and the original fact constraints deliberately
        // fails atomically if a reviewed partial generation still exists.
        DB::unprepared(<<<'SQL'
            ALTER TABLE employee_pay
                ALTER COLUMN full_time_hours SET NOT NULL,
                DROP CONSTRAINT employee_pay_norm_terms;
            ALTER TABLE metric_facts
                DROP CONSTRAINT metric_facts_role_check,
                DROP CONSTRAINT metric_facts_check,
                ADD CONSTRAINT metric_facts_role_check CHECK (role <> 'other'),
                ADD CONSTRAINT metric_facts_check CHECK (
                    (track = 'employee' AND hours_band IS NOT NULL AND hours_band IN ('part_time', 'full_time'))
                    OR (track <> 'employee' AND hours_band IS NULL)
                );
            DROP TRIGGER entry_legacy_missing_norm ON employee_pay;
            DROP TRIGGER entry_legacy_pay_update ON employee_pay;
            DROP TRIGGER entry_legacy_dimensions ON metric_facts;
            DROP TRIGGER entry_fte_needs_norm ON derived_amounts;
            DROP FUNCTION entry_check_legacy_payroll();
            SQL);
    }
};
