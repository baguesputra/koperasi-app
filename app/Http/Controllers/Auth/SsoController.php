<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Jobs\SinkronAnggotaJit;
use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\GateSyncLog;
use App\Models\GateSyncSetting;
use App\Models\User;
use App\Services\Gate\GateClient;
use App\Services\Gate\SinkronisasiAnggotaService;
use App\Services\Security\SessionSecurityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class SsoController extends Controller
{
    public static function targetUrl(SymfonyResponse $response): string
    {
        if ($response instanceof SymfonyRedirectResponse) {
            return $response->getTargetUrl();
        }

        return (string) $response->headers->get('Location', '');
    }

    public function redirect()
    {
        $tujuan = self::targetUrl(
            Socialite::driver('perusahaan')
                ->stateless()
                ->redirect()
        );

        return Inertia::location($tujuan);
    }

    public function callback(GateClient $gate, SinkronisasiAnggotaService $sinkron)
    {
        try {
            $ssoUser = Socialite::driver('perusahaan')
                ->stateless()
                ->user();

            $ssoId = $ssoUser->id;
            $email = $ssoUser->email ?? $ssoId;
            $name = $ssoUser->name;

            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $email = null;
            }

            Log::info('SSO Callback Debug', [
                'sso_id' => $ssoId,
                'email' => $email,
                'name' => $name,
            ]);

            if (! $email) {
                AuditLog::catat('sso_login_failed', 'email_missing', [
                    'sso_id' => $ssoId,
                ]);

                return redirect()->route('sso.gagal')
                    ->with('error', 'Email tidak tersedia dari SSO. Hubungi Sekretaris koperasi untuk mendaftarkan email Anda.');
            }

            $user = User::where('sso_id', $ssoId)->first();
            $viaNik = false;

            if (! $user && $email) {
                $kandidat = User::where('email', $email)->first();
                if ($kandidat) {
                    if (! $this->bolehTaut($kandidat, $ssoId)) {
                        AuditLog::catat('sso_login_failed', 'cannot_link', [
                            'sso_id' => $ssoId,
                            'email' => $email,
                            'user_id' => $kandidat->id,
                        ], null, $kandidat->id);

                        return redirect()->route('sso.gagal')
                            ->with('error', 'Akun ini terkait SSO lain. Hubungi Sekretaris koperasi untuk penautan akun.');
                    }
                    $user = $kandidat;
                }
            }

            if (! $user) {
                // Auto-provision dari Gate (konsep tenancy): karyawan terdaftar
                // langsung dibuatkan user+anggota+simpanan pokok, bukan ditolak.
                $baris = $gate->cariKaryawanByEmail($email);

                if (! $baris) {
                    AuditLog::catat('sso_login_failed', 'user_not_found', [
                        'sso_id' => $ssoId,
                        'email' => $email,
                    ]);

                    return redirect()->route('sso.gagal')
                        ->with('error', 'Akun SSO tidak terdaftar di sistem koperasi. Hubungi Sekretaris koperasi untuk mendaftarkan Anda sebagai anggota.');
                }

                if (array_key_exists('is_active', $baris) && ! $baris['is_active']) {
                    AuditLog::catat('sso_login_failed', 'inactive', [
                        'sso_id' => $ssoId,
                        'email' => $email,
                    ]);

                    return redirect()->route('sso.gagal')
                        ->with('error', 'Akun Anda dinonaktifkan. Silakan hubungi pengurus koperasi untuk mengaktifkan kembali.');
                }

                $nik = trim((string) ($baris['nik'] ?? ''));
                if ($nik) {
                    $kandidatNik = User::where('no_karyawan', $nik)->first();
                    if (! $kandidatNik) {
                        $anggotaNik = Anggota::where('no_karyawan', $nik)->first();
                        $kandidatNik = $anggotaNik?->user;
                    }
                    if ($kandidatNik) {
                        if (! $this->bolehTaut($kandidatNik, $ssoId)) {
                            AuditLog::catat('sso_login_failed', 'cannot_link', [
                                'sso_id' => $ssoId,
                                'email' => $email,
                                'user_id' => $kandidatNik->id,
                            ], null, $kandidatNik->id);

                            return redirect()->route('sso.gagal')
                                ->with('error', 'Akun dengan NIK ini terkait SSO lain. Hubungi Sekretaris koperasi untuk penautan akun.');
                        }
                        $user = $kandidatNik;
                        $viaNik = true;
                    }
                }

                if ($viaNik) {
                    try {
                        $sinkron->enrichDariGate($user->fresh(), $baris);
                        $user = $user->fresh();
                    } catch (\Throwable $e) {
                        report($e);
                    }
                } else {
                    try {
                        $user = $sinkron->provisiDariGate($baris);
                        GateSyncLog::create([
                            'kind' => 'karyawan',
                            'source' => 'login',
                            'is_dry_run' => false,
                            'count_baru' => 1,
                            'user_id' => $user->id,
                        ]);
                        AuditLog::catat(
                            'sinkron_gate_login',
                            "Sync login {$email} OK (provisi baru).",
                            null,
                            null,
                            $user->id
                        );
                    } catch (\Throwable $e) {
                        report($e);
                        GateSyncLog::create([
                            'kind' => 'karyawan',
                            'source' => 'login',
                            'is_dry_run' => false,
                            'count_gagal' => 1,
                        ]);
                        AuditLog::catat('sso_login_failed', 'user_not_found', [
                            'sso_id' => $ssoId,
                            'email' => $email,
                            'error' => $e->getMessage(),
                        ]);

                        return redirect()->route('sso.gagal')
                            ->with('error', 'Akun SSO tidak terdaftar di sistem koperasi. Hubungi Sekretaris koperasi untuk mendaftarkan Anda sebagai anggota.');
                    }
                }
            } else {
                // Refresh data dari Gate secara non-destruktif; kegagalan tidak
                // menggagalkan login. Baris riwayat selalu 1x per login (pilihan A).
                try {
                    $statusLogin = 'dilewati';
                    $galatLogin = null;
                    if ($barisGate = $gate->cariKaryawanByEmail($email)) {
                        $sinkron->enrichDariGate($user->fresh(), $barisGate);
                        $user = $user->fresh();
                        if ($user->anggota) {
                            $statusLogin = 'ok';
                        } else {
                            $galatLogin = 'tanpa relasi anggota';
                        }
                    } else {
                        $galatLogin = 'tak ketemu di Gate';
                    }
                    GateSyncLog::create([
                        'kind' => 'karyawan',
                        'source' => 'login',
                        'is_dry_run' => false,
                        'count_baru' => 0,
                        'count_diperbarui' => $statusLogin === 'ok' ? 1 : 0,
                        'count_gagal' => 0,
                        'count_dilewati' => $statusLogin === 'ok' ? 0 : 1,
                        'user_id' => $user->id,
                    ]);
                    AuditLog::catat(
                        'sinkron_gate_login',
                        "Sync login {$email}".($galatLogin ? ": {$galatLogin}." : ' OK.'),
                        null,
                        $galatLogin ? ['error' => $galatLogin] : null,
                        $user->id
                    );
                    if (GateSyncSetting::current()->jit_enabled ?? true) {
                        SinkronAnggotaJit::dispatch($user->id, $email)->afterCommit();
                    }
                } catch (\Throwable $e) {
                    report($e);
                    GateSyncLog::create([
                        'kind' => 'karyawan',
                        'source' => 'login',
                        'is_dry_run' => false,
                        'count_gagal' => 1,
                        'user_id' => $user->id,
                    ]);
                    AuditLog::catat(
                        'sinkron_gate_login_gagal',
                        "Sync login {$email}: {$e->getMessage()}",
                        null,
                        ['error' => $e->getMessage()],
                        $user->id
                    );
                }
            }

            if ($user->hasRole('anggota') && ! $user->anggota) {
                AuditLog::catat('sso_login_failed', 'no_anggota_relation', [
                    'sso_id' => $ssoId,
                    'user_id' => $user->id,
                ], null, $user->id);

                return redirect()->route('sso.gagal')
                    ->with('error', 'Anda belum terdaftar sebagai anggota koperasi. Hubungi Sekretaris koperasi untuk mendaftarkan keanggotaan Anda.');
            }

            if (! $viaNik && $user->email !== $email) {
                AuditLog::catat('sso_login_failed', 'email_mismatch', [
                    'sso_id' => $ssoId,
                    'user_id' => $user->id,
                    'local_email' => $user->email,
                    'sso_email' => $email,
                ], null, $user->id);

                return redirect()->route('sso.gagal')
                    ->with('error', 'Email SSO tidak cocok dengan data lokal. Hubungi Sekretaris koperasi untuk memperbarui data Anda.');
            }

            $user->update([
                'sso_id' => $ssoId,
                'email' => $viaNik ? $email : ($user->email ?? $email),
                'auth_provider' => 'sso',
                'email_verified_at' => $user->email_verified_at ?? now(),
            ]);

            if ($user->status === 'nonaktif') {
                request()->session()->forget('mobile_sso');
                AuditLog::catat('sso_login_failed', 'inactive', [
                    'sso_id' => $ssoId,
                    'user_id' => $user->id,
                ], null, $user->id);

                return redirect()->route('sso.gagal')
                    ->with('error', 'Akun Anda dinonaktifkan. Silakan hubungi pengurus koperasi untuk mengaktifkan kembali.');
            }

            Auth::guard('web')->login($user);

            request()->session()->regenerate();
            app(SessionSecurityService::class)->ikatKonteks(request(), $user);

            AuditLog::catat('sso_login', 'success', [
                'sso_id' => $ssoId,
            ], null, $user->id);

            if ($mobileCallback = MobileSsoController::issue(request(), $user)) {
                return redirect()->away($mobileCallback);
            }

            return redirect()->route('dashboard');

        } catch (\Throwable $e) {
            request()->session()->forget('mobile_sso_relay_state');
            report($e);

            AuditLog::catat('sso_login_failed', 'exception', [
                'error' => $e->getMessage(),
            ]);

            return redirect()->route('sso.gagal')
                ->with('error', 'Login SSO gagal. Silakan coba lagi atau hubungi Sekretaris koperasi jika berulang.');
        }
    }

    public function logout()
    {
        $user = Auth::guard('web')->user();
        if ($user && $user->sso_id) {
            try {
                Log::info('SSO LogoutRequest initiating', [
                    'user_id' => $user->id,
                    'sso_id' => $user->sso_id,
                    'email' => $user->email,
                ]);

                // ponytail: full-page ke domain IdP via Inertia::location (XHR tak bisa lintas domain)
                $tujuan = self::targetUrl(
                    Socialite::driver('perusahaan')->logoutRequest($user->sso_id)
                );

                return Inertia::location($tujuan);
            } catch (\Exception $e) {
                Log::error('SSO LogoutRequest error', ['error' => $e->getMessage()]);
                report($e);
            }
        }

        // Fallback: clear session and redirect to login or IdP SLO URL
        Auth::guard('web')->logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        $sloUrl = config('services.perusahaan.idp_slo') ?: route('login');

        return Inertia::location($sloUrl);
    }

    public function slo(Request $request)
    {
        Log::info('SSO SLO Request received', [
            'method' => $request->method(),
            'ip' => $request->ip(),
            'has_SAMLRequest' => $request->has('SAMLRequest'),
            'has_SAMLResponse' => $request->has('SAMLResponse'),
            'user_id' => Auth::guard('web')->id(),
        ]);

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->has('SAMLRequest') || $request->has('SAMLResponse')) {
            try {
                return Socialite::driver('perusahaan')
                    ->stateless()
                    ->logoutResponse();
            } catch (\Throwable $e) {
                Log::error('SSO LogoutResponse generation error', ['error' => $e->getMessage()]);
                report($e);
            }
        }

        return redirect()->route('login');
    }

    public function metadata()
    {
        return Socialite::driver('perusahaan')
            ->getServiceProviderMetadata();
    }

    /**
     * Akun lokal tidak boleh ditimpa sso_id berbeda jika sudah pernah ditautkan.
     */
    private function bolehTaut(User $kandidat, string $ssoId): bool
    {
        return ! $kandidat->sso_id || $kandidat->sso_id === $ssoId;
    }
}
