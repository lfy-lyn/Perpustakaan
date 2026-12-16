<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            [
                'nama' => 'Administrator',
                'nama_pengguna' => 'admin',
                'password' => 'Admin123!',
                'role' => 'admin',
            ],
            [
                'nama' => 'Pengurus Perpustakaan',
                'nama_pengguna' => 'pengurus',
                'password' => 'Pengurus123!',
                'role' => 'petugas',
            ],
        ];

        foreach ($users as $user) {
            User::firstOrCreate(
                ['nama_pengguna' => $user['nama_pengguna']],
                [
                    'nama' => $user['nama'],
                    'password' => Hash::make($user['password']),
                    'role' => $user['role'],
                    'is_active' => true,
                ]
            );
        }
    }
}
