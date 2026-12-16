<?php

use Illuminate\Support\Facades\Route;

Route::livewire('/login', 'pages::auth.login')
    ->middleware('guest')
    ->name('login');

Route::middleware(['auth', 'active'])->group(function () {

    Route::prefix('admin')
        ->name('admin.')
        ->middleware('role:admin')
        ->group(function () {
            Route::livewire('/dashboard', 'pages::admin.dashboard')
                ->name('dashboard');
            Route::livewire('/buku', 'pages::admin.buku.index')
                ->name('buku.index');
            Route::livewire('/eksemplar', 'pages::admin.eksemplar.index')
                ->name('eksemplar.index');
            Route::livewire('/kategori', 'pages::admin.kategori.index')
                ->name('kategori.index');
            Route::livewire('/penerbit', 'pages::admin.penerbit.index')
                ->name('penerbit.index');
            Route::livewire('/rak', 'pages::admin.rak.index')
                ->name('rak.index');
            Route::livewire('/pengguna', 'pages::admin.pengguna.index')
                ->name('pengguna.index');
            Route::livewire('/pengaturan', 'pages::admin.pengaturan.index')
                ->name('pengaturan.index');
            Route::livewire('/laporan', 'pages::admin.laporan.index')
                ->name('laporan.index');
        });

    Route::prefix('petugas')
        ->name('petugas.')
        ->middleware('role:petugas')
        ->group(function () {
            Route::livewire('/dashboard', 'pages::petugas.dashboard')
                ->name('dashboard');
            Route::livewire('/anggota', 'pages::petugas.anggota.index')
                ->name('anggota.index');
            Route::livewire('/peminjaman', 'pages::petugas.peminjaman.index')
                ->name('peminjaman.index');
            Route::livewire('/pengembalian', 'pages::petugas.pengembalian.index')
                ->name('pengembalian.index');
            Route::livewire('/denda', 'pages::petugas.denda.index')
                ->name('denda.index');
            Route::livewire('/riwayat', 'pages::petugas.riwayat.index')
                ->name('riwayat.index');
        });

    Route::get('/', function () {
        return auth()->user()->isAdmin()
            ? redirect()->route('admin.dashboard')
            : redirect()->route('petugas.dashboard');
    })->name('home');
});
