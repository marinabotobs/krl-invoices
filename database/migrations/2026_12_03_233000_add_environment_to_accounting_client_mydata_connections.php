<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounting_client_mydata_connections', function (Blueprint $table) {
            $table->string('environment', 10)->default('sandbox');
            $table->unique(['accounting_client_id', 'environment'], 'client_mydata_environment_unique');
        });
        Schema::table('accounting_client_mydata_connections', function (Blueprint $table) {
            $table->dropUnique(['accounting_client_id']);
        });
    }

    public function down(): void
    {
        if (DB::table('accounting_client_mydata_connections')->where('environment', '!=', 'sandbox')->exists()) {
            throw new \RuntimeException('Remove or securely migrate non-sandbox myDATA connections before rollback.');
        }

        Schema::table('accounting_client_mydata_connections', function (Blueprint $table) {
            $table->unique('accounting_client_id');
        });
        Schema::table('accounting_client_mydata_connections', function (Blueprint $table) {
            $table->dropUnique('client_mydata_environment_unique');
            $table->dropColumn('environment');
        });
    }
};
