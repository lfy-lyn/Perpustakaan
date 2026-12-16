<?php

namespace Database\Seeders;

use App\Models\PengaturanPerpustakaan;
use Illuminate\Database\Seeder;

class PengaturanPerpustakaanSeeder extends Seeder
{
    public function run(): void
    {
        if (PengaturanPerpustakaan::query()->exists()) {
            return;
        }

        PengaturanPerpustakaan::create([
            'maksimal_peminjaman' => PengaturanPerpustakaan::DEFAULT_MAKSIMAL_PEMINJAMAN,
            'durasi_peminjaman' => PengaturanPerpustakaan::DEFAULT_DURASI_PEMINJAMAN,
            'denda_per_hari' => PengaturanPerpustakaan::DEFAULT_DENDA_PER_HARI,
            'hari_sanksi_per_hari_terlambat' => PengaturanPerpustakaan::DEFAULT_HARI_SANKSI_PER_HARI_TERLAMBAT,
        ]);
    }
}
