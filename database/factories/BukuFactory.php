<?php

namespace Database\Factories;

use App\Models\Buku;
use App\Models\Kategori;
use App\Models\Penerbit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Buku>
 */
class BukuFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kategori_id' => Kategori::factory(),
            'penerbit_id' => Penerbit::factory(),
            'isbn' => fake()->unique()->numerify('978#########'),
            'judul' => fake()->unique()->sentence(3),
            'pengarang' => fake()->name(),
            'tahun_terbit' => fake()->numberBetween(1990, 2025),
            'jumlah_halaman' => fake()->numberBetween(50, 600),
        ];
    }
}
