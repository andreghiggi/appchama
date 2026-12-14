<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            // parte do Wanderley, em % do valor da corrida (o restante da comissao e dos socios)
            $table->decimal('fee_primary_pct', 5, 2)->default(7)->after('platform_commission_pct');
            $table->decimal('withdraw_min_amount', 8, 2)->default(20)->after('fee_primary_pct');
            $table->unsignedTinyInteger('withdraw_free_per_week')->default(1)->after('withdraw_min_amount');
            $table->decimal('withdraw_extra_fee', 8, 2)->default(2)->after('withdraw_free_per_week');
        });

        Schema::table('rides', function (Blueprint $table): void {
            $table->string('pay_preference', 24)->nullable()->after('payment_method');   // app | direct_pix | direct_cash | direct_card_machine
            $table->string('direct_method', 20)->nullable()->after('pay_preference');    // pix | cash | card_machine (como foi pago direto)
            $table->decimal('cash_change_for', 10, 2)->nullable()->after('direct_method'); // troco para quanto
        });

        Schema::table('drivers', function (Blueprint $table): void {
            $table->boolean('has_card_machine')->default(false)->after('payout_pix_key_type');
        });

        Schema::table('driver_withdrawals', function (Blueprint $table): void {
            $table->decimal('fee', 8, 2)->default(0)->after('amount');
        });

        Schema::create('ride_fee_splits', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('ride_id')->unique()->constrained('rides')->cascadeOnDelete();
            $table->string('method', 20);                       // pix | credit_card | direct_driver
            $table->decimal('gross', 10, 2);                    // valor da corrida
            $table->decimal('fee_total', 10, 2);                // comissao (15%)
            $table->decimal('asaas_fee', 10, 2)->default(0);    // tarifa do Asaas (so pagamento no app)
            $table->decimal('primary_amount', 10, 2);           // parte do Wanderley
            $table->decimal('partners_amount', 10, 2);          // parte dos socios
            $table->string('primary_status', 12)->default('pending'); // pending (a repassar) | settled (repassado)
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ride_fee_splits');
        Schema::table('driver_withdrawals', fn (Blueprint $t) => $t->dropColumn('fee'));
        Schema::table('drivers', fn (Blueprint $t) => $t->dropColumn('has_card_machine'));
        Schema::table('rides', fn (Blueprint $t) => $t->dropColumn(['pay_preference', 'direct_method', 'cash_change_for']));
        Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn(['fee_primary_pct', 'withdraw_min_amount', 'withdraw_free_per_week', 'withdraw_extra_fee']));
    }
};
