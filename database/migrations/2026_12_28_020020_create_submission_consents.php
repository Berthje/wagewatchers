<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('submission_consents', function (Blueprint $table) {
            $table->foreignUuid('observation_id')->primary()->constrained('observations')->cascadeOnDelete();
            $table->string('notice_version', 24);
            $table->timestampTz('confirmed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submission_consents');
    }
};
