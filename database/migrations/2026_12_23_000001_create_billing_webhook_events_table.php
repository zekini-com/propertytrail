<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Billing webhooks already handled, so a replayed one is ignored (PTR-77). */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('billing_webhook_events', static function (Blueprint $table): void {
            $table->id();
            $table->string('event_id', 191)->unique();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_webhook_events');
    }
};
