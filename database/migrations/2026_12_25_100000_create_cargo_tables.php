<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cargo_rates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('category'); // 'vehicle' or 'cargo'
            $table->decimal('price', 10, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('booking_cargo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('cargo_rate_id')->nullable()->constrained('cargo_rates')->nullOnDelete();
            // Copied from the rate when booked, so editing a rate later does not rewrite old bookings
            $table->string('name');
            $table->string('category');
            $table->decimal('unit_price', 10, 2);
            $table->unsignedInteger('quantity');
            $table->string('details', 120)->nullable(); // plate number(s) or a short description
            $table->timestamps();
        });

        Schema::table('ferries', function (Blueprint $table) {
            // Vehicles one sailing can carry on its deck
            $table->unsignedSmallInteger('vehicle_capacity')->default(10);
        });
    }

    public function down(): void
    {
        Schema::table('ferries', function (Blueprint $table) {
            $table->dropColumn('vehicle_capacity');
        });

        Schema::dropIfExists('booking_cargo');
        Schema::dropIfExists('cargo_rates');
    }
};
