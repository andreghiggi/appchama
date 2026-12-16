<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('driver_passenger_blocks', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('driver_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('passenger_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['driver_id', 'passenger_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_passenger_blocks');
    }
};
