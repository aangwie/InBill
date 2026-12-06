<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Login aplikasi Flutter (mobile) menggunakan Laravel Sanctum.
     *
     * @throws ValidationException
     */
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        $user = User::query()
            ->withoutTenantScope()
            ->where('email', $credentials['email'])
            ->first();

        if ($user === null || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Email atau kata sandi yang Anda masukkan salah.'],
            ]);
        }

        if (! $user->isActive()) {
            throw ValidationException::withMessages([
                'email' => ['Akun Anda sedang dinonaktifkan. Hubungi admin mitra Anda.'],
            ]);
        }

        if (! $user->isSuperAdmin()) {
            $tenant = $user->tenant;

            if ($tenant === null) {
                throw ValidationException::withMessages([
                    'email' => ['Akun Anda belum terhubung ke mitra mana pun.'],
                ]);
            }

            if (! $tenant->isActive()) {
                throw ValidationException::withMessages([
                    'email' => ['Mitra "'.$tenant->name.'" sedang tidak aktif. Hubungi Super Admin.'],
                ]);
            }
        }

        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        $token = $user->createToken($credentials['device_name'] ?? 'mobile-app')->plainTextToken;

        return response()->json([
            'message' => 'Login berhasil.',
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => new UserResource($user->load(['tenant', 'roles', 'permissions'])),
        ]);
    }

    /**
     * Profil pengguna beserta tenant & permission aktif.
     */
    public function me(Request $request): JsonResource
    {
        return new UserResource(
            $request->user()->load(['tenant', 'roles', 'permissions'])
        );
    }

    /**
     * Cabut token perangkat yang sedang dipakai (logout).
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Token perangkat berhasil dicabut.',
        ]);
    }
}
