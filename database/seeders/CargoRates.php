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
            // category, name, price, deck spaces, kg per piece
            ['vehicle', 'Motorcycle', 350, 0.5, 150],
            ['vehicle', 'Tricycle', 700, 0.75, 350],
            ['vehicle', 'Car / sedan', 1500, 1, 1500],
            ['vehicle', 'SUV / van / pickup', 2000, 1, 2200],
            ['vehicle', 'Light truck', 3500, 2, 6000],
            ['cargo', 'Box or parcel (up to 20 kg)', 150, 0, 20],
            ['cargo', 'Sack (up to 50 kg)', 200, 0, 50],
            ['cargo', 'Appliance or large item', 500, 0, 80],
        ];

        foreach ($rates as [$category, $name, $price, $spaces, $kg]) {
            CargoRate::firstOrCreate(['name' => $name], ['category' => $category, 'price' => $price]
                + (CargoRate::hasLimits() ? ['deck_spaces' => $spaces, 'weight_kg' => $kg] : []));
        }
    }
}
