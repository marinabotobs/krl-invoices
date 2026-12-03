<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paid_registration_checkouts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('email_fingerprint', 64)->nullable()->unique();
            $table->unsignedBigInteger('plan_id');
            $table->string('stripe_price_id');
            $table->unsignedBigInteger('unit_amount');
            $table->string('currency', 3);
            $table->string('locale', 12);
            $table->text('success_url');
            $table->text('cancel_url');
            $table->string('stripe_customer_id')->nullable()->unique();
            $table->string('stripe_checkout_id')->nullable()->unique();
            $table->boolean('stripe_livemode')->nullable();
            $table->foreignId('completed_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paid_registration_checkouts');
    }
};
