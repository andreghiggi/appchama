<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('document', 20)->nullable();             // CNPJ
            $table->decimal('monthly_limit', 10, 2)->nullable();    // vazio = sem limite
            $table->json('members_phones')->nullable();             // telefones (so numeros) autorizados a pedir pela empresa
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::table('rides', function (Blueprint $table): void {
            $table->foreignUuid('company_id')->nullable()->constrained('companies')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('rides', function (Blueprint $t): void {
            $t->dropForeign(['company_id']);
            $t->dropColumn('company_id');
        });
        Schema::dropIfExists('companies');
    }
};
