<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('mydata_sandbox_mark', 19)->nullable();
            $table->unique(['accounting_client_id', 'mydata_sandbox_mark'], 'invoice_client_sandbox_mark_unique');
        });
        Schema::table('invoice_line_items', function (Blueprint $table) {
            $table->unsignedInteger('mydata_line_number')->nullable();
            $table->decimal('mydata_line_vat', 15, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoice_line_items', fn (Blueprint $table) => $table->dropColumn(['mydata_line_number', 'mydata_line_vat']));
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique('invoice_client_sandbox_mark_unique');
            $table->dropColumn('mydata_sandbox_mark');
        });
    }
};
