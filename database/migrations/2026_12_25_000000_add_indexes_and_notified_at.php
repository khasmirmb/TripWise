<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->unique('reference_number');
            // Set by app:notify-users so a trip reminder is mailed only once
            $table->timestamp('notified_at')->nullable();
        });

        Schema::table('seats', function (Blueprint $table) {
            $table->unique(['schedule_id', 'seat_number']);
        });

        Schema::table('schedules', function (Blueprint $table) {
            // Matches the public trip search: origin + destination + date
            $table->index(['departure_port', 'arrival_port', 'departure_date'], 'schedules_route_date_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('schedules', function (Blueprint $table) {
            $table->dropIndex('schedules_route_date_index');
        });

        // MySQL may have dropped the foreign key's own index once the unique one covered it,
        // and refuses to drop the unique index unless another index backs schedule_id
        Schema::table('seats', function (Blueprint $table) {
            $table->index('schedule_id');
        });

        Schema::table('seats', function (Blueprint $table) {
            $table->dropUnique(['schedule_id', 'seat_number']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropUnique(['reference_number']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('notified_at');
        });
    }
};
