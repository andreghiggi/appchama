<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rides', function (Blueprint $table): void {
            // referencia escrita pelo passageiro para o motorista achar o embarque (ex.: "portao azul")
            $table->string('origin_reference', 120)->nullable()->after('origin_address');
        });
    }

    public function down(): void
    {
        Schema::table('rides', function (Blueprint $table): void {
            $table->dropColumn('origin_reference');
        });
    }
};
