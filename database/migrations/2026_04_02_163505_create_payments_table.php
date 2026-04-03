<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->morphs('paymentable');
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_method_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind');
            $table->string('status')->default('pending');
            $table->string('payment_channel')->nullable();
            $table->string('external_id')->nullable();
            $table->decimal('gross_amount', 10, 2);
            $table->decimal('platform_fee_amount', 10, 2)->default(1);
            $table->decimal('payload_fee_amount', 10, 2)->default(0);
            $table->decimal('net_amount_to_receiver', 10, 2)->default(0);
            $table->json('metadata')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
