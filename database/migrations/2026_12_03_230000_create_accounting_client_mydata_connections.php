<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_client_mydata_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accounting_client_id')->unique()
                ->constrained(indexName: 'client_mydata_client_fk')->cascadeOnDelete();
            $table->string('recipient_vat', 9);
            $table->text('username');
            $table->text('subscription_key');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_client_mydata_connections');
    }
};
