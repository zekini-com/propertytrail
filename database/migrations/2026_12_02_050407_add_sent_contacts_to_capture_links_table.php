<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('capture_links', function (Blueprint $table) {
            $table->text('sent_email')->nullable();
            $table->text('sent_phone')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('capture_links', function (Blueprint $table) {
            $table->dropColumn(['sent_email', 'sent_phone']);
        });
    }
};
