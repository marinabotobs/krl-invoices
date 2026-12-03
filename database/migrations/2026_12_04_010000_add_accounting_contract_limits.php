<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedInteger('accounting_client_limit')->nullable();
        });
        Schema::table('companies', function (Blueprint $table) {
            $table->unsignedInteger('accounting_client_limit_override')->nullable();
            $table->unsignedInteger('accounting_invoice_limit_override')->nullable();
            $table->string('accounting_contract_reference', 160)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['accounting_client_limit_override', 'accounting_invoice_limit_override', 'accounting_contract_reference']);
        });
        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn('accounting_client_limit');
        });
    }
};
