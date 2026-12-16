<?php

namespace Database\Factories;

use App\Models\Anggota;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Anggota>
 */
class AnggotaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'no_anggota' => fake()->unique()->numerify('AGT-####'),
            'nama' => fake()->name(),
            'alamat' => fake()->address(),
            'no_telp' => fake()->numerify('08##########'),
            'tanggal_daftar' => now()->toDateString(),
            'diblokir_sampai' => null,
            'status' => Anggota::STATUS_AKTIF,
        ];
    }

    public function nonaktif(): static
    {
        return $this->state(fn (array $attributes) => ['status' => Anggota::STATUS_NONAKTIF]);
    }

    public function diblokir(int $hari = 3): static
    {
        return $this->state(fn (array $attributes) => [
            'diblokir_sampai' => now()->addDays($hari)->toDateString(),
        ]);
    }
}
