<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

it('menampilkan hanya akun petugas pada daftar', function () {
    $petugas = User::factory()->petugas()->create(['nama' => 'Petugas Terlihat']);

    $this->actingAs($this->admin);

    Livewire::test('pages::admin.pengguna.index')
        ->assertSee('Petugas Terlihat')
        ->assertDontSee($this->admin->nama_pengguna);
});

it('membuat akun petugas dengan role petugas dan password ter-hash', function () {
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.pengguna.index')
        ->set('nama', 'Petugas Baru')
        ->set('nama_pengguna', 'petugas_baru')
        ->set('password', 'RahasiaBaru123!')
        ->set('password_confirmation', 'RahasiaBaru123!')
        ->call('save')
        ->assertHasNoErrors();

    $user = User::where('nama_pengguna', 'petugas_baru')->firstOrFail();

    expect($user->role)->toBe('petugas')
        ->and($user->is_active)->toBeTrue()
        ->and($user->password)->not->toBe('RahasiaBaru123!')
        ->and(Hash::check('RahasiaBaru123!', $user->password))->toBeTrue();
});

it('menolak username yang sudah dipakai', function () {
    User::factory()->create(['nama_pengguna' => 'dipakai']);
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.pengguna.index')
        ->set('nama', 'Lain')
        ->set('nama_pengguna', 'dipakai')
        ->set('password', 'RahasiaBaru123!')
        ->set('password_confirmation', 'RahasiaBaru123!')
        ->call('save')
        ->assertHasErrors(['nama_pengguna']);
});

it('mengubah nama dan username tanpa mengubah password', function () {
    $petugas = User::factory()->petugas()->create();
    $hashLama = $petugas->password;
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.pengguna.index')
        ->call('edit', $petugas->id)
        ->set('nama', 'Nama Diubah')
        ->set('nama_pengguna', 'username_baru')
        ->call('save')
        ->assertHasNoErrors();

    $petugas->refresh();

    expect($petugas->nama)->toBe('Nama Diubah')
        ->and($petugas->nama_pengguna)->toBe('username_baru')
        ->and($petugas->password)->toBe($hashLama);
});

it('mengubah password lewat form khusus', function () {
    $petugas = User::factory()->petugas()->create();
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.pengguna.index')
        ->call('editPassword', $petugas->id)
        ->set('password', 'PasswordBaru456!')
        ->set('password_confirmation', 'PasswordBaru456!')
        ->call('savePassword')
        ->assertHasNoErrors()
        ->assertSet('password', '')
        ->assertSet('password_confirmation', '');

    expect(Hash::check('PasswordBaru456!', $petugas->fresh()->password))->toBeTrue();
});

it('menonaktifkan dan mengaktifkan kembali petugas', function () {
    $petugas = User::factory()->petugas()->create();
    $this->actingAs($this->admin);

    $test = Livewire::test('pages::admin.pengguna.index')
        ->call('toggleActive', $petugas->id);

    expect($petugas->fresh()->is_active)->toBeFalse();

    $test->call('toggleActive', $petugas->id);

    expect($petugas->fresh()->is_active)->toBeTrue();
});

it('tidak dapat menonaktifkan akun admin sendiri maupun akun admin lain', function () {
    $adminLain = User::factory()->admin()->create();
    $this->actingAs($this->admin);

    $test = Livewire::test('pages::admin.pengguna.index')
        ->call('toggleActive', $this->admin->id);

    expect($this->admin->fresh()->is_active)->toBeTrue();

    $test->call('toggleActive', $adminLain->id)->assertNotFound();

    expect($adminLain->fresh()->is_active)->toBeTrue();
});

it('tidak dapat mengedit akun admin lewat manipulasi id', function () {
    $adminLain = User::factory()->admin()->create();
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.pengguna.index')
        ->call('edit', $adminLain->id)
        ->assertNotFound();
});

it('menolak action Livewire dari petugas', function () {
    $petugas = User::factory()->petugas()->create();
    $target = User::factory()->petugas()->create();
    $this->actingAs($petugas);

    Livewire::test('pages::admin.pengguna.index')
        ->call('toggleActive', $target->id)
        ->assertForbidden();

    expect($target->fresh()->is_active)->toBeTrue();
});

it('menghapus session database milik petugas yang dinonaktifkan', function () {
    config(['session.driver' => 'database']);

    $petugas = User::factory()->petugas()->create();
    DB::table('sessions')->insert([
        'id' => 'sesi-petugas',
        'user_id' => $petugas->id,
        'payload' => 'x',
        'last_activity' => time(),
    ]);
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.pengguna.index')->call('toggleActive', $petugas->id);

    expect(DB::table('sessions')->where('id', 'sesi-petugas')->exists())->toBeFalse();
});
