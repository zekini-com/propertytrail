<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('evidence_links', function (Blueprint $table): void {
            // Set on a photo that was kept from the AI review, so a person looks at it instead.
            $table->timestamp('ai_review_held_at')->nullable();
            $table->string('ai_review_held_reason', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('evidence_links', function (Blueprint $table): void {
            $table->dropColumn(['ai_review_held_at', 'ai_review_held_reason']);
        });
    }
};
