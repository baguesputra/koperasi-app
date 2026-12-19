<?php

namespace App\Services\Security;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Wa\WaPesan;
use App\Services\Wa\WaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SessionSecurityService
{
    public const SESSION_CTX_KEY = '_sec_ctx';

    public const SESSION_LOCKED_KEY = '_screen_locked';

    public const SESSION_ACTIVITY_KEY = '_last_activity_at';

    /** @var list<string> */
    public const PERAN_PENGURUS = ['super_admin', 'admin', 'sekretaris', 'bendahara', 'ketua_koperasi', 'pengawas'];

    /**
     * Ikat konteks perangkat (User-Agent) & jaringan (subnet IP untuk Pengurus) ke sesi aktif.
     */
    public function ikatKonteks(Request $request, User $user, ?bool $isPengurus = null): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $pengurus = $isPengurus ?? $user->hasAnyRole(self::PERAN_PENGURUS);
        $ipMode = (string) config('session.bind_ip_mode', 'subnet');
        $session = $request->session();

        $session->put(self::SESSION_CTX_KEY, [
            'user_id' => $user->id,
            'ua' => hash('sha256', $this->normalisasiUserAgent((string) $request->userAgent())),
            'ip_net' => $pengurus ? $this->normalisasiIp((string) $request->ip(), $ipMode) : null,
            'pengurus' => $pengurus,
            'bound_at' => now()->timestamp,
        ]);
        $session->put(self::SESSION_ACTIVITY_KEY, now()->timestamp);
        $session->forget(self::SESSION_LOCKED_KEY);
    }

    /**
     * Validasi konteks sesi saat ini. Mengembalikan alasan mismatch atau null jika sah.
     */
    public function validasiKonteks(Request $request, User $user): ?string
    {
        if (! $request->hasSession()) {
            return null;
        }

        $ctx = $request->session()->get(self::SESSION_CTX_KEY);
        if (! is_array($ctx)) {
            return null;
        }

        $uaSekarang = hash('sha256', $this->normalisasiUserAgent((string) $request->userAgent()));
        if (isset($ctx['ua']) && ! hash_equals((string) $ctx['ua'], $uaSekarang)) {
            return 'user_agent_berubah';
        }

        if (! empty($ctx['pengurus']) && ! empty($ctx['ip_net'])) {
            $ipMode = (string) config('session.bind_ip_mode', 'subnet');
            $ipSekarang = $this->normalisasiIp((string) $request->ip(), $ipMode);
            if ($ipSekarang !== null && ! hash_equals((string) $ctx['ip_net'], $ipSekarang)) {
                return 'jaringan_ip_berubah';
            }
        }

        return null;
    }

    /**
     * Normalisasi User-Agent dengan memangkas angka minor/patch versi agar update kecil browser tidak false-positive.
     */
    public function normalisasiUserAgent(string $ua): string
    {
        $clean = strtolower(trim(preg_replace('/\s+/', ' ', $ua) ?? ''));

        return preg_replace('/(\/\d+)\.\d+(?:\.\d+)*/', '$1', $clean) ?? $clean;
    }

    /**
     * Normalisasi IP menjadi kunci subnet (/24 IPv4, /48 IPv6), IP penuh, atau null bila dimatikan.
     */
    public function normalisasiIp(string $ip, string $mode = 'subnet'): ?string
    {
        $ip = trim($ip);
        if ($mode === 'off' || $ip === '') {
            return null;
        }

        if ($ip === '127.0.0.1' || $ip === '::1' || str_starts_with($ip, '127.')) {
            return 'loopback';
        }

        if ($mode === 'exact') {
            return $ip;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $ip);

            return "{$parts[0]}.{$parts[1]}.{$parts[2]}.0/24";
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $bin = @inet_pton($ip);

            return $bin !== false ? bin2hex(substr($bin, 0, 6)).'/48' : $ip;
        }

        return $ip;
    }

    /**
     * Tandai layar terkunci di sisi server (hanya bila user sudah memiliki PIN).
     */
    public function kunciLayar(Request $request, User $user): bool
    {
        if (! $request->hasSession() || ! $user->hasPin()) {
            return false;
        }

        $request->session()->put(self::SESSION_LOCKED_KEY, true);

        return true;
    }

    /**
     * Hapus status kunci layar server dan perbarui waktu aktivitas terakhir.
     */
    public function bukaKunciLayar(Request $request): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $request->session()->forget(self::SESSION_LOCKED_KEY);
        $request->session()->put(self::SESSION_ACTIVITY_KEY, now()->timestamp);
    }

    /**
     * Catat audit, kirim peringatan WA best-effort, dan hancurkan sesi saat terdeteksi cookie replay.
     */
    public function tanganiPembajakan(Request $request, User $user, string $alasan): void
    {
        AuditLog::catat(
            'session_hijack_suspected',
            "Aktivitas sesi mencurigakan ({$alasan}) terdeteksi untuk {$user->name}. Sesi dihentikan otomatis.",
            null,
            [
                'alasan' => $alasan,
                'ip' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 250),
            ],
            $user->id,
        );

        $user->loadMissing('anggota');
        if ($user->anggota?->no_hp) {
            try {
                $labelAlasan = $alasan === 'jaringan_ip_berubah'
                    ? 'Perubahan jaringan/IP secara tiba-tiba'
                    : 'Perubahan perangkat/browser secara tiba-tiba';

                $isi = "Sistem mendeteksi aktivitas sesi mencurigakan pada akun Bapak/Ibu dan telah menghentikan sesi secara otomatis demi keamanan.\n\n"
                    .WaPesan::rincian([
                        'Penyebab' => $labelAlasan,
                        'Waktu Kejadian' => WaPesan::waktuWita(),
                        'Alamat IP' => $request->ip() ?: 'Tidak teridentifikasi',
                    ])
                    ."\n\nApabila aktivitas ini bukan dilakukan oleh Bapak/Ibu, segera ubah password GATE serta PIN keamanan dan hubungi Pengurus Koperasi.";

                $pesan = WaPesan::susun(
                    $user->anggota->nama ?: $user->name,
                    $user->anggota->no_karyawan,
                    $isi,
                    perihal: 'PERINGATAN KEAMANAN SESI',
                );
                WaService::keAnggota($user->anggota, 'security_alert_session', $pesan);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    /**
     * Akhiri sesi karena melebihi batas waktu idle server.
     */
    public function tanganiIdleLogout(Request $request, User $user): void
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
