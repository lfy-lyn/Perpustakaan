<?php

namespace Database\Seeders;

use App\Models\Anggota;
use App\Models\Buku;
use App\Models\Eksemplar;
use App\Models\Kategori;
use App\Models\Penerbit;
use App\Models\Rak;
use Illuminate\Database\Seeder;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        // Hindari membuat data demo berulang kali.
        if (Kategori::query()->exists()) {
            return;
        }

        // Master data
        $kategoris = Kategori::factory(5)->create();
        $penerbits = Penerbit::factory(3)->create();
        $raks = Rak::factory(4)->create();

        // Data buku dan eksemplar
        foreach (range(1, 15) as $i) {
            $buku = Buku::factory()->create([
                'kategori_id' => $kategoris->random()->id,
                'penerbit_id' => $penerbits->random()->id,
            ]);

            Eksemplar::factory(rand(2, 4))->create([
                'buku_id' => $buku->id,
                'rak_id' => $raks->random()->id,
            ]);
        }

        // Data anggota
        Anggota::factory(10)->create();
    }
}
