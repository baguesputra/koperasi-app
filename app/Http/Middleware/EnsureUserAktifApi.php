<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserAktifApi
{
    /**
     * Blokir token API milik akun yang dinonaktifkan atau sudah resign.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            $isNonaktif = array_key_exists('status', $user->getAttributes()) && $user->status === 'nonaktif';
            $isResign = $user->anggota?->status === 'resign';

            if ($isNonaktif || $isResign) {
                $token = $user->currentAccessToken();
                if ($token instanceof PersonalAccessToken) {
                    $token->delete();
                }

                return response()->json([
                    'message' => $isResign
                        ? 'Akun Anda telah di-resign dari koperasi.'
                        : 'Akun Anda dinonaktifkan. Silakan hubungi pengurus koperasi.',
                ], 403);
            }
        }

        return $next($request);
    }
}
