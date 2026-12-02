<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // The reusable baseline: what a property contains, by room, so each inspection starts from it.
        Schema::create('property_inventory_items', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('area_room_id')->nullable()->constrained('areas_rooms')->nullOnDelete();
            $table->string('label', 80);
            $table->unsignedSmallInteger('expected_quantity')->default(1);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['property_id', 'area_room_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_inventory_items');
    }
};
