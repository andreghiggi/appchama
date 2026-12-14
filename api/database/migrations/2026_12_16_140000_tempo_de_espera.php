<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cities', function (Blueprint $table): void {
            $table->boolean('wait_rule_enabled')->default(false);          // regra desligada ate os socios confirmarem os valores
            $table->unsignedTinyInteger('wait_free_min')->default(3);      // tolerancia sem cobrar
            $table->decimal('wait_fee_per_min', 6, 2)->default(0.50);      // por minuto depois da tolerancia
            $table->unsignedTinyInteger('wait_max_min')->default(20);      // teto de minutos cobrados
        });

        Schema::table('rides', function (Blueprint $table): void {
            $table->timestamp('arrived_at')->nullable();                   // quando o motorista tocou em "Cheguei"
            $table->decimal('wait_fee', 8, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('rides', fn (Blueprint $t) => $t->dropColumn(['arrived_at', 'wait_fee']));
        Schema::table('cities', fn (Blueprint $t) => $t->dropColumn(['wait_rule_enabled', 'wait_free_min', 'wait_fee_per_min', 'wait_max_min']));
    }
};
