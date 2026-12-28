<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE publication_pages (
                snapshot_id uuid NOT NULL REFERENCES publication_snapshots ON DELETE CASCADE,
                part text NOT NULL,
                payload json NOT NULL CHECK (json_typeof(payload) = 'object'),
                PRIMARY KEY (snapshot_id, part)
            );
            REVOKE ALL ON publication_pages FROM PUBLIC;
            SQL);
    }

    public function down(): void
    {
        // A manifest without its pages must never be readable.
        DB::unprepared(<<<'SQL'
            UPDATE publication_state SET active_id = NULL, epoch = epoch + 1;
            DELETE FROM publication_snapshots;
            DROP TABLE publication_pages;
            SQL);
    }
};
