<?php

namespace App\Services;

use App\Models\Anggota;
use App\Models\Detail_Peminjaman;
use App\Models\Eksemplar;
use App\Models\Peminjaman;
use App\Models\PengaturanPerpustakaan;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

class LoanService
{
    /**
     * Mengembalikan pesan alasan jika anggota tidak memenuhi syarat meminjam, atau null jika layak.
     */
    public function validasiKelayakanAnggota(Anggota $anggota): ?string
    {
        if (! $anggota->isAktif()) {
            return 'Anggota berstatus nonaktif dan tidak diperbolehkan meminjam.';
        }

        if ($anggota->isDiblokir()) {
            $tanggal = $anggota->diblokir_sampai?->translatedFormat('d M Y') ?? '-';

            return "Anggota sedang diblokir hingga {$tanggal} dan tidak diperbolehkan meminjam.";
        }

        if ($anggota->hasUnpaidDenda()) {
            return 'Anggota masih memiliki denda yang belum dibayar.';
        }

        if ($anggota->hasActiveLoan()) {
            return 'Anggota masih memiliki peminjaman sebelumnya yang belum selesai.';
        }

        return null;
    }

    /**
     * @param  array<int, int>  $eksemplarIds
     */
    public function buatPeminjaman(int $anggotaId, array $eksemplarIds, int $petugasId): Peminjaman
    {
        $ids = array_values(array_unique(array_map('intval', $eksemplarIds)));

        if ($ids === []) {
            throw new DomainException('Pilih minimal satu eksemplar untuk dipinjam.');
        }

        sort($ids);

        return DB::transaction(function () use ($anggotaId, $ids, $petugasId): Peminjaman {
            $petugas = User::query()
                ->where('role', User::ROLE_PETUGAS)
                ->where('is_active', true)
                ->find($petugasId);

            if (! $petugas) {
                throw new DomainException('Akun pengurus tidak valid atau tidak aktif.');
            }

            $anggota = Anggota::query()->lockForUpdate()->find($anggotaId);

            if (! $anggota) {
                throw new DomainException('Data anggota tidak ditemukan.');
            }

            $alasanPenolakan = $this->validasiKelayakanAnggota($anggota);

            if ($alasanPenolakan !== null) {
                throw new DomainException($alasanPenolakan);
            }

            $pengaturan = PengaturanPerpustakaan::current();

            if (count($ids) > $pengaturan->maksimal_peminjaman) {
                throw new DomainException("Jumlah eksemplar melebihi batas maksimal peminjaman ({$pengaturan->maksimal_peminjaman} buku).");
            }

            $eksemplars = Eksemplar::query()
                ->with('buku')
                ->whereIn('id', $ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($eksemplars->count() !== count($ids)) {
                throw new DomainException('Sebagian eksemplar yang dipilih tidak ditemukan.');
            }

            foreach ($eksemplars as $eksemplar) {
                if (! $eksemplar->buku || $eksemplar->buku->trashed()) {
                    throw new DomainException("Buku untuk eksemplar {$eksemplar->kode_eksemplar} sudah diarsipkan.");
                }

                if ($eksemplar->status !== Eksemplar::STATUS_TERSEDIA || $eksemplar->isSedangDipinjam()) {
                    throw new DomainException("Eksemplar {$eksemplar->kode_eksemplar} tidak tersedia untuk dipinjam.");
                }
            }

            $tanggalPinjam = now();
            $tanggalJatuhTempo = $tanggalPinjam->copy()->addDays($pengaturan->durasi_peminjaman)->endOfDay();

            $peminjaman = Peminjaman::create([
                'anggota_id' => $anggota->id,
                'user_id' => $petugas->id,
                'tanggal_pinjam' => $tanggalPinjam,
            ]);

            foreach ($eksemplars as $eksemplar) {
                Detail_Peminjaman::create([
                    'peminjaman_id' => $peminjaman->id,
                    'eksemplar_id' => $eksemplar->id,
                    'tanggal_jatuh_tempo' => $tanggalJatuhTempo,
                    'tanggal_dikembalikan' => null,
                ]);

                $eksemplar->update([
                    'status' => Eksemplar::STATUS_DIPINJAM,
                ]);
            }

            return $peminjaman->load(['anggota', 'user', 'detailPeminjaman.eksemplar.buku']);
        });
    }
}
