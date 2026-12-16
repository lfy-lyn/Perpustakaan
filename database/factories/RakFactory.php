<?php

namespace Database\Factories;

use App\Models\Rak;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Rak>
 */
class RakFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kode_rak' => fake()->unique()->bothify('RK-###'),
            'nama_rak' => fake()->words(2, true),
            'lokasi' => 'Lantai '.fake()->numberBetween(1, 3),
        ];
    }
}
