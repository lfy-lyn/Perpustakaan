<?php

use App\Models\Anggota;
use App\Models\Peminjaman;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

it('memungkinkan admin login dan diarahkan ke dashboard admin', function () {
    $admin = User::factory()->admin()->create(['nama_pengguna' => 'admin1']);

    Livewire::test('pages::auth.login')
        ->set('nama_pengguna', 'admin1')
        ->set('password', 'password')
        ->call('login')
        ->assertRedirect(route('admin.dashboard'));

    $this->assertAuthenticatedAs($admin);
});

it('memungkinkan petugas login dan diarahkan ke dashboard petugas', function () {
    $petugas = User::factory()->petugas()->create(['nama_pengguna' => 'petugas1']);

    Livewire::test('pages::auth.login')
        ->set('nama_pengguna', 'petugas1')
        ->set('password', 'password')
        ->call('login')
        ->assertRedirect(route('petugas.dashboard'));

    $this->assertAuthenticatedAs($petugas);
});

it('menolak login akun nonaktif', function () {
    User::factory()->nonaktif()->create(['nama_pengguna' => 'mati']);

    Livewire::test('pages::auth.login')
        ->set('nama_pengguna', 'mati')
        ->set('password', 'password')
        ->call('login')
        ->assertHasErrors('nama_pengguna');

    $this->assertGuest();
});

it('membatasi percobaan login yang gagal', function () {
    User::factory()->create(['nama_pengguna' => 'target']);
    RateLimiter::clear('target|127.0.0.1');

    $test = Livewire::test('pages::auth.login')
        ->set('nama_pengguna', 'target')
        ->set('password', 'salah');

    foreach (range(1, 6) as $i) {
        $test->call('login');
    }

    $test->assertHasErrors('nama_pengguna');
    expect(RateLimiter::tooManyAttempts('target|127.0.0.1', 5))->toBeTrue();
});

it('mencegah admin mengakses halaman petugas', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('petugas.dashboard'))
        ->assertForbidden();
});

it('mencegah petugas mengakses halaman admin lewat url langsung', function () {
    $this->actingAs(User::factory()->petugas()->create());

    $this->get(route('admin.dashboard'))->assertForbidden();
    $this->get(route('admin.pengguna.index'))->assertForbidden();
    $this->get(route('admin.kategori.index'))->assertForbidden();
});

it('mengarahkan tamu ke halaman login', function () {
    $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    $this->get(route('petugas.dashboard'))->assertRedirect(route('login'));
});

it('menolak akses lanjutan petugas yang dinonaktifkan dan mengakhiri session', function () {
    $petugas = User::factory()->petugas()->create();

    $this->actingAs($petugas)->get(route('petugas.dashboard'))->assertOk();

    $petugas->update(['is_active' => false]);

    $this->get(route('petugas.dashboard'))->assertRedirect(route('login'));

    $this->assertGuest();
});

it('menampilkan menu sidebar sesuai role', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.dashboard'))
        ->assertSee('Kelola Pengguna')
        ->assertSee('Laporan')
        ->assertDontSee('Riwayat Transaksi')
        ->assertDontSee('Pengembalian');

    $this->actingAs(User::factory()->petugas()->create())
        ->get(route('petugas.dashboard'))
        ->assertSee('Riwayat Transaksi')
        ->assertSee('Pengembalian')
        ->assertDontSee('Kelola Pengguna')
        ->assertDontSee('Laporan');
});

it('tidak menampilkan password di halaman dan menyembunyikannya di serialisasi model', function () {
    $admin = User::factory()->admin()->create();

    expect($admin->toArray())->not->toHaveKey('password')
        ->and($admin->toArray())->not->toHaveKey('remember_token');
});

it('tetap menampilkan identitas petugas pada histori setelah dinonaktifkan', function () {
    $petugas = User::factory()->petugas()->create(['nama' => 'Siti Petugas']);
    $anggota = Anggota::create([
        'no_anggota' => 'A-001',
        'nama' => 'Budi',
        'tanggal_daftar' => now()->toDateString(),
    ]);
    $peminjaman = Peminjaman::create([
        'user_id' => $petugas->id,
        'anggota_id' => $anggota->id,
        'tanggal_pinjam' => now(),
    ]);

    $petugas->update(['is_active' => false]);

    expect($peminjaman->fresh()->user->nama)->toBe('Siti Petugas');
});

it('menolak penghapusan permanen akun yang memiliki histori transaksi', function () {
    $petugas = User::factory()->petugas()->create();
    $anggota = Anggota::create([
        'no_anggota' => 'A-002',
        'nama' => 'Ani',
        'tanggal_daftar' => now()->toDateString(),
    ]);
    Peminjaman::create([
        'user_id' => $petugas->id,
        'anggota_id' => $anggota->id,
        'tanggal_pinjam' => now(),
    ]);

    expect(fn () => $petugas->delete())->toThrow(LogicException::class);
    expect(User::find($petugas->id))->not->toBeNull();
});

it('logout mengakhiri session pengguna', function () {
    $petugas = User::factory()->petugas()->create();
    $this->actingAs($petugas);

    Livewire::test('logout-button')
        ->call('logout')
        ->assertRedirect(route('login'));

    $this->assertGuest();
});
