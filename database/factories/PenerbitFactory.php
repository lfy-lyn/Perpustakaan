<?php

namespace Database\Factories;

use App\Models\Penerbit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Penerbit>
 */
class PenerbitFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nama' => fake()->unique()->company(),
            'alamat' => fake()->address(),
            'no_telp' => fake()->numerify('08##########'),
        ];
    }
}
