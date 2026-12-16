<?php

use App\Models\Anggota;
use App\Models\Denda;
use App\Models\Detail_Peminjaman;
use App\Models\Eksemplar;
use App\Models\Peminjaman;
use App\Models\PengaturanPerpustakaan;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->petugas = User::factory()->petugas()->create();
    $this->pengaturan = PengaturanPerpustakaan::factory()->create([
        'maksimal_peminjaman' => 2,
        'durasi_peminjaman' => 7,
        'denda_per_hari' => 1000,
        'hari_sanksi_per_hari_terlambat' => 2,
    ]);
});

it('menolak peminjaman untuk anggota nonaktif', function () {
    $anggota = Anggota::factory()->nonaktif()->create();
    $eksemplar = Eksemplar::factory()->create();
    $this->actingAs($this->petugas);

    Livewire::test('pages::petugas.peminjaman.index')
        ->call('selectAnggota', $anggota->id)
        ->call('addEksemplar', $eksemplar->id)
        ->assertSet('selectedEksemplarIds', [])
        ->call('submitPeminjaman');

    expect(Peminjaman::count())->toBe(0)
        ->and($eksemplar->fresh()->status)->toBe('tersedia');
});

it('menolak peminjaman untuk anggota yang sedang diblokir', function () {
    $anggota = Anggota::factory()->diblokir(5)->create();
    $eksemplar = Eksemplar::factory()->create();
    $this->actingAs($this->petugas);

    Livewire::test('pages::petugas.peminjaman.index')
        ->call('selectAnggota', $anggota->id)
        ->call('addEksemplar', $eksemplar->id)
        ->assertSet('selectedEksemplarIds', [])
        ->call('submitPeminjaman');

    expect(Peminjaman::count())->toBe(0)
        ->and($eksemplar->fresh()->status)->toBe('tersedia');
});

it('menolak peminjaman untuk anggota yang memiliki denda belum dibayar meskipun blokir sudah berakhir', function () {
    $anggota = Anggota::factory()->create([
        'diblokir_sampai' => now()->subDay()->toDateString(),
    ]);

    $pinjamLama = Peminjaman::create([
        'anggota_id' => $anggota->id,
        'user_id' => $this->petugas->id,
        'tanggal_pinjam' => now()->subDays(10),
    ]);
    $detailLama = Detail_Peminjaman::create([
        'peminjaman_id' => $pinjamLama->id,
        'eksemplar_id' => Eksemplar::factory()->create()->id,
        'tanggal_jatuh_tempo' => now()->subDays(3),
        'tanggal_dikembalikan' => now()->subDay(),
    ]);
    Denda::create([
        'detail_peminjaman_id' => $detailLama->id,
        'user_id' => $this->petugas->id,
        'jumlah_denda' => 2000,
        'tanggal_dibayar' => null,
    ]);

    $eksemplarBaru = Eksemplar::factory()->create();
    $this->actingAs($this->petugas);

    Livewire::test('pages::petugas.peminjaman.index')
        ->call('selectAnggota', $anggota->id)
        ->call('addEksemplar', $eksemplarBaru->id)
        ->assertSet('selectedEksemplarIds', []);

    expect(Peminjaman::count())->toBe(1)
        ->and($eksemplarBaru->fresh()->status)->toBe('tersedia');
});

it('menolak peminjaman jika anggota masih memiliki pinjaman aktif yang belum selesai', function () {
    $anggota = Anggota::factory()->create();
    $eksemplarDipinjam = Eksemplar::factory()->status('dipinjam')->create();

    $pinjamLama = Peminjaman::create([
        'anggota_id' => $anggota->id,
        'user_id' => $this->petugas->id,
        'tanggal_pinjam' => now()->subDays(2),
    ]);
    Detail_Peminjaman::create([
        'peminjaman_id' => $pinjamLama->id,
        'eksemplar_id' => $eksemplarDipinjam->id,
        'tanggal_jatuh_tempo' => now()->addDays(5),
        'tanggal_dikembalikan' => null,
    ]);

    $eksemplarBaru = Eksemplar::factory()->create();
    $this->actingAs($this->petugas);

    Livewire::test('pages::petugas.peminjaman.index')
        ->call('selectAnggota', $anggota->id)
        ->call('addEksemplar', $eksemplarBaru->id)
        ->assertSet('selectedEksemplarIds', []);

    expect(Peminjaman::count())->toBe(1)
        ->and($eksemplarBaru->fresh()->status)->toBe('tersedia');
});

it('menolak eksemplar tidak tersedia untuk dipinjam', function () {
    $anggota = Anggota::factory()->create();
    $rusak = Eksemplar::factory()->status('rusak')->create();
    $dipinjam = Eksemplar::factory()->status('dipinjam')->create();
    $hilang = Eksemplar::factory()->status('hilang')->create();
    $this->actingAs($this->petugas);

    Livewire::test('pages::petugas.peminjaman.index')
        ->call('selectAnggota', $anggota->id)
        ->call('addEksemplar', $rusak->id)
        ->call('addEksemplar', $dipinjam->id)
        ->call('addEksemplar', $hilang->id)
        ->assertSet('selectedEksemplarIds', []);
});

it('menerapkan batas maksimal peminjaman sesuai pengaturan', function () {
    $anggota = Anggota::factory()->create();
    $e1 = Eksemplar::factory()->create();
    $e2 = Eksemplar::factory()->create();
    $e3 = Eksemplar::factory()->create();
    $this->actingAs($this->petugas);

    Livewire::test('pages::petugas.peminjaman.index')
        ->call('selectAnggota', $anggota->id)
        ->call('addEksemplar', $e1->id)
        ->call('addEksemplar', $e2->id)
        ->call('addEksemplar', $e3->id)
        ->assertSet('selectedEksemplarIds', [$e1->id, $e2->id]);
});

it('menyimpan transaksi peminjaman, mengubah status eksemplar menjadi dipinjam, dan menjaga snapshot jatuh tempo', function () {
    $anggota = Anggota::factory()->create();
    $e1 = Eksemplar::factory()->create();
    $e2 = Eksemplar::factory()->create();
    $this->actingAs($this->petugas);

    Livewire::test('pages::petugas.peminjaman.index')
        ->call('selectAnggota', $anggota->id)
        ->call('addEksemplar', $e1->id)
        ->call('addEksemplar', $e2->id)
        ->call('submitPeminjaman')
        ->assertHasNoErrors();

    $peminjaman = Peminjaman::with('detailPeminjaman')->firstOrFail();
    $jatuhTempoAwal = $peminjaman->detailPeminjaman->first()->tanggal_jatuh_tempo->toDateTimeString();

    expect($peminjaman->anggota_id)->toBe($anggota->id)
        ->and($peminjaman->user_id)->toBe($this->petugas->id)
        ->and($peminjaman->detailPeminjaman)->toHaveCount(2)
        ->and($e1->fresh()->status)->toBe('dipinjam')
        ->and($e2->fresh()->status)->toBe('dipinjam');

    // Mengubah pengaturan tidak boleh mengubah jatuh tempo transaksi lama
    $this->pengaturan->update(['durasi_peminjaman' => 30]);

    expect($peminjaman->fresh()->detailPeminjaman->first()->tanggal_jatuh_tempo->toDateTimeString())
        ->toBe($jatuhTempoAwal);
});
