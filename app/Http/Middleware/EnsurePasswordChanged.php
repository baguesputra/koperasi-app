<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && array_key_exists('status', $user->getAttributes()) && $user->status === 'nonaktif') {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'no_karyawan' => 'Akun Anda dinonaktifkan. Silakan hubungi pengurus koperasi.',
            ]);
        }

        // Blokir anggota yang sudah di-resign dari mengakses aplikasi.
        // Hanya cek untuk user yang punya relasi anggota (bukan sekretaris/bendahara/ketua).
        if ($user && $user->anggota && $user->anggota->status === 'resign') {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'no_karyawan' => 'Akun Anda telah di-resign dari koperasi. Hubungi Sekretaris untuk informasi lebih lanjut.',
            ]);
        }

        // Catatan: Wajib ganti password lokal dinonaktifkan karena otentikasi akun dikelola oleh GATE (SSO SAML2).
        // Password lokal digenerate random 32 karakter dan tidak digunakan untuk login web.

        return $next($request);
    }
}
