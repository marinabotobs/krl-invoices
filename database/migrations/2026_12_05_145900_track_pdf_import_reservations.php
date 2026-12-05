<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_pdf_batch_imports', function (Blueprint $table) {
            $table->string('reservation_kind',12)->nullable();
            $table->unsignedBigInteger('reservation_id')->nullable();
            $table->string('working_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invoice_pdf_batch_imports', fn (Blueprint $table) => $table->dropColumn(['reservation_kind','reservation_id','working_path']));
    }
};
