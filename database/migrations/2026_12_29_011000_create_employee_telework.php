<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Keep sealed historical profiles byte-for-byte unchanged. No row
        // means no answer. Private schedules never populate this table.
        DB::statement(<<<'SQL'
            CREATE TABLE employee_telework (
                revision_id uuid PRIMARY KEY REFERENCES employee_pay ON DELETE CASCADE,
                telework_days numeric(3,2) NOT NULL CHECK (telework_days BETWEEN 0 AND 7)
            )
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE employee_telework');
    }
};
