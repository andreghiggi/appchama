<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cities', function (Blueprint $table) {
            // valor de cada parada no caminho (configuravel no painel)
            $table->decimal('stop_fee', 8, 2)->default(3.00)->after('min_fare');
            // progressive = "degrau/taximetro" (cada km pelo valor da faixa em que cai); flat = "parelho" (faixa da distancia total vale para todos os km)
            $table->string('fare_mode', 16)->default('progressive')->after('stop_fee');
        });

        Schema::table('rides', function (Blueprint $table) {
            $table->json('stops')->nullable()->after('destination_address');
            $table->unsignedTinyInteger('stops_count')->default(0)->after('stops');
            $table->decimal('stops_fee', 8, 2)->default(0)->after('stops_count');
        });

        Schema::create('terms_acceptances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 16);
            $table->string('terms_version', 32);
            $table->string('terms_hash', 64);
            $table->timestamp('step1_at');          // etapa 1: leu e marcou "li e concordo"
            $table->timestamp('step2_at');          // etapa 2: confirmou digitando o proprio nome
            $table->string('signed_name', 160);
            $table->string('ip', 64)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'role', 'terms_version']);
        });

        // Tabela de precos do Vai de 55 (regra do "degrau"): R$ 15,00 de arrancada ja incluem os 3 primeiros km;
        // do 3o ao 6o km R$ 1,20; do 6o ao 10o km R$ 2,20; depois do 10o km R$ 3,00. Sem cobranca por minuto.
        $tenantId = DB::table('tenants')->where('slug', 'vaide55')->value('id');
        if ($tenantId) {
            DB::table('cities')->where('tenant_id', $tenantId)->update([
                'base_fare' => 15.00,
                'price_per_km' => 0.00,
                'price_per_min' => 0.00,
                'min_fare' => 15.00,
                'stop_fee' => 3.00,
                'fare_mode' => 'progressive',
                'km_tiers' => json_encode([
                    ['from_km' => 3, 'price' => 1.20],
                    ['from_km' => 6, 'price' => 2.20],
                    ['from_km' => 10, 'price' => 3.00],
                ]),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('terms_acceptances');
        Schema::table('rides', function (Blueprint $table) {
            $table->dropColumn(['stops', 'stops_count', 'stops_fee']);
        });
        Schema::table('cities', function (Blueprint $table) {
            $table->dropColumn(['stop_fee', 'fare_mode']);
        });
    }
};
