<?php

use App\Models\Anggota;
use App\Models\Peminjaman;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->petugas = User::factory()->petugas()->create();
});

it('mengizinkan petugas mengakses halaman data anggota dan menolak admin serta tamu', function () {
    $this->get(route('petugas.anggota.index'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('petugas.anggota.index'))
        ->assertForbidden();

    $this->actingAs($this->petugas)
        ->get(route('petugas.anggota.index'))
        ->assertOk();
});

it('menolak action data anggota dari admin', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::petugas.anggota.index')
        ->call('create')
        ->assertForbidden();
});

it('berhasil menambahkan anggota baru', function () {
    $this->actingAs($this->petugas);

    Livewire::test('pages::petugas.anggota.index')
        ->call('create')
        ->set('no_anggota', 'AGT-1001')
        ->set('nama', 'Budi Santoso')
        ->set('alamat', 'Jl. Merdeka No. 10')
        ->set('no_telp', '081234567890')
        ->set('tanggal_daftar', now()->toDateString())
        ->set('status', 'aktif')
        ->call('save')
        ->assertHasNoErrors();

    $anggota = Anggota::where('no_anggota', 'AGT-1001')->firstOrFail();

    expect($anggota->nama)->toBe('Budi Santoso')
        ->and($anggota->status)->toBe('aktif');
});

it('menolak nomor anggota duplikat', function () {
    Anggota::factory()->create(['no_anggota' => 'AGT-DUPLIKAT']);
    $this->actingAs($this->petugas);

    Livewire::test('pages::petugas.anggota.index')
        ->call('create')
        ->set('no_anggota', 'AGT-DUPLIKAT')
        ->set('nama', 'Siti Aminah')
        ->set('tanggal_daftar', now()->toDateString())
        ->call('save')
        ->assertHasErrors(['no_anggota']);

    expect(Anggota::where('no_anggota', 'AGT-DUPLIKAT')->count())->toBe(1);
});

it('mengubah data anggota, mencari, dan mengubah status aktif/nonaktif', function () {
    $anggota = Anggota::factory()->create([
        'no_anggota' => 'AGT-2001',
        'nama' => 'Nama Awal',
        'status' => 'aktif',
    ]);
    $this->actingAs($this->petugas);

    Livewire::test('pages::petugas.anggota.index')
        ->call('edit', $anggota->id)
        ->set('nama', 'Nama Diperbarui')
        ->call('save')
        ->assertHasNoErrors()
        ->call('toggleStatus', $anggota->id)
        ->set('search', 'Diperbarui')
        ->assertSee('Nama Diperbarui');

    $anggota->refresh();

    expect($anggota->nama)->toBe('Nama Diperbarui')
        ->and($anggota->status)->toBe('nonaktif');
});

it('menolak penghapusan permanen anggota yang memiliki histori transaksi', function () {
    $anggota = Anggota::factory()->create();
    Peminjaman::create([
        'anggota_id' => $anggota->id,
        'user_id' => $this->petugas->id,
        'tanggal_pinjam' => now(),
    ]);

    $this->actingAs($this->petugas);

    Livewire::test('pages::petugas.anggota.index')
        ->call('delete', $anggota->id);

    expect(Anggota::find($anggota->id))->not->toBeNull();
    expect(fn () => $anggota->delete())->toThrow(LogicException::class);
});

it('menghapus anggota yang tidak memiliki histori transaksi dan menampilkan detail riwayat', function () {
    $tanpaHistori = Anggota::factory()->create();
    $denganHistori = Anggota::factory()->create(['nama' => 'Anggota Histori']);
    Peminjaman::create([
        'anggota_id' => $denganHistori->id,
        'user_id' => $this->petugas->id,
        'tanggal_pinjam' => now(),
    ]);

    $this->actingAs($this->petugas);

    Livewire::test('pages::petugas.anggota.index')
        ->call('delete', $tanpaHistori->id)
        ->call('showDetail', $denganHistori->id)
        ->assertSee('Anggota Histori')
        ->assertSee('TRX-');

    expect(Anggota::find($tanpaHistori->id))->toBeNull();
});
