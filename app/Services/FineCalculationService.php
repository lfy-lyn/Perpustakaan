<?php

namespace App\Services;

use App\Models\PengaturanPerpustakaan;
use Carbon\CarbonInterface;

class FineCalculationService
{
    public function hitungHariTerlambat(CarbonInterface $jatuhTempo, CarbonInterface $tanggalKembali): int
    {
        $batas = $jatuhTempo->startOfDay();
        $kembali = $tanggalKembali->startOfDay();

        if ($kembali->lte($batas)) {
            return 0;
        }

        return (int) $batas->diffInDays($kembali);
    }

    public function hitungNominalDenda(int $hariTerlambat, PengaturanPerpustakaan $pengaturan): int
    {
        if ($hariTerlambat <= 0) {
            return 0;
        }

        return $hariTerlambat * max(0, $pengaturan->denda_per_hari);
    }

    public function hitungHariSanksi(int $hariTerlambat, PengaturanPerpustakaan $pengaturan): int
    {
        if ($hariTerlambat <= 0) {
            return 0;
        }

        return $hariTerlambat * max(0, $pengaturan->hari_sanksi_per_hari_terlambat);
    }

    public function hitungTanggalBlokir(
        int $hariSanksi,
        CarbonInterface $tanggalKembali,
        ?CarbonInterface $blokirSaatIni = null,
    ): ?CarbonInterface {
        if ($hariSanksi <= 0) {
            return $blokirSaatIni;
        }

        $blokirBaru = $tanggalKembali->startOfDay()->addDays($hariSanksi);

        if ($blokirSaatIni !== null && $blokirSaatIni->startOfDay()->gt($blokirBaru)) {
            return $blokirSaatIni->startOfDay();
        }

        return $blokirBaru;
    }
}
