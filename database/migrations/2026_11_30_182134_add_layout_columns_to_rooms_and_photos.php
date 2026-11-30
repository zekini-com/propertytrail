<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('areas_rooms', function (Blueprint $table): void {
            // 0 is the ground floor, negative is below it. A tenant's answer, never measured.
            $table->smallInteger('floor_level')->nullable();
        });

        Schema::table('evidence_links', function (Blueprint $table): void {
            // Compass degrees (0 to 359) and tilt degrees (-90 to 90) from the phone, when the tenant allows it.
            $table->unsignedSmallInteger('capture_heading')->nullable();
            $table->smallInteger('capture_tilt')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('evidence_links', function (Blueprint $table): void {
            $table->dropColumn(['capture_heading', 'capture_tilt']);
        });

        Schema::table('areas_rooms', function (Blueprint $table): void {
            $table->dropColumn('floor_level');
        });
    }
};
