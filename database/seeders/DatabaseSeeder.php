<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use App\Models\Fee;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(UsersSeeder::class);
        $this->call(Acc::class);
        $this->call(City::class);
        $this->call(Port::class);
        $this->call(SocMed::class);
        $this->call(Ferry::class);
        $this->call(Sched::class);
        $this->call(Seat::class);
        $this->call(CargoRates::class);

        Fee::firstOrCreate([], ['rebooking_fee' => 100]);
    }
}
