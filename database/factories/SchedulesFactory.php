<?php

namespace Database\Factories;

use App\Models\Ferries;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Schedules>
 */
class SchedulesFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        
        return [
            'ferry_id' => Ferries::factory(),
            'departure_port' => fake()->unique()->city() . ' Port',
            'arrival_port' => fake()->unique()->city() . ' Port',
            'departure_date' => $date = now()->addDays(fake()->numberBetween(1, 14))->format('Y-m-d'),
            'arrival_date' => $date,
            'departure_time' => '08:00',
            'arrival_time' => '10:00',
            'schedule_number' => 'S-' . fake()->unique()->numberBetween(100000, 999999),
        ];
    }
}
