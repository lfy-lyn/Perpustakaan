<?php

namespace App\Services;

use App\Models\Anggota;
use App\Models\Denda;
use App\Models\Detail_Peminjaman;
use App\Models\Eksemplar;
use App\Models\Peminjaman;
use App\Models\PengaturanPerpustakaan;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

class ReturnService
{
    public const KONDISI_BAIK = 'baik';

    public const KONDISI_RUSAK_RINGAN = 'rusak_ringan';

    public const KONDISI_RUSAK_SEDANG = 'rusak_sedang';

    public const KONDISI_RUSAK_BERAT = 'rusak_berat';

    public const KONDISI_HILANG = 'hilang';

    /** @var array<string, string> */
    public const MAP_KONDISI_KE_STATUS = [
        self::KONDISI_BAIK => Eksemplar::STATUS_TERSEDIA,
        self::KONDISI_RUSAK_RINGAN => Eksemplar::STATUS_RUSAK,
        self::KONDISI_RUSAK_SEDANG => Eksemplar::STATUS_RUSAK,
        self::KONDISI_RUSAK_BERAT => Eksemplar::STATUS_RUSAK,
        self::KONDISI_HILANG => Eksemplar::STATUS_HILANG,
    ];

    public function __construct(
        private readonly FineCalculationService $fineCalculation,
        private readonly CompensationService $compensation,
    ) {}

    /**
     * Memproses pengembalian sebagian atau seluruh eksemplar pada satu transaksi peminjaman.
     *
     * @param  array<int, string>  $itemsKondisi  Map [detail_peminjaman_id => 'baik'|'rusak_ringan'|'rusak_sedang'|'rusak_berat'|'hilang']
     * @return array{
     *     jumlah_dikembalikan: int,
     *     total_denda: int,
     *     total_keterlambatan: int,
     *     total_kompensasi: int,
     *     hari_terlambat_maks: int,
     *     diblokir_sampai: string|null,
     *     peminjaman_selesai: bool
     * }
     */
    public function prosesPengembalian(int $peminjamanId, array $itemsKondisi, int $petugasId): array
    {
        if ($itemsKondisi === []) {
            throw new DomainException('Pilih minimal satu eksemplar yang akan dikembalikan.');
        }

        $detailKondisiMap = [];
        foreach ($itemsKondisi as $detailId => $kondisi) {
            $id = (int) $detailId;
            if (! array_key_exists($kondisi, self::MAP_KONDISI_KE_STATUS)) {
                throw new DomainException('Kondisi buku tidak valid.');
            }
            $detailKondisiMap[$id] = $kondisi;
        }

        $detailIds = array_keys($detailKondisiMap);
        sort($detailIds);

        return DB::transaction(function () use ($peminjamanId, $detailIds, $detailKondisiMap, $petugasId): array {
            $petugas = User::query()
                ->where('role', User::ROLE_PETUGAS)
                ->where('is_active', true)
                ->find($petugasId);

            if (! $petugas) {
                throw new DomainException('Akun pengurus tidak valid atau tidak aktif.');
            }

            $peminjaman = Peminjaman::query()->lockForUpdate()->find($peminjamanId);

            if (! $peminjaman) {
                throw new DomainException('Transaksi peminjaman tidak ditemukan.');
            }

            $anggota = Anggota::query()->lockForUpdate()->findOrFail($peminjaman->anggota_id);

            $details = Detail_Peminjaman::query()
                ->where('peminjaman_id', $peminjaman->id)
                ->whereIn('id', $detailIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($details->count() !== count($detailIds)) {
                throw new DomainException('Sebagian detail peminjaman tidak ditemukan pada transaksi ini.');
            }

            foreach ($details as $detail) {
                if ($detail->isDikembalikan()) {
                    throw new DomainException('Eksemplar sudah dikembalikan dan tidak dapat diproses ulang.');
                }
            }

            $eksemplarIds = $details->pluck('eksemplar_id')->unique()->sort()->values()->all();
            $eksemplars = Eksemplar::withTrashed()
                ->with('buku:id,harga_penggantian')
                ->whereIn('id', $eksemplarIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $pengaturan = PengaturanPerpustakaan::current();
            $tanggalKembali = now();

            $totalDenda = 0;
            $totalKeterlambatan = 0;
            $totalKompensasi = 0;
            $hariTerlambatMaks = 0;
            $diblokirSampai = $anggota->diblokir_sampai?->startOfDay();

            foreach ($details as $detail) {
                $kondisi = $detailKondisiMap[$detail->id];
                $statusBaru = self::MAP_KONDISI_KE_STATUS[$kondisi];
                $eksemplar = $eksemplars->get($detail->eksemplar_id);

                $kompensasi = $this->compensation->hitung(
                    $kondisi,
                    $eksemplar?->buku?->harga_penggantian,
                    $pengaturan,
                );

                $detail->update([
                    'tanggal_dikembalikan' => $tanggalKembali,
                ]);

                if ($eksemplar) {
                    $eksemplar->update([
                        'status' => $statusBaru,
                    ]);
                }

                $hariTerlambat = $detail->tanggal_jatuh_tempo
                    ? $this->fineCalculation->hitungHariTerlambat($detail->tanggal_jatuh_tempo, $tanggalKembali)
                    : 0;

                if ($hariTerlambat > 0) {
                    $hariTerlambatMaks = max($hariTerlambatMaks, $hariTerlambat);

                    $nominalDenda = $this->fineCalculation->hitungNominalDenda($hariTerlambat, $pengaturan);
                    if ($nominalDenda > 0) {
                        if ($detail->dendas()->where('jenis', Denda::JENIS_KETERLAMBATAN)->exists()) {
                            throw new DomainException('Denda untuk detail peminjaman ini sudah tercatat.');
                        }

                        Denda::create([
                            'detail_peminjaman_id' => $detail->id,
                            'user_id' => $petugas->id,
                            'jenis' => Denda::JENIS_KETERLAMBATAN,
                            'jumlah_denda' => $nominalDenda,
                            'tanggal_dibayar' => null,
                        ]);

                        $totalDenda += $nominalDenda;
                        $totalKeterlambatan += $nominalDenda;
                    }

                    $hariSanksi = $this->fineCalculation->hitungHariSanksi($hariTerlambat, $pengaturan);
                    $diblokirSampai = $this->fineCalculation->hitungTanggalBlokir(
                        $hariSanksi,
                        $tanggalKembali,
                        $diblokirSampai,
                    );
                }

                if ($kompensasi !== null) {
                    if ($detail->dendas()->where('jenis', $kompensasi['jenis'])->exists()) {
                        throw new DomainException('Kompensasi untuk detail peminjaman ini sudah tercatat.');
                    }

                    Denda::create([
                        'detail_peminjaman_id' => $detail->id,
                        'user_id' => $petugas->id,
                        'jenis' => $kompensasi['jenis'],
                        'tingkat_kerusakan' => $kompensasi['tingkat_kerusakan'],
                        'persentase' => $kompensasi['persentase'],
                        'nilai_dasar' => $kompensasi['nilai_dasar'],
                        'jumlah_denda' => $kompensasi['jumlah_denda'],
                        'tanggal_dibayar' => null,
                    ]);

                    $totalDenda += $kompensasi['jumlah_denda'];
                    $totalKompensasi += $kompensasi['jumlah_denda'];
                }
            }

            if ($diblokirSampai !== null && ($anggota->diblokir_sampai === null || $diblokirSampai->gt($anggota->diblokir_sampai->startOfDay()))) {
                $anggota->update([
                    'diblokir_sampai' => $diblokirSampai->toDateString(),
                ]);
            }

            $selesai = ! Detail_Peminjaman::query()
                ->where('peminjaman_id', $peminjaman->id)
                ->whereNull('tanggal_dikembalikan')
                ->exists();

            return [
                'jumlah_dikembalikan' => $details->count(),
                'total_denda' => $totalDenda,
                'total_keterlambatan' => $totalKeterlambatan,
                'total_kompensasi' => $totalKompensasi,
                'hari_terlambat_maks' => $hariTerlambatMaks,
                'diblokir_sampai' => $anggota->fresh()?->diblokir_sampai?->toDateString(),
                'peminjaman_selesai' => $selesai,
            ];
        });
    }

    public function bayarDenda(int $dendaId, int $petugasId): Denda
    {
        return DB::transaction(function () use ($dendaId, $petugasId): Denda {
            $petugas = User::query()
                ->where('role', User::ROLE_PETUGAS)
                ->where('is_active', true)
                ->find($petugasId);

            if (! $petugas) {
                throw new DomainException('Akun pengurus tidak valid atau tidak aktif.');
            }

            $denda = Denda::query()->lockForUpdate()->findOrFail($dendaId);

            if ($denda->isLunas()) {
                throw new DomainException('Denda ini sudah dibayar sebelumnya.');
            }

            $denda->update([
                'tanggal_dibayar' => now(),
                'user_id' => $petugas->id,
            ]);

            return $denda->fresh(['detail_peminjaman.peminjaman.anggota', 'detail_peminjaman.eksemplar.buku', 'user']) ?? $denda;
        });
    }
}
