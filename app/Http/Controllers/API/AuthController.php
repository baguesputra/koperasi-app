<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Resources\SessionUserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Login user and return Sanctum token.
     *
     * Only available when AUTH_MODE=local. In SSO mode use the browser
     * SSO flow and exchange the web session at POST /api/v1/sso/token.
     */
    public function login(Request $request)
    {
        if (config('auth.mode') === 'sso') {
            return response()->json([
                'message' => 'Login password dinonaktifkan. Gunakan login SSO via browser.',
            ], 403);
        }

        $request->validate([
            'no_karyawan' => 'required|string',
            'password' => 'required|string',
            'device_name' => 'nullable|string',
        ]);

        $noKaryawan = trim((string) $request->no_karyawan);
        $user = DB::connection()->getDriverName() === 'sqlite'
            ? User::whereRaw('UPPER(no_karyawan) = ?', [strtoupper($noKaryawan)])->first()
            : User::where('no_karyawan', $noKaryawan)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'no_karyawan' => ['Nomor karyawan atau kata sandi tidak sesuai.'],
            ]);
        }

        if ($user->status === 'nonaktif') {
            return response()->json([
                'message' => 'Akun Anda dinonaktifkan. Silakan hubungi pengurus koperasi.',
            ], 403);
        }

        if ($user->anggota?->status === 'resign') {
            return response()->json([
                'message' => 'Akun Anda telah di-resign dari koperasi. Hubungi Sekretaris untuk informasi lebih lanjut.',
            ], 403);
        }

        $token = $user->createToken($request->device_name ?? 'mobile')->plainTextToken;

        return response()->json([
            'user' => new SessionUserResource($user),
            'token' => $token,
            'harus_ganti_password' => (bool) $user->harus_ganti_password,
        ]);
    }

    /**
     * Logout user (revoke current token).
     */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Berhasil keluar.',
        ]);
    }

    /**
     * Get the authenticated user.
     */
    public function user(Request $request)
    {
        return response()->json($request->user());
    }

    /**
     * Get the authenticated user shaped for the mobile app.
     */
    public function me(Request $request)
    {
        return response()->json([
            'user' => new SessionUserResource($request->user()),
        ]);
    }
}
