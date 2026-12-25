<?php

use App\Support\PortTowns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Its place on the home page's map; a port without one is not drawn there
        Schema::table('ports', function (Blueprint $table) {
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
        });

        foreach (DB::table('ports')->get(['id', 'name', 'location']) as $port) {
            if ($position = PortTowns::find($port->location, $port->name)) {
                DB::table('ports')->where('id', $port->id)->update(['latitude' => $position[0], 'longitude' => $position[1]]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('ports', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude']);
        });
    }
};
