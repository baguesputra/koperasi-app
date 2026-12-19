<?php

namespace App\Http\Middleware;

use App\Services\Security\PinSecurityService;
use App\Services\Security\SessionSecurityService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceSessionSecurity
{
    public function __construct(
        private SessionSecurityService $sessionSecurity,
        private PinSecurityService $pinService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            return $next($request);
        }

        $user = $request->user();
        if (! $user || $request->is('logout', 'auth/sso/*')) {
            return $next($request);
        }

        $session = $request->session();

        // Lapis 1: Validasi konteks sesi (User-Agent semua user + subnet IP untuk Pengurus).
        if (config('session.bind_context', true)) {
            $ctx = $session->get(SessionSecurityService::SESSION_CTX_KEY);

            if (! is_array($ctx) || ((int) ($ctx['user_id'] ?? 0) !== (int) $user->id)) {
                if ($request->is('security/pin/*')) {
                    $this->sessionSecurity->ikatKonteks($request, $user, isPengurus: false);
                } else {
                    $this->sessionSecurity->ikatKonteks($request, $user);
                }
            } else {
                $alasan = $this->sessionSecurity->validasiKonteks($request, $user);
                if ($alasan !== null) {
                    $this->sessionSecurity->tanganiPembajakan($request, $user, $alasan);
                    $pesan = 'Sesi dihentikan demi keamanan karena terdeteksi perubahan perangkat atau jaringan. Silakan login kembali.';

                    if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                        return response()->json([
                            'status' => 'session_invalidated',
                            'message' => $pesan,
                            'redirect' => $this->pinService->tujuanRedirectLockout(),
                        ], 401);
                    }

                    if (config('auth.mode') === 'sso') {
                        return redirect()->route('sso.gagal')
                            ->with('error', $pesan)
                            ->with('title', 'Sesi Dihentikan Demi Keamanan');
                    }

                    return redirect()->route('login')->with('pin_error', $pesan);
                }
            }
        }

        // Lapis 2: Penegakan idle timeout & status Screen Lock di sisi server.
        $isPengurus = (bool) $session->get(SessionSecurityService::SESSION_CTX_KEY.'.pengurus', false);
        $lastActivity = (int) $session->get(SessionSecurityService::SESSION_ACTIVITY_KEY, 0);
        $nowTs = now()->timestamp;

        if ($lastActivity > 0 && $nowTs > $lastActivity) {
            $idleSeconds = $nowTs - $lastActivity;
            $logoutMins = (int) config('session.idle_logout_pengurus_minutes', 60);

            if ($isPengurus && $logoutMins > 0 && $idleSeconds >= ($logoutMins * 60)) {
                $this->sessionSecurity->tanganiIdleLogout($request, $user);
                $pesan = 'Sesi Anda berakhir karena tidak ada aktivitas. Silakan login kembali.';

                if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                    return response()->json([
                        'status' => 'session_expired',
                        'message' => $pesan,
                        'redirect' => $this->pinService->tujuanRedirectLockout(),
                    ], 401);
                }

                if (config('auth.mode') === 'sso') {
                    return redirect()->route('sso.gagal')
                        ->with('error', $pesan)
                        ->with('title', 'Sesi Berakhir');
                }

                return redirect()->route('login')->with('status', $pesan);
            }

            $lockMins = $isPengurus
                ? (int) config('session.idle_lock_pengurus_minutes', 15)
                : (int) config('session.idle_lock_anggota_minutes', 15);

            if ($lockMins > 0 && $idleSeconds >= ($lockMins * 60) && $user->hasPin()) {
                $session->put(SessionSecurityService::SESSION_LOCKED_KEY, true);
            }
        }

        $isAllowedWhenLocked = $request->is(
            'confirm-password',
            'security/pin/verify-unlock',
            'security/pin/lock',
            'security/pin/setup',
        );

        if ((bool) $session->get(SessionSecurityService::SESSION_LOCKED_KEY, false) && $user->hasPin()) {
            if (! $isAllowedWhenLocked) {
                if ($request->isMethod('GET') && ! $request->expectsJson()) {
                    if ($request->header('Purpose') !== 'prefetch') {
                        redirect()->setIntendedUrl($request->fullUrl());
                    }

                    return redirect()->route('password.confirm');
                }

                return response()->json([
                    'status' => 'screen_locked',
                    'message' => 'Layar sedang terkunci. Masukkan PIN keamanan untuk melanjutkan.',
                    'redirect' => route('password.confirm'),
                ], 423);
            }
        } elseif (! $request->is('security/pin/lock')) {
            $session->put(SessionSecurityService::SESSION_ACTIVITY_KEY, $nowTs);
        }

        return $next($request);
    }
}
