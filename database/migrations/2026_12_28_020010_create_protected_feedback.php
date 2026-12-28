<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feedback_tickets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->char('locator', 24)->unique();
            $table->char('secret_digest', 64);
            $table->integer('digest_version');
            $table->enum('category', ['bug', 'idea', 'spam', 'abuse', 'privacy', 'calculation']);
            $table->enum('status', ['received', 'reviewing', 'resolved', 'closed']);
            $table->text('message_ciphertext');
            $table->text('reply_ciphertext')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('closed_at')->nullable()->index();
        });

        Schema::create('feedback_contacts', function (Blueprint $table) {
            $table->foreignUuid('ticket_id')->primary()->constrained('feedback_tickets')->cascadeOnDelete();
            $table->text('email_ciphertext');
            $table->timestampTz('consented_at');
            $table->timestampTz('expires_at')->index();
        });

        Schema::create('feedback_access_log', function (Blueprint $table) {
            $table->char('operator_digest', 64);
            $table->uuid('ticket_id')->nullable();
            $table->string('action', 24);
            $table->timestampTz('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_access_log');
        Schema::dropIfExists('feedback_contacts');
        Schema::dropIfExists('feedback_tickets');
    }
};
