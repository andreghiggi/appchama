<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cities', function (Blueprint $table): void {
            // ate quantos km do embarque um motorista e chamado (vazio = sem limite)
            $table->decimal('offer_max_km', 5, 1)->nullable()->default(5);
            // area da cidade: o motorista precisa estar a ate X km do ponto de partida dela (vazio = sem area)
            $table->decimal('zone_radius_km', 5, 1)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cities', function (Blueprint $table): void {
            $table->dropColumn(['offer_max_km', 'zone_radius_km']);
        });
    }
};
