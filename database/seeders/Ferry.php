<?php

namespace Database\Seeders;

use App\Models\Fares;
use App\Models\Ferries;
use Illuminate\Database\Seeder;

class Ferry extends Seeder
{
    /**
     * Demo ferries with one fare per accommodation they offer.
     * Image names point at the photos already shipped in public/ferries.
     */
    public function run(): void
    {
        // [name, description, main image, deck image stamp, [type => [price, seats, fare image stamp]]]
        $ferries = [
            ['MV Anata', 'Passenger ferry sailing daily between Zamboanga and Lamitan.', 'MV Anata_1710988642.jpeg', '1710988642', [
                'Economy' => [200, 40, '1710988727'],
                'Aircon' => [280, 24, '1710988690'],
            ]],
            ['MV Angela', 'Large vessel for the long Zamboanga - Jolo route.', 'MV Angela_1710988853.jpg', '1710988853', [
                'Economy' => [900, 48, '1710988853'],
                'Aircon' => [1300, 32, '1710988853'],
            ]],
            ['MV Nami', 'Second daily sailing on the Zamboanga - Isabela crossing.', 'MV Nami_1710988969.jpg', '1710988969', [
                'Economy' => [150, 40, '1710988969'],
                'Aircon' => [220, 24, '1710988969'],
            ]],
        ];

        foreach ($ferries as [$name, $description, $image, $deckStamp, $fares]) {
            $ferry = Ferries::create([
                'name' => $name,
                'description' => $description,
                // The app keeps capacity equal to the sum of the fare seats
                'capacity' => array_sum(array_column($fares, 1)),
                'image' => $image,
                'upper' => "{$name}_upperDeck_{$deckStamp}.jpg",
                'middle' => "{$name}_middleDeck_{$deckStamp}.jpg",
                'lower' => "{$name}_lowerDeck_{$deckStamp}.jpg",
            ]);

            foreach ($fares as $type => [$price, $seats, $stamp]) {
                Fares::create([
                    'ferry_id' => $ferry->id,
                    'type' => $type,
                    'price' => $price,
                    'seats' => $seats,
                    'fare_image1' => "{$name}_{$type}_1_{$stamp}.jpg",
                    'fare_image2' => "{$name}_{$type}_2_{$stamp}.jpg",
                    'fare_image3' => "{$name}_{$type}_3_{$stamp}.jpg",
                ]);
            }
        }
    }
}
