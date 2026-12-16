<?php

use App\Models\Anggota;
use App\Models\Buku;
use App\Models\Denda;
use App\Models\Detail_Peminjaman;
use App\Models\Eksemplar;
use App\Models\Peminjaman;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->petugas = User::factory()->petugas()->create();
});

it('mengizinkan admin membuka dashboard dan laporan', function () {
    $this->actingAs($this->admin)->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Buka menu navigasi')
        ->assertSee('aria-current="page"', false);
    $this->actingAs($this->admin)->get(route('admin.laporan.index'))->assertOk();
});

it('menggunakan locale Indonesia dan timezone Asia/Jakarta', function () {
    expect(config('app.locale'))->toBe('id')
        ->and(config('app.timezone'))->toBe('Asia/Jakarta')
        ->and(now()->timezoneName)->toBe('Asia/Jakarta')
        ->and(now()->translatedFormat('F'))->toBe('Desember');
});

it('menolak petugas dan tamu mengakses dashboard serta laporan', function () {
    $rutes = ['admin.dashboard', 'admin.laporan.index'];

    foreach ($rutes as $rute) {
        $this->actingAs($this->petugas)->get(route($rute))->assertForbidden();
        auth()->logout();
        $this->get(route($rute))->assertRedirect(route('login'));
    }
});

it('menampilkan statistik admin yang akurat dan menghitung seluruh jenis denda', function () {
    $bukuA = Buku::factory()->create();
    $bukuB = Buku::factory()->create();
    $tersedia = Eksemplar::factory()->create(['buku_id' => $bukuA->id, 'status' => 'tersedia']);
    $dipinjam = Eksemplar::factory()->create(['buku_id' => $bukuA->id, 'status' => 'dipinjam']);
    $terlambat = Eksemplar::factory()->create(['buku_id' => $bukuB->id, 'status' => 'dipinjam']);

    $anggotaA = Anggota::factory()->create();
    $anggotaB = Anggota::factory()->create();

    $pinjamAktif = Peminjaman::create([
        'anggota_id' => $anggotaA->id,
        'user_id' => $this->petugas->id,
        'tanggal_pinjam' => now()->subDays(2),
    ]);
    Detail_Peminjaman::create([
        'peminjaman_id' => $pinjamAktif->id,
        'eksemplar_id' => $dipinjam->id,
        'tanggal_jatuh_tempo' => now()->addDays(4)->endOfDay(),
    ]);

    $pinjamTelat = Peminjaman::create([
        'anggota_id' => $anggotaB->id,
        'user_id' => $this->petugas->id,
        'tanggal_pinjam' => now()->subDays(10),
    ]);
    $detailTelat = Detail_Peminjaman::create([
        'peminjaman_id' => $pinjamTelat->id,
        'eksemplar_id' => $terlambat->id,
        'tanggal_jatuh_tempo' => now()->subDays(2)->endOfDay(),
    ]);

    $pinjamSelesai = Peminjaman::create([
        'anggota_id' => $anggotaA->id,
        'user_id' => $this->petugas->id,
        'tanggal_pinjam' => now()->subDays(5),
    ]);
    $detailSelesai = Detail_Peminjaman::create([
        'peminjaman_id' => $pinjamSelesai->id,
        'eksemplar_id' => $tersedia->id,
        'tanggal_jatuh_tempo' => now()->subDay()->endOfDay(),
        'tanggal_dikembalikan' => now(),
    ]);

    Denda::create([
        'detail_peminjaman_id' => $detailSelesai->id,
        'user_id' => $this->petugas->id,
        'jenis' => Denda::JENIS_KETERLAMBATAN,
        'jumlah_denda' => 3000,
    ]);
    Denda::create([
        'detail_peminjaman_id' => $detailSelesai->id,
        'user_id' => $this->petugas->id,
        'jenis' => Denda::JENIS_KERUSAKAN,
        'jumlah_denda' => 25000,
    ]);
    Denda::create([
        'detail_peminjaman_id' => $detailTelat->id,
        'user_id' => $this->petugas->id,
        'jenis' => Denda::JENIS_KEHILANGAN,
        'jumlah_denda' => 100000,
        'tanggal_dibayar' => now(),
    ]);

    $this->actingAs($this->admin);

    Livewire::test('pages::admin.dashboard')
        ->assertOk()
        ->assertViewHas('totalBuku', 2)
        ->assertViewHas('totalEksemplar', 3)
        ->assertViewHas('eksemplarTersedia', 1)
        ->assertViewHas('peminjamanAktif', 2)
        ->assertViewHas('peminjamanTerlambat', 1)
        ->assertViewHas('totalAnggota', 2)
        ->assertViewHas('dendaBelumDibayarCount', 2)
        ->assertViewHas('dendaBelumDibayarNominal', 28000.0)
        ->assertViewHas('dendaKeterlambatanNominal', 3000.0)
        ->assertViewHas('dendaKompensasiNominal', 25000.0)
        ->assertSee($pinjamAktif->nomorTransaksi());
});

it('menghitung ringkasan laporan tanpa duplikasi dan memisahkan lunas serta belum dibayar', function () {
    $anggota = Anggota::factory()->create();
    $eksemplar = Eksemplar::factory()->create();
    $peminjaman = Peminjaman::create([
        'anggota_id' => $anggota->id,
        'user_id' => $this->petugas->id,
        'tanggal_pinjam' => now(),
    ]);
    $detail = Detail_Peminjaman::create([
        'peminjaman_id' => $peminjaman->id,
        'eksemplar_id' => $eksemplar->id,
        'tanggal_jatuh_tempo' => now()->subDay()->endOfDay(),
        'tanggal_dikembalikan' => now(),
    ]);

    Denda::create([
        'detail_peminjaman_id' => $detail->id,
        'user_id' => $this->petugas->id,
        'jenis' => Denda::JENIS_KETERLAMBATAN,
        'jumlah_denda' => 3000,
    ]);
    Denda::create([
        'detail_peminjaman_id' => $detail->id,
        'user_id' => $this->petugas->id,
        'jenis' => Denda::JENIS_KERUSAKAN,
        'jumlah_denda' => 25000,
        'tanggal_dibayar' => now(),
    ]);
    Denda::create([
        'detail_peminjaman_id' => $detail->id,
        'user_id' => $this->petugas->id,
        'jenis' => Denda::JENIS_KEHILANGAN,
        'jumlah_denda' => 100000,
    ]);

    $this->actingAs($this->admin);

    Livewire::test('pages::admin.laporan.index')
        ->assertViewHas('ringkasan', fn ($ringkasan) => $ringkasan['peminjaman'] === 1
            && $ringkasan['eksemplar_dipinjam'] === 1
            && $ringkasan['pengembalian'] === 1
            && $ringkasan['pengembalian_terlambat'] === 1
            && $ringkasan['tagihan'] === 3
            && abs($ringkasan['total'] - 128000) < 0.01
            && abs($ringkasan['lunas'] - 25000) < 0.01
            && abs($ringkasan['belum'] - 103000) < 0.01)
        ->assertSee('Denda Keterlambatan')
        ->assertSee('Kompensasi Kerusakan')
        ->assertSee('Kompensasi Kehilangan');
});

it('menangani rentang tanggal tidak valid tanpa menghitung data', function () {
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.laporan.index')
        ->set('tanggalAwal', now()->toDateString())
        ->set('tanggalAkhir', now()->subDay()->toDateString())
        ->assertSee('Tanggal awal tidak boleh setelah tanggal akhir.')
        ->assertViewHas('ringkasan', fn ($ringkasan) => $ringkasan['total'] === 0.0
            && $ringkasan['tagihan'] === 0);
});
