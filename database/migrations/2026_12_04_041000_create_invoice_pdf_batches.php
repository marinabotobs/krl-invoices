<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_pdf_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('accounting_client_id')->constrained()->cascadeOnDelete();
            $table->string('state', 18);
            $table->unsignedSmallInteger('pages')->nullable();
            $table->unsignedSmallInteger('processed_pages')->default(0);
            $table->json('ranges')->nullable();
            $table->json('review_pages')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_pdf_batches');
    }
};
