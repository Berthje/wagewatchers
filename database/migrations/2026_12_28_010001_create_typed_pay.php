<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE employee_pay (
                revision_id uuid PRIMARY KEY,
                track text NOT NULL CHECK (track = 'employee'),
                period text CHECK (period IN ('month', 'year', 'hour', 'four_weeks', 'week')),
                gross numeric(14,2) CHECK (gross > 0 AND gross <> 'NaN'),
                weekly_hours numeric(5,2) NOT NULL CHECK (weekly_hours > 0 AND weekly_hours <= 168),
                full_time_hours numeric(5,2) NOT NULL CHECK (full_time_hours > 0 AND full_time_hours <= 168),
                package_complete boolean,
                CHECK (gross IS NULL OR period IS NOT NULL),
                FOREIGN KEY (revision_id, track) REFERENCES revisions (id, track) ON DELETE CASCADE
            );

            CREATE TABLE money_receipts (
                revision_id uuid PRIMARY KEY REFERENCES employee_pay ON DELETE CASCADE,
                basis text NOT NULL CHECK (basis IN ('salary_only', 'deposit', 'unknown')),
                amount numeric(14,2) CHECK (amount > 0 AND amount <> 'NaN'),
                net numeric(14,2) CHECK (net > 0 AND net <> 'NaN'),
                CHECK ((basis = 'unknown' AND net IS NULL)
                    OR (basis <> 'unknown' AND amount IS NOT NULL AND net IS NOT NULL AND net <= amount))
            );

            CREATE TABLE receipt_lines (
                revision_id uuid NOT NULL REFERENCES money_receipts ON DELETE CASCADE,
                component text NOT NULL CHECK (component IN ('included_expenses', 'included_mobility', 'included_other')),
                amount numeric(14,2) NOT NULL CHECK (amount >= 0 AND amount <> 'NaN'),
                PRIMARY KEY (revision_id, component)
            );

            CREATE TABLE business_pay (
                revision_id uuid PRIMARY KEY,
                track text NOT NULL CHECK (track IN ('freelance_sole_trader', 'freelance_company')),
                rate numeric(14,2) CHECK (rate > 0 AND rate <> 'NaN'),
                rate_unit text CHECK (rate_unit IN ('hour', 'day')),
                hours_per_day numeric(4,2) CHECK (hours_per_day > 0 AND hours_per_day <= 24),
                billable_days numeric(5,2) CHECK (billable_days BETWEEN 0 AND 366),
                turnover numeric(14,2) CHECK (turnover > 0 AND turnover <> 'NaN'),
                legal_form text,
                CHECK ((rate IS NULL) = (rate_unit IS NULL)),
                CHECK (turnover IS NOT NULL OR rate IS NOT NULL),
                FOREIGN KEY (revision_id, track) REFERENCES revisions (id, track) ON DELETE CASCADE
            );

            CREATE TABLE award_pay (
                revision_id uuid PRIMARY KEY,
                track text NOT NULL CHECK (track = 'stipend_fellowship'),
                award numeric(14,2) NOT NULL CHECK (award > 0 AND award <> 'NaN'),
                basis text NOT NULL CHECK (basis IN ('net', 'gross', 'paid')),
                FOREIGN KEY (revision_id, track) REFERENCES revisions (id, track) ON DELETE CASCADE
            );

            CREATE TABLE professional_pay (
                revision_id uuid PRIMARY KEY,
                track text NOT NULL CHECK (track = 'regulated_fee'),
                rate numeric(14,2) NOT NULL CHECK (rate > 0 AND rate <> 'NaN'),
                rate_unit text NOT NULL CHECK (rate_unit IN ('month', 'hour', 'case')),
                FOREIGN KEY (revision_id, track) REFERENCES revisions (id, track) ON DELETE CASCADE
            );

            CREATE TABLE student_pay (
                revision_id uuid PRIMARY KEY,
                track text NOT NULL CHECK (track = 'student'),
                rate numeric(14,2) NOT NULL CHECK (rate > 0 AND rate <> 'NaN'),
                basis text NOT NULL CHECK (basis IN ('gross', 'net')),
                FOREIGN KEY (revision_id, track) REFERENCES revisions (id, track) ON DELETE CASCADE
            );

            -- A revision and its detail rows are written in one transaction. Matching
            -- composite foreign keys preclude a second detail from a different track.
            CREATE OR REPLACE FUNCTION entry_check_pay() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                target uuid;
                kind text;
                payment record;
                deductions record;
            BEGIN
                IF TG_TABLE_NAME = 'revisions' THEN
                    target := NEW.id;
                ELSIF TG_OP = 'INSERT' THEN
                    target := NEW.revision_id;
                ELSE
                    target := OLD.revision_id;
                END IF;

                SELECT track INTO kind FROM revisions WHERE id = target;
                IF NOT FOUND THEN
                    RETURN NULL; -- an entire observation was erased
                END IF;

                IF NOT EXISTS (SELECT 1 FROM entry_profiles WHERE revision_id = target)
                    OR (kind IN ('freelance_company', 'freelance_sole_trader')
                        AND NOT EXISTS (SELECT 1 FROM business_pay WHERE revision_id = target))
                    OR (kind = 'stipend_fellowship' AND NOT EXISTS (SELECT 1 FROM award_pay WHERE revision_id = target))
                    OR (kind = 'regulated_fee' AND NOT EXISTS (SELECT 1 FROM professional_pay WHERE revision_id = target))
                    OR (kind = 'student' AND NOT EXISTS (SELECT 1 FROM student_pay WHERE revision_id = target))
                THEN
                    RAISE EXCEPTION 'Missing profile or pay detail' USING ERRCODE = '23514';
                END IF;

                IF kind = 'employee' THEN
                    SELECT p.gross, r.basis, r.amount, r.net INTO payment FROM employee_pay p
                        LEFT JOIN money_receipts r USING (revision_id) WHERE p.revision_id = target;
                    IF NOT FOUND OR (payment.gross IS NULL AND payment.net IS NULL) THEN
                        RAISE EXCEPTION 'Employee needs gross or ordinary net' USING ERRCODE = '23514';
                    END IF;

                    SELECT COUNT(*) AS items, COALESCE(SUM(amount), 0) AS total INTO deductions
                        FROM receipt_lines WHERE revision_id = target;
                    IF (payment.basis = 'deposit' AND deductions.items <> 3)
                        OR (payment.basis <> 'deposit' AND deductions.items <> 0)
                        OR (payment.net IS NOT NULL AND payment.amount - deductions.total <> payment.net)
                    THEN
                        RAISE EXCEPTION 'Unreconciled monthly receipt' USING ERRCODE = '23514';
                    END IF;
                END IF;
                RETURN NULL;
            END $$;

            CREATE CONSTRAINT TRIGGER entry_revision_complete AFTER INSERT OR UPDATE ON revisions
                DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION entry_check_pay();

            CREATE OR REPLACE FUNCTION entry_check_periods() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                target uuid := COALESCE(NEW.series_id, OLD.series_id);
            BEGIN
                IF EXISTS (
                    SELECT 1 FROM (
                        SELECT ends_before, lead(effective_month) OVER (ORDER BY effective_month) AS next_month
                        FROM observations WHERE series_id = target
                    ) AS timeline WHERE ends_before IS DISTINCT FROM next_month
                ) THEN
                    RAISE EXCEPTION 'Package intervals must meet at a month boundary' USING ERRCODE = '23514';
                END IF;
                RETURN NULL;
            END $$;

            CREATE CONSTRAINT TRIGGER entry_series_periods AFTER INSERT OR UPDATE OR DELETE ON observations
                DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION entry_check_periods();
            SQL);

        foreach (['entry_profiles', 'employee_pay', 'business_pay', 'award_pay', 'professional_pay', 'student_pay', 'money_receipts', 'receipt_lines'] as $table) {
            $events = in_array($table, ['money_receipts', 'receipt_lines'], true)
                ? 'INSERT OR UPDATE OR DELETE' : 'UPDATE OR DELETE';

            DB::statement("CREATE CONSTRAINT TRIGGER entry_detail_complete AFTER {$events} ON {$table}
                DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION entry_check_pay()");
        }
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER entry_series_periods ON observations;
            DROP TRIGGER entry_revision_complete ON revisions;
            DROP TRIGGER entry_detail_complete ON entry_profiles;
            DROP TABLE student_pay, professional_pay, award_pay, business_pay, receipt_lines, money_receipts, employee_pay;
            DROP FUNCTION entry_check_periods(), entry_check_pay();
            SQL);
    }
};
