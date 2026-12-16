<?php

namespace App\Services;

use App\Models\Denda;
use App\Models\PengaturanPerpustakaan;
use DomainException;

class CompensationService
{
    /**
     * Menghitung kompensasi kerusakan atau kehilangan untuk satu kondisi pengembalian.
     *
     * @return array{jenis: string, tingkat_kerusakan: string|null, persentase: int|null, nilai_dasar: float|null, jumlah_denda: int}|null
     */
    public function hitung(string $kondisi, string|float|null $hargaPenggantian, PengaturanPerpustakaan $pengaturan): ?array
    {
        if ($kondisi === ReturnService::KONDISI_BAIK) {
            return null;
        }

        $tingkat = match ($kondisi) {
            ReturnService::KONDISI_RUSAK_RINGAN => Denda::TINGKAT_RINGAN,
            ReturnService::KONDISI_RUSAK_SEDANG => Denda::TINGKAT_SEDANG,
            ReturnService::KONDISI_RUSAK_BERAT => Denda::TINGKAT_BERAT,
            ReturnService::KONDISI_HILANG => null,
            default => throw new DomainException('Kondisi buku tidak valid.'),
        };

        $nilaiDasar = (float) ($hargaPenggantian ?? 0);

        if ($nilaiDasar <= 0) {
            throw new DomainException('Harga penggantian buku belum diatur. Lengkapi data buku sebelum memproses kompensasi.');
        }

        $persentase = $kondisi === ReturnService::KONDISI_HILANG
            ? 100
            : $this->persentaseKerusakan($tingkat, $pengaturan);

        $jumlah = (int) round($nilaiDasar * $persentase / 100);

        if ($jumlah <= 0) {
            throw new DomainException('Nilai kompensasi tidak boleh nol. Periksa harga penggantian dan persentase kerusakan.');
        }

        return [
            'jenis' => $kondisi === ReturnService::KONDISI_HILANG ? Denda::JENIS_KEHILANGAN : Denda::JENIS_KERUSAKAN,
            'tingkat_kerusakan' => $tingkat,
            'persentase' => $persentase,
            'nilai_dasar' => $nilaiDasar,
            'jumlah_denda' => $jumlah,
        ];
    }

    private function persentaseKerusakan(?string $tingkat, PengaturanPerpustakaan $pengaturan): int
    {
        $persentase = match ($tingkat) {
            Denda::TINGKAT_RINGAN => $pengaturan->persentase_rusak_ringan,
            Denda::TINGKAT_SEDANG => $pengaturan->persentase_rusak_sedang,
            Denda::TINGKAT_BERAT => $pengaturan->persentase_rusak_berat,
            default => null,
        };

        if ($persentase === null || $persentase <= 0 || $persentase > 100) {
            throw new DomainException('Persentase kompensasi kerusakan harus di antara 1 dan 100 pada pengaturan perpustakaan.');
        }

        return $persentase;
    }
}
