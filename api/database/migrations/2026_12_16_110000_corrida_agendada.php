<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE rides MODIFY COLUMN status ENUM(
            'scheduled', 'requested', 'searching', 'accepted', 'driver_arrived',
            'in_progress', 'awaiting_payment', 'completed',
            'canceled_by_passenger', 'canceled_by_driver', 'no_drivers_available'
        ) NOT NULL DEFAULT 'requested'");

        Schema::table('rides', function (Blueprint $table): void {
            // corrida marcada para depois: fica "scheduled" ate faltar ~10 min, quando passa a procurar motorista
            $table->timestamp('scheduled_for')->nullable()->after('requested_at');
            $table->index(['status', 'scheduled_for']);
        });
    }

    public function down(): void
    {
        DB::table('rides')->where('status', 'scheduled')->update(['status' => 'canceled_by_passenger']);
        DB::statement("ALTER TABLE rides MODIFY COLUMN status ENUM(
            'requested', 'searching', 'accepted', 'driver_arrived',
            'in_progress', 'awaiting_payment', 'completed',
            'canceled_by_passenger', 'canceled_by_driver', 'no_drivers_available'
        ) NOT NULL DEFAULT 'requested'");

        Schema::table('rides', function (Blueprint $table): void {
            $table->dropIndex(['status', 'scheduled_for']);
            $table->dropColumn('scheduled_for');
        });
    }
};
