<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider')->default('payload');
            $table->string('trigger');
            $table->string('triggered_object_id')->nullable();
            $table->string('triggered_object_type')->nullable();
            $table->string('triggered_value')->nullable();
            $table->string('checksum')->unique();
            $table->string('handling_status')->default('pending');
            $table->text('error_message')->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->json('payload');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
    }
};
