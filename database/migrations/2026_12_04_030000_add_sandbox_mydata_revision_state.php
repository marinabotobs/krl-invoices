<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('mydata_sandbox_uid', 40)->nullable();
            $table->timestamp('mydata_sandbox_cancelled_at')->nullable();
            $table->string('mydata_sandbox_replaced_by', 19)->nullable();
            $table->index(['accounting_client_id', 'mydata_sandbox_uid'], 'invoice_client_sandbox_uid_index');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex('invoice_client_sandbox_uid_index');
            $table->dropColumn(['mydata_sandbox_uid', 'mydata_sandbox_cancelled_at', 'mydata_sandbox_replaced_by']);
        });
    }
};
