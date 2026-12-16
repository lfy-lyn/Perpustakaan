<?php

namespace Database\Factories;

use App\Models\Buku;
use App\Models\Eksemplar;
use App\Models\Rak;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Eksemplar>
 */
class EksemplarFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'buku_id' => Buku::factory(),
            'rak_id' => Rak::factory(),
            'kode_eksemplar' => fake()->unique()->bothify('EKS-####-???'),
            'status' => Eksemplar::STATUS_TERSEDIA,
        ];
    }

    public function status(string $status): static
    {
        return $this->state(fn (array $attributes) => ['status' => $status]);
    }
}
