<?php

use App\Models\Anggota;
use App\Models\Denda;
use App\Models\Detail_Peminjaman;
use App\Models\Eksemplar;
use App\Models\Peminjaman;
use App\Models\PengaturanPerpustakaan;
use App\Models\User;
use App\Services\ReturnService;
use Livewire\Livewire;

beforeEach(function () {
    $this->petugas = User::factory()->petugas()->create();
    $this->pengaturan = PengaturanPerpustakaan::factory()->create([
        'maksimal_peminjaman' => 5,
        'durasi_peminjaman' => 7,
        'denda_per_hari' => 1000,
        'hari_sanksi_per_hari_terlambat' => 2,
    ]);
});

function buatTransaksiAktif(User $petugas, int $jumlahEksemplar = 2, int $hariJatuhTempoDariSekarang = 3): Peminjaman
{
    $anggota = Anggota::factory()->create();
    $peminjaman = Peminjaman::create([
        'anggota_id' => $anggota->id,
        'user_id' => $petugas->id,
        'tanggal_pinjam' => now()->subDays(7),
    ]);

    foreach (range(1, $jumlahEksemplar) as $i) {
        $eksemplar = Eksemplar::factory()->status('dipinjam')->create();
        Detail_Peminjaman::create([
            'peminjaman_id' => $peminjaman->id,
            'eksemplar_id' => $eksemplar->id,
            'tanggal_jatuh_tempo' => now()->addDays($hariJatuhTempoDariSekarang)->endOfDay(),
            'tanggal_dikembalikan' => null,
        ]);
    }

    return $peminjaman->load(['anggota', 'detailPeminjaman.eksemplar']);
}

it('memproses pengembalian sebagian dan memperbarui status eksemplar sesuai kondisi', function () {
    $peminjaman = buatTransaksiAktif($this->petugas, jumlahEksemplar: 3, hariJatuhTempoDariSekarang: 2);
    [$d1, $d2, $d3] = $peminjaman->detailPeminjaman->all();

    $this->actingAs($this->petugas);

    Livewire::test('pages::petugas.pengembalian.index')
        ->call('pilihTransaksi', $peminjaman->id)
        ->set("selectedDetails.{$d1->id}", true)
        ->set("kondisiDetails.{$d1->id}", 'baik')
        ->set("selectedDetails.{$d2->id}", false)
        ->set("selectedDetails.{$d3->id}", false)
        ->call('prosesPengembalian')
        ->assertHasNoErrors();

    expect($d1->fresh()->tanggal_dikembalikan)->not->toBeNull()
        ->and($d1->eksemplar->fresh()->status)->toBe('tersedia')
        ->and($d2->fresh()->tanggal_dikembalikan)->toBeNull()
        ->and($d2->eksemplar->fresh()->status)->toBe('dipinjam')
        ->and($d3->fresh()->tanggal_dikembalikan)->toBeNull()
        ->and($peminjaman->fresh()->isSelesai())->toBeFalse();
});

it('memproses pengembalian penuh dengan kondisi baik, rusak, dan hilang serta menyelesaikan transaksi', function () {
    $peminjaman = buatTransaksiAktif($this->petugas, jumlahEksemplar: 3, hariJatuhTempoDariSekarang: 2);
    [$d1, $d2, $d3] = $peminjaman->detailPeminjaman->all();

    $this->actingAs($this->petugas);

    Livewire::test('pages::petugas.pengembalian.index')
        ->call('pilihTransaksi', $peminjaman->id)
        ->set("kondisiDetails.{$d1->id}", 'baik')
        ->set("kondisiDetails.{$d2->id}", 'rusak')
        ->set("kondisiDetails.{$d3->id}", 'hilang')
        ->call('prosesPengembalian')
        ->assertHasNoErrors();

    expect($d1->eksemplar->fresh()->status)->toBe('tersedia')
        ->and($d2->eksemplar->fresh()->status)->toBe('rusak')
        ->and($d3->eksemplar->fresh()->status)->toBe('hilang')
        ->and($peminjaman->fresh()->isSelesai())->toBeTrue();
});

it('menghitung denda dan sanksi keterlambatan dengan benar dan menjaga snapshot pengaturan', function () {
    // Terlambat 3 hari: denda = 3 * 1000 = 3000, sanksi = 3 * 2 = 6 hari blokir
    $peminjaman = buatTransaksiAktif($this->petugas, jumlahEksemplar: 1, hariJatuhTempoDariSekarang: -3);
    $detail = $peminjaman->detailPeminjaman->first();
    $expectedBlokir = now()->startOfDay()->addDays(6)->toDateString();

    $this->actingAs($this->petugas);

    Livewire::test('pages::petugas.pengembalian.index')
        ->call('pilihTransaksi', $peminjaman->id)
        ->call('prosesPengembalian')
        ->assertHasNoErrors();

    $denda = Denda::where('detail_peminjaman_id', $detail->id)->firstOrFail();

    expect((float) $denda->jumlah_denda)->toBe(3000.0)
        ->and($denda->tanggal_dibayar)->toBeNull()
        ->and($peminjaman->anggota->fresh()->diblokir_sampai->toDateString())->toBe($expectedBlokir);

    // Perubahan pengaturan setelah pengembalian tidak mengubah denda maupun sanksi lama
    $this->pengaturan->update([
        'denda_per_hari' => 5000,
        'hari_sanksi_per_hari_terlambat' => 10,
    ]);

    expect((float) $denda->fresh()->jumlah_denda)->toBe(3000.0)
        ->and($peminjaman->anggota->fresh()->diblokir_sampai->toDateString())->toBe($expectedBlokir);
});

it('menolak pengembalian ganda untuk eksemplar yang sudah dikembalikan', function () {
    $peminjaman = buatTransaksiAktif($this->petugas, jumlahEksemplar: 1, hariJatuhTempoDariSekarang: 2);
    $detail = $peminjaman->detailPeminjaman->first();
    $service = app(ReturnService::class);

    $service->prosesPengembalian($peminjaman->id, [$detail->id => 'baik'], $this->petugas->id);

    expect(fn () => $service->prosesPengembalian($peminjaman->id, [$detail->id => 'baik'], $this->petugas->id))
        ->toThrow(DomainException::class);
});

it('memproses pembayaran denda dan menolak pembayaran ganda', function () {
    $peminjaman = buatTransaksiAktif($this->petugas, jumlahEksemplar: 1, hariJatuhTempoDariSekarang: -2);
    $detail = $peminjaman->detailPeminjaman->first();
    $service = app(ReturnService::class);

    $service->prosesPengembalian($peminjaman->id, [$detail->id => 'baik'], $this->petugas->id);
    $denda = Denda::where('detail_peminjaman_id', $detail->id)->firstOrFail();

    $this->actingAs($this->petugas);

    Livewire::test('pages::petugas.denda.index')
        ->call('bayar', $denda->id);

    $denda->refresh();

    expect($denda->tanggal_dibayar)->not->toBeNull()
        ->and($denda->isLunas())->toBeTrue();

    // Pembayaran ganda lewat service ditolak
    expect(fn () => $service->bayarDenda($denda->id, $this->petugas->id))
        ->toThrow(DomainException::class);

    $tanggalBayarPertama = $denda->tanggal_dibayar->toDateTimeString();

    // Pembayaran ganda lewat Livewire tidak mengubah tanggal_dibayar
    Livewire::test('pages::petugas.denda.index')
        ->call('bayar', $denda->id);

    expect($denda->fresh()->tanggal_dibayar->toDateTimeString())->toBe($tanggalBayarPertama);
});
