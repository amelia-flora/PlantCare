<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/** Akun demo. ID-nya dipakai transaction-service untuk mengisi tanaman contoh. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([[1, 'admin', 'admin'], [2, 'plantlover', 'user']] as [$id, $username, $role]) {
            if (! User::whereKey($id)->orWhere('username', $username)->exists()) {
                (new User)->forceFill([
                    'id' => $id, 'username' => $username, 'password_hash' => '123456', 'role' => $role,
                ])->save();
            }
        }
    }
}
