<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->string('workspace_type', 20)->default('business'));
        Schema::create('accounting_clients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 180);
            $table->string('vat_number', 9)->nullable();
            $table->timestamps();
            $table->index(['company_id', 'name']);
            $table->unique(['company_id', 'vat_number']);
        });
        Schema::table('invoices', fn (Blueprint $table) => $table->foreignId('accounting_client_id')->nullable()->constrained()->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $table) => $table->dropConstrainedForeignId('accounting_client_id'));
        Schema::dropIfExists('accounting_clients');
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('workspace_type'));
    }
};
