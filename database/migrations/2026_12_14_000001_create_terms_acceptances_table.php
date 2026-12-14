<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Terms acceptance (standards docs/legal-terms.md §5): append-only rows are the record, and the two user
 * columns are the current pointer zekini/auth writes in the same transaction. zekini/auth ships the same
 * table, so this only creates it where it is missing and never owns (or drops) it. No backfill (§8).
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('terms_acceptances')) {
            return;
        }

        Schema::create('terms_acceptances', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('terms_version');
            $table->string('source');
            $table->timestamp('accepted_at');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // zekini/auth's own migration owns the table; rolling this back leaves it in place.
    }
};
