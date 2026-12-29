<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;

    protected $fillable = ['username', 'password_hash', 'role'];

    protected $hidden = ['password_hash'];

    protected $authPasswordName = 'password_hash';

    protected function casts(): array
    {
        return ['password_hash' => 'hashed']; // Bcrypt
    }

    public function identity(): array
    {
        return ['id' => $this->id, 'username' => $this->username, 'role' => $this->role];
    }
}
