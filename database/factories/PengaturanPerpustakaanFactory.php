<?php

namespace Database\Factories;

use App\Models\PengaturanPerpustakaan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PengaturanPerpustakaan>
 */
class PengaturanPerpustakaanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'maksimal_peminjaman' => 3,
            'durasi_peminjaman' => 7,
            'denda_per_hari' => 1000,
            'hari_sanksi_per_hari_terlambat' => 1,
        ];
    }
}
