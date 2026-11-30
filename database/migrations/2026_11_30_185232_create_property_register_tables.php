<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Ties a record in Fleet Accounting's property register to ours. Keyed on (company, type, id), never on a name.
        Schema::create('register_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('company_id');
            $table->string('record_type', 16);
            $table->unsignedBigInteger('record_id');
            // The site, unit (property) or lease it points at, by record_type. Not a foreign key: it spans three tables.
            $table->unsignedBigInteger('local_id')->nullable();
            // `import` records were made by the import and follow it; `manual` ones were entered by hand and are only linked.
            $table->string('origin', 8);
            $table->timestamp('gone_at')->nullable();
            $table->timestamps();

            $table->unique(['organisation_id', 'company_id', 'record_type', 'record_id']);
            $table->index(['record_type', 'local_id']);
        });

        // Contact details the owner approved for tenants on a current or upcoming lease only.
        Schema::create('register_tenants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('record_id');
            $table->string('name');
            $table->text('email')->nullable();
            $table->text('phone')->nullable();
            $table->timestamp('gone_at')->nullable();
            $table->timestamps();

            $table->unique(['organisation_id', 'company_id', 'record_id']);
        });

        Schema::table('leases', function (Blueprint $table): void {
            $table->foreignId('register_tenant_id')->nullable()->constrained('register_tenants')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('leases', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('register_tenant_id');
        });

        Schema::dropIfExists('register_tenants');
        Schema::dropIfExists('register_links');
    }
};
