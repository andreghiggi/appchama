<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('improvement_suggestions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->string('target', 24)->default('all');        // passenger, driver, admin, all
            $table->string('requested_by', 120)->nullable();      // quem pediu
            $table->string('priority', 16)->default('medium');    // low, medium, high
            $table->string('status', 24)->default('new');         // new, analyzing, approved, in_progress, delivered, discarded
            $table->text('internal_notes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('improvement_suggestions');
    }
};
