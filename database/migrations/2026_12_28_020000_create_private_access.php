<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recovery_keys', function (Blueprint $table) {
            $table->char('locator', 24)->primary();
            $table->foreignUuid('series_id')->constrained('entry_series')->cascadeOnDelete();
            $table->char('secret_digest', 64);
            $table->integer('digest_version');
            $table->integer('generation');
            $table->timestampTz('created_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->unique(['series_id', 'generation']);
        });
        DB::statement('CREATE UNIQUE INDEX recovery_keys_live ON recovery_keys (series_id) WHERE revoked_at IS NULL');

        Schema::create('entry_grants', function (Blueprint $table) {
            $table->char('digest', 64)->primary();
            $table->foreignUuid('series_id')->index()->constrained('entry_series')->cascadeOnDelete();
            $table->enum('mode', ['owner', 'temporary']);
            $table->timestampTz('fresh_until')->nullable();
            $table->timestampTz('last_used_at')->index();
            $table->timestampTz('expires_at')->index();
        });

        Schema::create('remembered_devices', function (Blueprint $table) {
            $table->char('digest', 64)->primary();
            $table->foreignUuid('series_id')->index()->constrained('entry_series')->cascadeOnDelete();
            $table->timestampTz('expires_at')->index();
        });

        Schema::create('device_pairings', function (Blueprint $table) {
            $table->char('code_digest', 64)->primary();
            $table->char('poll_digest', 64)->unique();
            $table->char('phrase_digest', 64);
            $table->foreignUuid('series_id')->nullable()->index()->constrained('entry_series')->cascadeOnDelete();
            $table->char('approver_digest', 64)->nullable();
            $table->enum('mode', ['owner', 'temporary'])->nullable();
            $table->integer('attempts')->default(0);
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('expires_at')->index();
        });

        Schema::create('submission_receipts', function (Blueprint $table) {
            $table->char('digest', 64)->primary();
            $table->char('scope_digest', 64)->nullable();
            $table->char('payload_digest', 64)->nullable();
            // The UUID digest survives deletion briefly to prevent a delayed retry from recreating erased data.
            $table->foreignUuid('series_id')->nullable()->index()->constrained('entry_series')->nullOnDelete();
            $table->foreignUuid('observation_id')->nullable()->index()->constrained('observations')->nullOnDelete();
            $table->timestampTz('acknowledged_at')->nullable();
            $table->timestampTz('created_at')->index();
        });

        Schema::create('warning_confirmations', function (Blueprint $table) {
            $table->foreignUuid('revision_id')->primary()->constrained('revisions')->cascadeOnDelete();
            $table->char('input_digest', 64);
            $table->jsonb('codes');
            $table->timestampTz('confirmed_at');
        });

        Schema::create('private_drafts', function (Blueprint $table) {
            $table->char('digest', 64)->primary();
            $table->text('ciphertext');
            $table->timestampTz('expires_at')->index();
        });

        Schema::create('deletion_ledger', function (Blueprint $table) {
            $table->uuid('series_id')->index();
            $table->uuid('observation_id')->nullable();
            $table->timestampTz('erased_at')->index();
        });
    }

    public function down(): void
    {
        foreach ([
            'deletion_ledger', 'private_drafts', 'warning_confirmations', 'submission_receipts',
            'device_pairings', 'remembered_devices', 'entry_grants', 'recovery_keys',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
