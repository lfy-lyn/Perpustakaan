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
    $this->admin = User::factory()->admin()->create();
});

it('mengizinkan admin membuka halaman pengaturan', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.pengaturan.index'))
        ->assertOk();
});

it('menolak petugas membuka halaman pengaturan', function () {
    $this->actingAs(User::factory()->petugas()->create())
        ->get(route('admin.pengaturan.index'))
        ->assertForbidden();
});

it('mengarahkan tamu dari halaman pengaturan ke login', function () {
    $this->get(route('admin.pengaturan.index'))
        ->assertRedirect(route('login'));
});

it('menolak action simpan pengaturan dari petugas', function () {
    $this->actingAs($this->admin);

    $component = Livewire::test('pages::admin.pengaturan.index');

    $this->actingAs(User::factory()->petugas()->create());

    $component->call('save')->assertForbidden();
});

it('menyimpan konfigurasi pengaturan perpustakaan', function () {
    $pengaturan = PengaturanPerpustakaan::factory()->create();
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.pengaturan.index')
        ->set('maksimal_peminjaman', '5')
        ->set('durasi_peminjaman', '10')
        ->set('denda_per_hari', '2000')
        ->set('hari_sanksi_per_hari_terlambat', '3')
        ->set('persentase_rusak_ringan', '20')
        ->set('persentase_rusak_sedang', '50')
        ->set('persentase_rusak_berat', '80')
        ->call('save')
        ->assertHasNoErrors();

    $pengaturan->refresh();

    expect($pengaturan->maksimal_peminjaman)->toBe(5)
        ->and($pengaturan->durasi_peminjaman)->toBe(10)
        ->and($pengaturan->denda_per_hari)->toBe(2000)
        ->and($pengaturan->hari_sanksi_per_hari_terlambat)->toBe(3)
        ->and($pengaturan->persentase_rusak_ringan)->toBe(20)
        ->and($pengaturan->persentase_rusak_sedang)->toBe(50)
        ->and($pengaturan->persentase_rusak_berat)->toBe(80);
});

it('membuat pengaturan awal jika belum ada', function () {
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.pengaturan.index')
        ->set('maksimal_peminjaman', '4')
        ->set('durasi_peminjaman', '14')
        ->set('denda_per_hari', '1500')
        ->set('hari_sanksi_per_hari_terlambat', '2')
        ->set('persentase_rusak_ringan', '10')
        ->set('persentase_rusak_sedang', '40')
        ->set('persentase_rusak_berat', '90')
        ->call('save')
        ->assertHasNoErrors();

    $pengaturan = PengaturanPerpustakaan::query()->firstOrFail();

    expect($pengaturan->maksimal_peminjaman)->toBe(4)
        ->and($pengaturan->persentase_rusak_berat)->toBe(90);
});

it('menyimpan persentase kosong sebagai null tanpa mengisi nilai default', function () {
    $pengaturan = PengaturanPerpustakaan::factory()->create([
        'persentase_rusak_ringan' => null,
        'persentase_rusak_sedang' => null,
        'persentase_rusak_berat' => null,
    ]);
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.pengaturan.index')
        ->set('maksimal_peminjaman', '6')
        ->set('persentase_rusak_ringan', '')
        ->set('persentase_rusak_sedang', '')
        ->set('persentase_rusak_berat', '')
        ->call('save')
        ->assertHasNoErrors();

    $pengaturan->refresh();

    expect($pengaturan->maksimal_peminjaman)->toBe(6)
        ->and($pengaturan->persentase_rusak_ringan)->toBeNull()
        ->and($pengaturan->persentase_rusak_sedang)->toBeNull()
        ->and($pengaturan->persentase_rusak_berat)->toBeNull();
});

it('memvalidasi persentase kompensasi antara 1 dan 100', function () {
    PengaturanPerpustakaan::factory()->create();
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.pengaturan.index')
        ->set('persentase_rusak_ringan', '101')
        ->call('save')
        ->assertHasErrors(['persentase_rusak_ringan']);

    Livewire::test('pages::admin.pengaturan.index')
        ->set('persentase_rusak_sedang', '-1')
        ->call('save')
        ->assertHasErrors(['persentase_rusak_sedang']);

    Livewire::test('pages::admin.pengaturan.index')
        ->set('persentase_rusak_berat', '0')
        ->call('save')
        ->assertHasErrors(['persentase_rusak_berat']);
});

it('tidak mengubah jatuh tempo dan snapshot tagihan lama saat pengaturan diubah', function () {
    $pengaturan = PengaturanPerpustakaan::factory()->create([
        'denda_per_hari' => 1000,
        'persentase_rusak_ringan' => 25,
    ]);

    $petugas = User::factory()->petugas()->create();
    $anggota = Anggota::factory()->create();
    $peminjaman = Peminjaman::create([
        'anggota_id' => $anggota->id,
        'user_id' => $petugas->id,
        'tanggal_pinjam' => now()->subDays(3),
    ]);
    $detail = Detail_Peminjaman::create([
        'peminjaman_id' => $peminjaman->id,
        'eksemplar_id' => Eksemplar::factory()->create()->id,
        'tanggal_jatuh_tempo' => now()->addDays(2)->startOfDay(),
    ]);
    $denda = Denda::create([
        'detail_peminjaman_id' => $detail->id,
        'user_id' => $petugas->id,
        'jenis' => Denda::JENIS_KETERLAMBATAN,
        'jumlah_denda' => 3000,
    ]);

    $jatuhTempoLama = $detail->tanggal_jatuh_tempo->toDateTimeString();

    $this->actingAs($this->admin);

    Livewire::test('pages::admin.pengaturan.index')
        ->set('denda_per_hari', '5000')
        ->set('persentase_rusak_ringan', '75')
        ->call('save')
        ->assertHasNoErrors();

    expect($pengaturan->fresh()->denda_per_hari)->toBe(5000)
        ->and($detail->fresh()->tanggal_jatuh_tempo->toDateTimeString())->toBe($jatuhTempoLama)
        ->and((float) $denda->fresh()->jumlah_denda)->toBe(3000.0);
});
