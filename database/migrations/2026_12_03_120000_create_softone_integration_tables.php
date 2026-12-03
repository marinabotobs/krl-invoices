<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('softone_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('options')->nullable();
            $table->text('credentials')->nullable();
            $table->boolean('enabled')->default(false);
            $table->string('verified_endpoint', 64)->nullable();
            $table->uuid('revision');
            $table->timestamps();
        });
        Schema::create('softone_transmissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('fingerprint', 64);
            $table->string('status', 20);
            $table->boolean('simulated');
            $table->string('remote_id', 80)->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'simulated', 'fingerprint'], 'softone_company_document_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('softone_transmissions');
        Schema::dropIfExists('softone_connections');
    }
};
