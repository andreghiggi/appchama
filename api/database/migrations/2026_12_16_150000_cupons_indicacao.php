<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('description', 120)->nullable();
            $table->string('kind', 10);                                   // percent | fixed
            $table->decimal('value', 8, 2);
            $table->decimal('max_discount', 8, 2)->nullable();           // teto do desconto em R$ (para percentual)
            $table->unsignedInteger('max_uses')->nullable();             // vazio = sem limite
            $table->unsignedInteger('per_user_limit')->default(1);
            $table->foreignUuid('city_id')->nullable()->constrained('cities')->nullOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->cascadeOnDelete(); // cupom so dessa pessoa (indicacao)
            $table->boolean('first_ride_only')->default(false);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('coupon_redemptions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('coupon_id')->constrained('coupons')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('ride_id')->constrained('rides')->cascadeOnDelete();
            $table->decimal('amount', 8, 2);
            $table->string('status', 10)->default('reserved');          // reserved | used | released
            $table->timestamps();
            $table->unique('ride_id');
        });

        Schema::table('rides', function (Blueprint $table): void {
            $table->foreignUuid('coupon_id')->nullable()->constrained('coupons')->nullOnDelete();
            $table->decimal('discount_amount', 8, 2)->default(0);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('referral_code', 12)->nullable()->unique();
            $table->foreignUuid('referred_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->decimal('referral_discount', 8, 2)->default(5);    // desconto dado a quem indica e a quem e indicado
        });
    }

    public function down(): void
    {
        Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn('referral_discount'));
        Schema::table('users', function (Blueprint $t): void {
            $t->dropForeign(['referred_by']);
            $t->dropColumn(['referral_code', 'referred_by']);
        });
        Schema::table('rides', function (Blueprint $t): void {
            $t->dropForeign(['coupon_id']);
            $t->dropColumn(['coupon_id', 'discount_amount']);
        });
        Schema::dropIfExists('coupon_redemptions');
        Schema::dropIfExists('coupons');
    }
};
