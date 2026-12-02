<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // What a tenant records beyond rooms: a meter reading, a count of keys, or one inventory item.
        Schema::create('capture_record_items', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lease_id')->constrained()->cascadeOnDelete();
            $table->string('phase', 16);
            $table->foreignId('capture_link_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 16);
            $table->string('item_key', 64);
            $table->string('label', 80);
            $table->string('reading', 40)->nullable();
            $table->unsignedSmallInteger('expected_quantity')->nullable();
            $table->unsignedSmallInteger('actual_quantity')->nullable();
            $table->string('condition', 32)->nullable();
            $table->text('note')->nullable();
            $table->string('recorded_by', 120);
            $table->timestamp('recorded_at');
            $table->timestamps();

            $table->unique(['lease_id', 'phase', 'kind', 'item_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('capture_record_items');
    }
};
