<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Where staff have got to with fixing one acknowledged problem: assigned, resolved, verified.
        Schema::create('capture_issue_progress', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('capture_sign_off_id')->constrained()->cascadeOnDelete();
            $table->string('issue_key', 40);
            $table->string('status', 16);
            $table->text('note')->nullable();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('updated_at_step');
            $table->timestamps();

            $table->unique(['capture_sign_off_id', 'issue_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('capture_issue_progress');
    }
};
