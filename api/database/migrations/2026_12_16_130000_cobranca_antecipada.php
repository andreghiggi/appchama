<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->unsignedSmallInteger('prepay_km')->default(100);                 // acima disso paga antes (0 = desligado)
            $table->decimal('prepay_cancel_fee', 8, 2)->default(10);                 // taxa se cancelar com o motorista a caminho
        });

        Schema::table('rides', function (Blueprint $table): void {
            $table->boolean('prepaid')->default(false)->after('scheduled_for');      // corrida longa: paga antes de o motorista sair
            $table->timestamp('en_route_at')->nullable()->after('prepaid');          // "Estou a caminho"
            $table->decimal('refunded_amount', 10, 2)->nullable()->after('en_route_at');
        });
    }

    public function down(): void
    {
        Schema::table('rides', fn (Blueprint $t) => $t->dropColumn(['prepaid', 'en_route_at', 'refunded_amount']));
        Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn(['prepay_km', 'prepay_cancel_fee']));
    }
};
