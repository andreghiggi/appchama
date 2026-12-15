<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drivers', function (Blueprint $table) {
            $table->json('accepts_needs')->nullable(); // o que o motorista atende: bagagem, pet, cadeirinha, acessivel, ar
        });
        Schema::table('rides', function (Blueprint $table) {
            $table->timestamp('reminded_at')->nullable();       // lembrete da corrida agendada enviado
            $table->timestamp('rider_notified_at')->nullable(); // link enviado a quem vai viajar (corrida para outra pessoa)
        });
    }

    public function down(): void
    {
        Schema::table('rides', fn (Blueprint $t) => $t->dropColumn(['reminded_at', 'rider_notified_at']));
        Schema::table('drivers', fn (Blueprint $t) => $t->dropColumn('accepts_needs'));
    }
};
