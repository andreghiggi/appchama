<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->boolean('cancel_fee_enabled')->default(false); // desligada ate os socios confirmarem
            $table->decimal('cancel_fee_amount', 8, 2)->default(5);
            $table->unsignedTinyInteger('cancel_fee_grace_min')->default(2);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->decimal('cancel_debt', 8, 2)->default(0);
        });
        Schema::table('rides', function (Blueprint $table) {
            $table->decimal('cancel_debt_amount', 8, 2)->default(0); // taxa antiga somada nesta corrida
            $table->decimal('cancel_fee_charged', 8, 2)->default(0); // taxa gerada por cancelar esta corrida
        });
    }

    public function down(): void
    {
        Schema::table('rides', fn (Blueprint $t) => $t->dropColumn(['cancel_debt_amount', 'cancel_fee_charged']));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('cancel_debt'));
        Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn(['cancel_fee_enabled', 'cancel_fee_amount', 'cancel_fee_grace_min']));
    }
};
