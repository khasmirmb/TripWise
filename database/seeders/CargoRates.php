<?php

namespace Database\Seeders;

use App\Models\CargoRate;
use Illuminate\Database\Seeder;

class CargoRates extends Seeder
{
    /**
     * STARTER rates so vehicles and cargo can be booked right after migrating. They are
     * placeholders, not the real tariff: the owner edits them in Admin > Settings.
     * Matching on the name keeps a second run from duplicating rows or undoing edited prices.
     */
    public function run(): void
    {
        $rates = [
            ['vehicle', 'Motorcycle', 350],
            ['vehicle', 'Car / sedan', 1500],
            ['vehicle', 'SUV / van / pickup', 2000],
            ['vehicle', 'Light truck', 3500],
            ['cargo', 'Box or parcel (up to 20 kg)', 150],
            ['cargo', 'Sack (up to 50 kg)', 200],
            ['cargo', 'Appliance or large item', 500],
        ];

        foreach ($rates as [$category, $name, $price]) {
            CargoRate::firstOrCreate(['name' => $name], ['category' => $category, 'price' => $price]);
        }
    }
}
