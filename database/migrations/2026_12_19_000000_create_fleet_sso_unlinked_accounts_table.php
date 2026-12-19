<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('fleet_sso_unlinked_accounts', static function (Blueprint $table): void {
            $table->string('user_id')->primary();
            $table->string('email')->index();
            $table->dateTime('first_seen_at');
            $table->dateTime('seen_at')->index();
            $table->dateTime('warned_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fleet_sso_unlinked_accounts');
    }
};
