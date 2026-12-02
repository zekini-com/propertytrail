<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Append-only history of each reported problem: reported, answered, repaired, resolved.
        // issue_key is null for an event on the record as a whole, such as staff acknowledging the tenant's comment.
        Schema::create('capture_issue_events', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('capture_sign_off_id')->constrained()->cascadeOnDelete();
            $table->string('issue_key', 40)->nullable();
            $table->string('event', 40);
            $table->string('actor', 8);
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->nullable();

            $table->index(['capture_sign_off_id', 'issue_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('capture_issue_events');
    }
};
