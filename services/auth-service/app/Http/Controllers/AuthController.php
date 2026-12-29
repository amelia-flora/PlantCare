<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class AuthController
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:60', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:users,username'],
            // Bcrypt hanya membaca 72 byte pertama.
            'password' => ['required', 'string', 'min:6', 'max:72'],
        ]);

        // Role selalu 'user'; admin hanya dibuat lewat seeder.
        $user = User::create(['username' => $data['username'], 'password_hash' => $data['password'], 'role' => 'user']);
        Log::info('auth.registered', ['user_id' => $user->id]);

        return $this->withToken($user, 'Akun berhasil dibuat.', 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:60'],
            'password' => ['required', 'string', 'max:72'],
        ]);

        $user = User::where('username', $data['username'])->first();
        // Hash tetap dihitung walau user tidak ada, supaya waktu respons tidak membocorkan username.
        $hash = $user->password_hash ?? '$2y$12$oifhdQ9RZs4BtN74srh70ufxvVDYsVRbrSCtN2zc.mF2V9VcsXuTm';
        if (! Hash::check($data['password'], $hash) || ! $user) {
            return response()->json(['success' => false, 'message' => 'Username atau kata sandi salah.'], 401);
        }

        return $this->withToken($user, 'Berhasil masuk.');
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['success' => true, 'message' => 'Berhasil keluar.']);
    }

    /** Dipanggil service lain untuk memeriksa token. */
    public function verify(Request $request)
    {
        return response()->json(['success' => true, 'data' => $request->user()->identity()]);
    }

    private function withToken(User $user, string $message, int $status = 200)
    {
        $expiresAt = now()->addDays(config('plantcare.token_days'));
        $token = $user->createToken('web', ['*'], $expiresAt);

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => [
                'token' => $token->plainTextToken,
                'expires_at' => $expiresAt->toIso8601String(),
                'user' => $user->identity(),
            ],
        ], $status);
    }
}
