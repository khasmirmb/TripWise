<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // `vehicle_capacity` stays the number of spaces on the vehicle deck; 0 = the ferry takes no vehicles.
        // Every limit below: empty = no limit.
        Schema::table('ferries', function (Blueprint $table) {
            $table->json('vehicle_deck')->nullable(); // the drawing: one string per row, 'V' = a space, 'X' = blocked
            $table->unsignedInteger('deck_max_kg')->nullable();    // all vehicles together
            $table->unsignedInteger('vehicle_max_kg')->nullable(); // the heaviest single vehicle
            $table->unsignedInteger('hold_max_kg')->nullable();
            $table->unsignedInteger('hold_max_items')->nullable();
        });

        Schema::table('cargo_rates', function (Blueprint $table) {
            $table->decimal('deck_spaces', 5, 2)->default(1); // only counted for vehicles
            $table->unsignedInteger('weight_kg')->default(0); // per piece
            $table->unsignedTinyInteger('wheels')->nullable(); // empty = CargoRate::wheels() reads it from the name
            $table->boolean('needs_plate')->default(true); // only asked for vehicles; a bicycle has none
            $table->string('note', 120)->nullable();
            $table->unsignedTinyInteger('max_quantity')->nullable(); // per booking; empty = CargoRate::MAX_PER_RATE
        });

        Schema::table('booking_cargo', function (Blueprint $table) {
            // Copied from the rate when booked, like the price
            $table->decimal('deck_spaces', 5, 2)->default(1);
            $table->unsignedInteger('weight_kg')->default(0);
            $table->unsignedInteger('declared_kg')->nullable(); // the whole line, as the customer weighed it
        });

        foreach (DB::table('cargo_rates')->get() as $rate) {
            [$spaces, $kg] = match (true) {
                $rate->category === 'vehicle' && preg_match('/motor|scooter|tricycle/i', $rate->name) === 1 => [0.5, 150],
                $rate->category === 'vehicle' && preg_match('/truck|bus/i', $rate->name) === 1 => [2, 6000],
                $rate->category === 'vehicle' && preg_match('/suv|van|pickup/i', $rate->name) === 1 => [1, 2200],
                $rate->category === 'vehicle' => [1, 1500],
                preg_match('/(\d+)\s*kg/i', $rate->name, $said) === 1 => [0, (int) $said[1]],
                preg_match('/appliance|large/i', $rate->name) === 1 => [0, 80],
                default => [0, 20],
            };

            DB::table('cargo_rates')->where('id', $rate->id)->update(['deck_spaces' => $spaces, 'weight_kg' => $kg]);
            DB::table('booking_cargo')->where('cargo_rate_id', $rate->id)->update(['deck_spaces' => $spaces, 'weight_kg' => $kg]);
        }
    }

    public function down(): void
    {
        Schema::table('booking_cargo', fn (Blueprint $table) => $table->dropColumn(['deck_spaces', 'weight_kg', 'declared_kg']));
        Schema::table('cargo_rates', fn (Blueprint $table) => $table->dropColumn(['deck_spaces', 'weight_kg', 'wheels', 'needs_plate', 'note', 'max_quantity']));
        Schema::table('ferries', fn (Blueprint $table) => $table->dropColumn(['vehicle_deck', 'deck_max_kg', 'vehicle_max_kg', 'hold_max_kg', 'hold_max_items']));
    }
};
