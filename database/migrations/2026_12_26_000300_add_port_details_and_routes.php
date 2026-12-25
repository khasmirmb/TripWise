<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ports', function (Blueprint $table) {
            $table->string('photo')->nullable(); // file name in public/ports
            $table->string('address')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('opening_hours', 120)->nullable();
            // Overrides the check-in time of Settings; empty means use that one
            $table->unsignedSmallInteger('checkin_minutes')->nullable();
            $table->text('notes')->nullable();
            $table->string('map_url', 500)->nullable();
            $table->boolean('is_active')->default(true);
        });

        // Where ferries go from a port. One row per direction.
        Schema::create('port_routes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_port_id')->constrained('ports')->restrictOnDelete();
            $table->foreignId('to_port_id')->constrained('ports')->restrictOnDelete();
            $table->unsignedSmallInteger('crossing_minutes');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['from_port_id', 'to_port_id']);
        });

        // One route for every pair of ports already sailed, with the crossing time of its latest sailing.
        // Schedules name ports by text; where two ports share a name the older one gets the route.
        $ids = DB::table('ports')->orderByDesc('id')->pluck('id', 'name');
        $routes = [];

        foreach (DB::table('schedules')->orderBy('departure_date')->select('departure_port', 'arrival_port', 'departure_time', 'arrival_time')->cursor() as $sailing) {
            $from = $ids[$sailing->departure_port] ?? null;
            $to = $ids[$sailing->arrival_port] ?? null;

            if (! $from || ! $to || $from === $to) {
                continue;
            }

            $minutes = intdiv(strtotime($sailing->arrival_time) - strtotime($sailing->departure_time), 60);

            $routes["$from-$to"] = [
                'from_port_id' => $from,
                'to_port_id' => $to,
                // an arrival "before" the departure is the next morning
                'crossing_minutes' => $minutes > 0 ? $minutes : $minutes + 1440,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::table('port_routes')->insert(array_values($routes));
    }

    public function down(): void
    {
        Schema::dropIfExists('port_routes');

        Schema::table('ports', function (Blueprint $table) {
            $table->dropColumn(['photo', 'address', 'phone', 'opening_hours', 'checkin_minutes', 'notes', 'map_url', 'is_active']);
        });
    }
};
