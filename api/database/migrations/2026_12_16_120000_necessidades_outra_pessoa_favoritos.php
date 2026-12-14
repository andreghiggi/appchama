<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rides', function (Blueprint $table): void {
            $table->json('needs')->nullable()->after('origin_reference');          // bagagem, pet, cadeirinha, acessivel, ar
            $table->string('rider_name', 80)->nullable()->after('needs');           // corrida pedida para outra pessoa
            $table->string('rider_phone', 20)->nullable()->after('rider_name');
        });

        Schema::create('passenger_driver_prefs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('passenger_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('driver_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 10);                                              // favorite | blocked
            $table->timestamps();
            $table->unique(['passenger_id', 'driver_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('passenger_driver_prefs');
        Schema::table('rides', fn (Blueprint $t) => $t->dropColumn(['needs', 'rider_name', 'rider_phone']));
    }
};
