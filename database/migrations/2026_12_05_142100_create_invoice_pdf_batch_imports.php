<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_pdf_batch_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('batch_id')->constrained('invoice_pdf_batches')->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('part');
            $table->boolean('known_invoice')->default(false);
            $table->string('state', 16);
            $table->string('reason', 30)->nullable();
            $table->timestamps();
            $table->unique(['batch_id', 'part']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_pdf_batch_imports');
    }
};
