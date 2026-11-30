<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // A possible concern the AI raised about one room. A suggestion for a person to approve, never a finding.
        Schema::create('ai_review_flags', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lease_id')->constrained()->cascadeOnDelete();
            $table->string('phase', 16);
            $table->foreignId('area_room_id')->nullable()->constrained('areas_rooms')->nullOnDelete();
            $table->string('concern', 500);
            $table->unsignedTinyInteger('confidence');
            // The photos the AI looked at, so a follow-up photo stays linked to its before.
            $table->json('source_evidence_link_ids');
            $table->string('provider', 32);
            $table->string('model', 64);
            $table->string('status', 16)->default('pending');
            $table->string('request_kind', 16)->nullable();
            $table->string('request_note', 300)->nullable();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();

            $table->index(['lease_id', 'phase', 'status']);
        });

        Schema::table('evidence_links', function (Blueprint $table): void {
            // Set on a photo the tenant sent in answer to a follow-up request.
            $table->foreignId('ai_review_flag_id')->nullable()->constrained('ai_review_flags')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('evidence_links', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('ai_review_flag_id');
        });

        Schema::dropIfExists('ai_review_flags');
    }
};
