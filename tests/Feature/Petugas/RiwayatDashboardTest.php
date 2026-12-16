<?php

use App\Models\Anggota;
use App\Models\Denda;
use App\Models\Detail_Peminjaman;
use App\Models\Eksemplar;
use App\Models\Peminjaman;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->petugas = User::factory()->petugas()->create(['nama' => 'Petugas Operasional']);
});

it('menampilkan seluruh statistik operasional yang akurat di dashboard petugas', function () {
    $anggotaAktif = Anggota::factory()->create(['status' => 'aktif']);
    Anggota::factory()->nonaktif()->create();

    $ePinjam = Eksemplar::factory()->status('dipinjam')->create();
    $eTelat = Eksemplar::factory()->status('dipinjam')->create();
    $eKembaliHariIni = Eksemplar::factory()->status('tersedia')->create();

    $trxAktif = Peminjaman::create([
        'anggota_id' => $anggotaAktif->id,
        'user_id' => $this->petugas->id,
        'tanggal_pinjam' => now()->subDays(2),
    ]);
    Detail_Peminjaman::create([
        'peminjaman_id' => $trxAktif->id,
        'eksemplar_id' => $ePinjam->id,
        'tanggal_jatuh_tempo' => now()->addDays(4)->endOfDay(),
        'tanggal_dikembalikan' => null,
    ]);

    $trxTelat = Peminjaman::create([
        'anggota_id' => Anggota::factory()->create()->id,
        'user_id' => $this->petugas->id,
        'tanggal_pinjam' => now()->subDays(10),
    ]);
    Detail_Peminjaman::create([
        'peminjaman_id' => $trxTelat->id,
        'eksemplar_id' => $eTelat->id,
        'tanggal_jatuh_tempo' => now()->subDays(2)->endOfDay(),
        'tanggal_dikembalikan' => null,
    ]);

    $trxSelesai = Peminjaman::create([
        'anggota_id' => Anggota::factory()->create()->id,
        'user_id' => $this->petugas->id,
        'tanggal_pinjam' => now()->subDays(8),
    ]);
    $detailSelesai = Detail_Peminjaman::create([
        'peminjaman_id' => $trxSelesai->id,
        'eksemplar_id' => $eKembaliHariIni->id,
        'tanggal_jatuh_tempo' => now()->subDays(1)->endOfDay(),
        'tanggal_dikembalikan' => now(),
    ]);
    Denda::create([
        'detail_peminjaman_id' => $detailSelesai->id,
        'user_id' => $this->petugas->id,
        'jumlah_denda' => 4000,
        'tanggal_dibayar' => null,
    ]);

    $this->actingAs($this->petugas);

    Livewire::test('pages::petugas.dashboard')
        ->assertOk()
        ->assertViewHas('totalAnggota', 4)
        ->assertViewHas('anggotaAktif', 3)
        ->assertViewHas('peminjamanAktif', 2)
        ->assertViewHas('eksemplarDipinjam', 2)
        ->assertViewHas('pengembalianHariIni', 1)
        ->assertViewHas('peminjamanTerlambat', 1)
        ->assertViewHas('dendaBelumDibayarCount', 1)
        ->assertViewHas('dendaBelumDibayarNominal', 4000.0)
        ->assertSee($trxAktif->nomorTransaksi());
});

it('memfilter riwayat transaksi dan tetap mempertahankan histori setelah anggota atau petugas dinonaktifkan', function () {
    $anggota = Anggota::factory()->create(['nama' => 'Anggota Sejarah']);
    $eksemplar = Eksemplar::factory()->status('tersedia')->create(['kode_eksemplar' => 'EKS-RIWAYAT-1']);

    $peminjaman = Peminjaman::create([
        'anggota_id' => $anggota->id,
        'user_id' => $this->petugas->id,
        'tanggal_pinjam' => now()->subDays(3),
    ]);
    Detail_Peminjaman::create([
        'peminjaman_id' => $peminjaman->id,
        'eksemplar_id' => $eksemplar->id,
        'tanggal_jatuh_tempo' => now()->addDays(4)->endOfDay(),
        'tanggal_dikembalikan' => now(),
    ]);

    $anggota->update(['status' => 'nonaktif']);
    $this->petugas->update(['is_active' => false]);

    $petugasLain = User::factory()->petugas()->create();
    $this->actingAs($petugasLain);

    Livewire::test('pages::petugas.riwayat.index')
        ->set('statusFilter', 'selesai')
        ->set('search', 'Anggota Sejarah')
        ->assertSee($peminjaman->nomorTransaksi())
        ->assertSee('Anggota Sejarah')
        ->assertSee('Petugas Operasional')
        ->call('showDetail', $peminjaman->id)
        ->assertSee('EKS-RIWAYAT-1');
});

it('mencegah admin dan tamu mengakses seluruh halaman dan action petugas', function () {
    $rutes = [
        'petugas.dashboard',
        'petugas.anggota.index',
        'petugas.peminjaman.index',
        'petugas.pengembalian.index',
        'petugas.denda.index',
        'petugas.riwayat.index',
    ];

    foreach ($rutes as $rute) {
        $this->get(route($rute))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->admin()->create())
            ->get(route($rute))
            ->assertForbidden();
        auth()->logout();
    }
});
