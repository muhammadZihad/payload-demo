<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('processing_accounts', function (Blueprint $table) {
            $table->id();
            $table->morphs('accountable');
            $table->string('provider', 50)->default('payload');
            $table->string('status')->default('not_started');
            $table->string('payload_account_id')->nullable();
            $table->string('onboarding_url')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->json('details')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('processing_accounts');
    }
};
