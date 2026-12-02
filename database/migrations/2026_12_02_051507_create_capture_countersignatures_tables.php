<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // The landlord's answer to one problem the tenant reported in a signed record.
        Schema::create('capture_issue_responses', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('capture_sign_off_id')->constrained()->cascadeOnDelete();
            $table->string('issue_key', 40);
            $table->string('response', 16);
            $table->text('note')->nullable();
            $table->foreignId('responded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('responded_at');
            $table->timestamps();

            $table->unique(['capture_sign_off_id', 'issue_key']);
        });

        // The landlord's side of the joint inspection: bound to the tenant's hash and to every response.
        Schema::create('capture_countersignatures', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('capture_sign_off_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('signer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('signer_name', 120);
            $table->longText('signature_image');
            $table->string('content_hash', 64);
            $table->string('responses_hash', 64);
            $table->timestamp('signed_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('capture_countersignatures');
        Schema::dropIfExists('capture_issue_responses');
    }
};
