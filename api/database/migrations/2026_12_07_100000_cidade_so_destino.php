<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cities', function (Blueprint $table) {
            // cidade que so pode ser DESTINO (ex.: aeroporto de Porto Alegre); ninguem pede corrida saindo dela
            $table->boolean('destination_only')->default(false)->after('driver_signup_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('cities', function (Blueprint $table) {
            $table->dropColumn('destination_only');
        });
    }
};
