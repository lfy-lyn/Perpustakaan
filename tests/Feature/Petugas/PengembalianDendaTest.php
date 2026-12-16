<?php

use App\Models\Anggota;
use App\Models\Buku;
use App\Models\Denda;
use App\Models\Detail_Peminjaman;
use App\Models\Eksemplar;
use App\Models\Peminjaman;
use App\Models\PengaturanPerpustakaan;
use App\Models\User;
use App\Services\CompensationService;
use App\Services\ReturnService;
use Illuminate\Database\QueryException;
use Livewire\Livewire;

beforeEach(function () {
    $this->petugas = User::factory()->petugas()->create();
    $this->pengaturan = PengaturanPerpustakaan::factory()->create([
        'maksimal_peminjaman' => 5,
        'durasi_peminjaman' => 7,
        'denda_per_hari' => 1000,
        'hari_sanksi_per_hari_terlambat' => 2,
        'persentase_rusak_ringan' => 25,
        'persentase_rusak_sedang' => 50,
        'persentase_rusak_berat' => 75,
    ]);
});

function buatTransaksiAktif(User $petugas, int $jumlahEksemplar = 2, int $hariJatuhTempoDariSekarang = 3, ?float $hargaPenggantian = 150000): Peminjaman
{
    $anggota = Anggota::factory()->create();
    $peminjaman = Peminjaman::create([
        'anggota_id' => $anggota->id,
        'user_id' => $petugas->id,
        'tanggal_pinjam' => now()->subDays(7),
    ]);

    foreach (range(1, $jumlahEksemplar) as $i) {
        $buku = Buku::factory()->create(['harga_penggantian' => $hargaPenggantian]);
        $eksemplar = Eksemplar::factory()->status('dipinjam')->create(['buku_id' => $buku->id]);
        Detail_Peminjaman::create([
            'peminjaman_id' => $peminjaman->id,
            'eksemplar_id' => $eksemplar->id,
            'tanggal_jatuh_tempo' => now()->addDays($hariJatuhTempoDariSekarang)->endOfDay(),
            'tanggal_dikembalikan' => null,
        ]);
    }

    return $peminjaman->load(['anggota', 'detailPeminjaman.eksemplar']);
}

it('menyimpan beberapa kewajiban denda pada satu detail peminjaman', function () {
    $peminjaman = buatTransaksiAktif($this->petugas, jumlahEksemplar: 1);
    $detail = $peminjaman->detailPeminjaman->firstOrFail();

    Denda::create([
        'detail_peminjaman_id' => $detail->id,
        'user_id' => $this->petugas->id,
        'jenis' => Denda::JENIS_KETERLAMBATAN,
        'jumlah_denda' => 2000,
    ]);

    Denda::create([
        'detail_peminjaman_id' => $detail->id,
        'user_id' => $this->petugas->id,
        'jenis' => Denda::JENIS_KERUSAKAN,
        'tingkat_kerusakan' => Denda::TINGKAT_RINGAN,
        'persentase' => 25,
        'nilai_dasar' => 100000,
        'jumlah_denda' => 25000,
    ]);

    expect($detail->dendas()->count())->toBe(2)
        ->and($detail->dendas()->where('jenis', Denda::JENIS_KERUSAKAN)->firstOrFail()->persentase)
        ->toBe('25.00');

    expect(fn () => Denda::create([
        'detail_peminjaman_id' => $detail->id,
        'user_id' => $this->petugas->id,
        'jenis' => Denda::JENIS_KERUSAKAN,
        'jumlah_denda' => 1000,
    ]))->toThrow(QueryException::class);
});

it('memfilter daftar peminjaman aktif berdasarkan pencarian', function () {
    $peminjamanA = buatTransaksiAktif($this->petugas, jumlahEksemplar: 1);
    $peminjamanA->anggota->update(['nama' => 'Pencarian Unik']);

    $peminjamanB = buatTransaksiAktif($this->petugas, jumlahEksemplar: 1);
    $peminjamanB->anggota->update(['nama' => 'Orang Lain']);

    $this->actingAs($this->petugas);

    Livewire::test('pages::petugas.pengembalian.index')
        ->set('search', 'Pencarian Unik')
        ->assertSee($peminjamanA->nomorTransaksi())
        ->assertDontSee($peminjamanB->nomorTransaksi());
});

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
        ->set("kondisiDetails.{$d2->id}", 'rusak_sedang')
        ->set("kondisiDetails.{$d3->id}", 'hilang')
        ->call('prosesPengembalian')
        ->assertHasNoErrors();

    expect($d1->eksemplar->fresh()->status)->toBe('tersedia')
        ->and($d2->eksemplar->fresh()->status)->toBe('rusak')
        ->and($d3->eksemplar->fresh()->status)->toBe('hilang')
        ->and($d2->dendas()->where('jenis', Denda::JENIS_KERUSAKAN)->firstOrFail()->jumlah_denda)->toBe('75000.00')
        ->and($d3->dendas()->where('jenis', Denda::JENIS_KEHILANGAN)->firstOrFail()->jumlah_denda)->toBe('150000.00')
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

it('menghitung kompensasi sesuai tingkat kerusakan dan menyimpan snapshot', function () {
    $peminjaman = buatTransaksiAktif($this->petugas, jumlahEksemplar: 3, hariJatuhTempoDariSekarang: 2, hargaPenggantian: 100000);
    [$d1, $d2, $d3] = $peminjaman->detailPeminjaman->all();

    $hasil = app(ReturnService::class)->prosesPengembalian($peminjaman->id, [
        $d1->id => 'rusak_ringan',
        $d2->id => 'rusak_sedang',
        $d3->id => 'rusak_berat',
    ], $this->petugas->id);

    $ringan = $d1->dendas()->where('jenis', Denda::JENIS_KERUSAKAN)->firstOrFail();
    $sedang = $d2->dendas()->where('jenis', Denda::JENIS_KERUSAKAN)->firstOrFail();
    $berat = $d3->dendas()->where('jenis', Denda::JENIS_KERUSAKAN)->firstOrFail();

    expect($hasil['total_kompensasi'])->toBe(150000)
        ->and($hasil['total_keterlambatan'])->toBe(0)
        ->and((float) $ringan->jumlah_denda)->toBe(25000.0)
        ->and($ringan->tingkat_kerusakan)->toBe('ringan')
        ->and((float) $ringan->persentase)->toBe(25.0)
        ->and((float) $ringan->nilai_dasar)->toBe(100000.0)
        ->and((float) $sedang->jumlah_denda)->toBe(50000.0)
        ->and((float) $berat->jumlah_denda)->toBe(75000.0)
        ->and($d1->eksemplar->fresh()->status)->toBe('rusak')
        ->and($peminjaman->anggota->fresh()->hasUnpaidDenda())->toBeTrue();
});

it('menghitung kompensasi kehilangan sebesar 100 persen harga penggantian', function () {
    $peminjaman = buatTransaksiAktif($this->petugas, jumlahEksemplar: 1, hariJatuhTempoDariSekarang: 2, hargaPenggantian: 200000);
    $detail = $peminjaman->detailPeminjaman->firstOrFail();

    $hasil = app(ReturnService::class)->prosesPengembalian(
        $peminjaman->id,
        [$detail->id => 'hilang'],
        $this->petugas->id,
    );

    $denda = $detail->dendas()->where('jenis', Denda::JENIS_KEHILANGAN)->firstOrFail();

    expect($hasil['total_kompensasi'])->toBe(200000)
        ->and($denda->tingkat_kerusakan)->toBeNull()
        ->and((float) $denda->persentase)->toBe(100.0)
        ->and((float) $denda->nilai_dasar)->toBe(200000.0)
        ->and((float) $denda->jumlah_denda)->toBe(200000.0);
});

it('mencatat denda keterlambatan dan kompensasi kerusakan secara terpisah', function () {
    $peminjaman = buatTransaksiAktif($this->petugas, jumlahEksemplar: 1, hariJatuhTempoDariSekarang: -2, hargaPenggantian: 100000);
    $detail = $peminjaman->detailPeminjaman->firstOrFail();

    $hasil = app(ReturnService::class)->prosesPengembalian(
        $peminjaman->id,
        [$detail->id => 'rusak_ringan'],
        $this->petugas->id,
    );

    expect($detail->dendas()->count())->toBe(2)
        ->and($hasil['total_keterlambatan'])->toBe(2000)
        ->and($hasil['total_kompensasi'])->toBe(25000)
        ->and($hasil['total_denda'])->toBe(27000)
        ->and($detail->dendas()->where('jenis', Denda::JENIS_KETERLAMBATAN)->firstOrFail()->nilai_dasar)->toBeNull()
        ->and((float) $detail->dendas()->where('jenis', Denda::JENIS_KERUSAKAN)->firstOrFail()->persentase)->toBe(25.0);
});

it('mencatat denda keterlambatan dan kompensasi kehilangan secara terpisah', function () {
    $peminjaman = buatTransaksiAktif($this->petugas, jumlahEksemplar: 1, hariJatuhTempoDariSekarang: -1, hargaPenggantian: 100000);
    $detail = $peminjaman->detailPeminjaman->firstOrFail();

    $hasil = app(ReturnService::class)->prosesPengembalian(
        $peminjaman->id,
        [$detail->id => 'hilang'],
        $this->petugas->id,
    );

    expect($detail->dendas()->count())->toBe(2)
        ->and($hasil['total_keterlambatan'])->toBe(1000)
        ->and($hasil['total_kompensasi'])->toBe(100000)
        ->and($hasil['total_denda'])->toBe(101000);
});

it('tidak mengubah nominal kompensasi lama setelah harga atau persentase diubah', function () {
    $peminjaman = buatTransaksiAktif($this->petugas, jumlahEksemplar: 1, hariJatuhTempoDariSekarang: 2, hargaPenggantian: 100000);
    $detail = $peminjaman->detailPeminjaman->firstOrFail();

    app(ReturnService::class)->prosesPengembalian($peminjaman->id, [$detail->id => 'rusak_ringan'], $this->petugas->id);

    $denda = $detail->dendas()->where('jenis', Denda::JENIS_KERUSAKAN)->firstOrFail();

    $detail->eksemplar->buku->update(['harga_penggantian' => 500000]);
    $this->pengaturan->update(['persentase_rusak_ringan' => 80]);

    $denda->refresh();

    expect((float) $denda->jumlah_denda)->toBe(25000.0)
        ->and((float) $denda->nilai_dasar)->toBe(100000.0)
        ->and((float) $denda->persentase)->toBe(25.0);
});

it('menolak kompensasi jika harga penggantian belum diatur', function () {
    $peminjaman = buatTransaksiAktif($this->petugas, jumlahEksemplar: 1, hariJatuhTempoDariSekarang: 2, hargaPenggantian: null);
    $detail = $peminjaman->detailPeminjaman->firstOrFail();

    expect(fn () => app(ReturnService::class)->prosesPengembalian(
        $peminjaman->id,
        [$detail->id => 'rusak_ringan'],
        $this->petugas->id,
    ))->toThrow(DomainException::class, 'Harga penggantian buku belum diatur. Lengkapi data buku sebelum memproses kompensasi.');

    expect($detail->fresh()->tanggal_dikembalikan)->toBeNull()
        ->and($detail->eksemplar->fresh()->status)->toBe('dipinjam')
        ->and($detail->dendas()->count())->toBe(0);
});

it('menolak kompensasi jika persentase kerusakan belum diatur', function () {
    $this->pengaturan->update(['persentase_rusak_sedang' => null]);
    $peminjaman = buatTransaksiAktif($this->petugas, jumlahEksemplar: 1, hariJatuhTempoDariSekarang: 2, hargaPenggantian: 100000);
    $detail = $peminjaman->detailPeminjaman->firstOrFail();

    expect(fn () => app(ReturnService::class)->prosesPengembalian(
        $peminjaman->id,
        [$detail->id => 'rusak_sedang'],
        $this->petugas->id,
    ))->toThrow(DomainException::class);

    expect($detail->fresh()->tanggal_dikembalikan)->toBeNull()
        ->and($detail->dendas()->count())->toBe(0);
});

it('menolak kompensasi kerusakan jika persentase diatur nol', function () {
    $this->pengaturan->update(['persentase_rusak_ringan' => 0]);
    $peminjaman = buatTransaksiAktif($this->petugas, jumlahEksemplar: 1, hariJatuhTempoDariSekarang: 2, hargaPenggantian: 100000);
    $detail = $peminjaman->detailPeminjaman->firstOrFail();

    expect(fn () => app(ReturnService::class)->prosesPengembalian(
        $peminjaman->id,
        [$detail->id => 'rusak_ringan'],
        $this->petugas->id,
    ))->toThrow(DomainException::class);

    expect($detail->fresh()->tanggal_dikembalikan)->toBeNull()
        ->and($detail->eksemplar->fresh()->status)->toBe('dipinjam')
        ->and($detail->dendas()->count())->toBe(0);
});

it('menolak kompensasi jika hasil perhitungan dibulatkan menjadi nol', function () {
    $this->pengaturan->update(['persentase_rusak_ringan' => 1]);
    $peminjaman = buatTransaksiAktif($this->petugas, jumlahEksemplar: 1, hariJatuhTempoDariSekarang: 2, hargaPenggantian: 0.01);
    $detail = $peminjaman->detailPeminjaman->firstOrFail();

    expect(fn () => app(ReturnService::class)->prosesPengembalian(
        $peminjaman->id,
        [$detail->id => 'rusak_ringan'],
        $this->petugas->id,
    ))->toThrow(DomainException::class, 'Nilai kompensasi tidak boleh nol. Periksa harga penggantian dan persentase kerusakan.');

    expect($detail->fresh()->tanggal_dikembalikan)->toBeNull()
        ->and($detail->eksemplar->fresh()->status)->toBe('dipinjam')
        ->and($detail->dendas()->count())->toBe(0);
});

it('tidak mengembalikan status fisik eksemplar setelah kompensasi dibayar', function () {
    $peminjaman = buatTransaksiAktif($this->petugas, jumlahEksemplar: 1, hariJatuhTempoDariSekarang: 2, hargaPenggantian: 100000);
    $detail = $peminjaman->detailPeminjaman->firstOrFail();

    app(ReturnService::class)->prosesPengembalian($peminjaman->id, [$detail->id => 'rusak_berat'], $this->petugas->id);
    $denda = $detail->dendas()->where('jenis', Denda::JENIS_KERUSAKAN)->firstOrFail();

    app(ReturnService::class)->bayarDenda($denda->id, $this->petugas->id);

    expect($denda->fresh()->isLunas())->toBeTrue()
        ->and($detail->eksemplar->fresh()->status)->toBe('rusak');
});

it('tidak menghitung kompensasi untuk kondisi baik', function () {
    $peminjaman = buatTransaksiAktif($this->petugas, jumlahEksemplar: 1, hariJatuhTempoDariSekarang: 2);

    $kompensasi = app(CompensationService::class)->hitung('baik', '100000', $this->pengaturan);

    expect($kompensasi)->toBeNull();
    expect($peminjaman->detailPeminjaman)->toHaveCount(1);
});

it('menampilkan estimasi kompensasi pada panel pengembalian', function () {
    $peminjaman = buatTransaksiAktif($this->petugas, jumlahEksemplar: 1, hariJatuhTempoDariSekarang: 2, hargaPenggantian: 100000);
    $detail = $peminjaman->detailPeminjaman->firstOrFail();

    $this->actingAs($this->petugas);

    Livewire::test('pages::petugas.pengembalian.index')
        ->call('pilihTransaksi', $peminjaman->id)
        ->set("kondisiDetails.{$detail->id}", 'rusak_sedang')
        ->assertSee('Rp50.000')
        ->assertDontSee('Harga penggantian buku belum diatur');
});
