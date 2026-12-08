<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** CNH com EAR (Exerce Atividade Remunerada). Vazio = ainda não conferido (motoristas antigos). */
    public function up(): void
    {
        Schema::table('drivers', function (Blueprint $table) {
            $table->boolean('cnh_ear')->nullable()->after('cnh_document_path');
        });
    }

    public function down(): void
    {
        Schema::table('drivers', function (Blueprint $table) {
            $table->dropColumn('cnh_ear');
        });
    }
};
