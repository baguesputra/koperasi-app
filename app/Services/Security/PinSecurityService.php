<?php

namespace App\Services\Security;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Wa\WaPesan;
use App\Services\Wa\WaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class PinSecurityService
{
    public const MAX_ATTEMPTS = 3;

    public const LOCKOUT_MINUTES = 15;

    public const HASH_PREFIX = 'hmac256$';

    /**
     * Ambil pepper aktif untuk hashing PIN (wajib non-kosong).
     */
    private static function pepper(): string
    {
        $pepper = (string) (config('app.pin_pepper') ?: config('app.key'));
        if ($pepper === '') {
            throw new \RuntimeException('Kunci enkripsi aplikasi (PIN_PEPPER / APP_KEY) belum dikonfigurasi.');
        }

        return $pepper;
    }

    /**
     * Daftar pepper cadangan agar hash hmac256$ lama tetap terbaca setelah aktivasi PIN_PEPPER
     * maupun rotasi APP_KEY lewat APP_PREVIOUS_KEYS.
     *
     * @return list<string>
     */
    private static function fallbackPeppers(): array
    {
        $aktif = self::pepper();
        $kandidat = [];

        $appKey = trim((string) config('app.key'));
        if ($appKey !== '' && $appKey !== $aktif) {
            $kandidat[] = $appKey;
        }

        foreach ((array) config('app.previous_keys', []) as $prev) {
            $val = trim((string) $prev);
            if ($val !== '' && $val !== $aktif) {
                $kandidat[] = $val;
            }
        }

        return array_values(array_unique($kandidat));
    }

    private static function verifyHmac(string $plainPin, string $salt, string $digest, string $pepper): bool
    {
        return hash_equals($digest, hash_hmac('sha256', $salt.'|'.$plainPin, $pepper));
    }

    /**
     * Hash PIN 6 digit menggunakan HMAC-SHA256 + salt acak 128-bit + pepper server.
     */
    public static function hashPin(string $pin): string
    {
        $salt = bin2hex(random_bytes(16));
        $digest = hash_hmac('sha256', $salt.'|'.$pin, self::pepper());

        return self::HASH_PREFIX.$salt.'$'.$digest;
    }

    /**
     * Deteksi apakah string sudah berupa hash PIN (HMAC-SHA256 maupun bcrypt/argon2 legacy).
     */
    public static function isHashedPin(string $value): bool
    {
        if (str_starts_with($value, self::HASH_PREFIX)) {
            $parts = explode('$', $value);

            return count($parts) === 3 && preg_match('/^[0-9a-f]{32}$/', $parts[1]) === 1 && preg_match('/^[0-9a-f]{64}$/', $parts[2]) === 1;
        }

        return Hash::info($value)['algoName'] !== 'unknown';
    }

    /**
     * Cek apakah hash PIN lama perlu di-upgrade ke format HMAC-SHA256 dengan pepper aktif.
     */
    public function needsRehash(?string $storedHash, ?string $plainPin = null): bool
    {
        if (empty($storedHash)) {
            return false;
        }

        if (! str_starts_with($storedHash, self::HASH_PREFIX)) {
            return true;
        }

        if ($plainPin !== null) {
            $parts = explode('$', $storedHash);
            if (count($parts) === 3 && $parts[1] !== '' && $parts[2] !== '' && ! self::verifyHmac($plainPin, $parts[1], $parts[2], self::pepper())) {
                return true;
            }
        }

        return false;
    }

    /**
     * Verifikasi PIN polos terhadap hash tersimpan (mendukung HMAC-SHA256 + fallback pepper & legacy Hash).
     */
    public function checkPin(string $plainPin, ?string $storedHash): bool
    {
        if (empty($storedHash)) {
            return false;
        }

        if (str_starts_with($storedHash, self::HASH_PREFIX)) {
            $parts = explode('$', $storedHash);
            if (count($parts) !== 3 || $parts[1] === '' || $parts[2] === '') {
                return false;
            }

            if (self::verifyHmac($plainPin, $parts[1], $parts[2], self::pepper())) {
                return true;
            }

            foreach (self::fallbackPeppers() as $fallback) {
                if (self::verifyHmac($plainPin, $parts[1], $parts[2], $fallback)) {
                    return true;
                }
            }

            return false;
        }

        return Hash::check($plainPin, $storedHash);
    }

    /**
     * Set up or update a PIN for the user.
     */
    public function setupPin(User $user, string $pin): void
    {
        $user->pin = self::hashPin($pin);
        $user->pin_failed_attempts = 0;
        $user->pin_locked_until = null;
        $user->save();

        $raw = $user->getAttributes();
        $identitas = ! empty($raw['no_karyawan']) ? $raw['no_karyawan'] : (! empty($raw['email']) ? $raw['email'] : "ID:{$user->id}");

        AuditLog::catat(
            'setup_pin',
            "Pengguna {$user->name} ({$identitas}) berhasil mengatur PIN keamanan.",
            null,
            ['user_id' => $user->id]
        );
    }

    /**
     * Verify PIN. If failed, increments failed attempts.
     * If failed >= MAX_ATTEMPTS, triggers security alert & session termination.
     * Lockout 15 menit per akun (bertahan walau sesi dibuat ulang).
     *
     * @return array{valid: bool, remaining: int, locked_out: bool, session_terminated: bool, message: string}
     */
    public function verify(User $user, string $pin, Request $request): array
    {
        if ($this->terkunci($user)) {
            $menit = $this->sisaMenitKunci($user);

            return [
                'valid' => false,
                'remaining' => 0,
                'locked_out' => true,
                'session_terminated' => false,
                'message' => "PIN dikunci {$menit} menit lagi karena terlalu banyak percobaan salah. Hubungi Sekretaris bila lupa.",
            ];
        }

        if (! $user->hasPin()) {
            return [
                'valid' => false,
                'remaining' => 0,
                'locked_out' => false,
                'session_terminated' => false,
                'message' => 'PIN belum diatur. Silakan atur PIN terlebih dahulu.',
            ];
        }

        if ($this->checkPin($pin, (string) $user->pin)) {
            $updates = [];
            if ($this->needsRehash((string) $user->pin, $pin)) {
                $updates['pin'] = self::hashPin($pin);
            }
            $raw = $user->getAttributes();
            if (((int) ($raw['pin_failed_attempts'] ?? 0)) !== 0) {
                $updates['pin_failed_attempts'] = 0;
            }
            if ($updates !== []) {
                $user->update($updates);
            }

            return [
                'valid' => true,
                'remaining' => self::MAX_ATTEMPTS,
                'locked_out' => false,
                'session_terminated' => false,
                'message' => 'PIN valid.',
            ];
        }

        $attempts = $user->incrementPinFailedAttempts();

        if ($attempts >= self::MAX_ATTEMPTS) {
            $this->handleFailedThreshold($user, $request);
            $sessionTerminated = $request->hasSession() && ! Auth::guard('web')->check();

            return [
                'valid' => false,
                'remaining' => 0,
                'locked_out' => true,
                'session_terminated' => $sessionTerminated,
                'message' => 'PIN salah 3 kali. Sesi Anda telah ditutup demi keamanan dan PIN dikunci 15 menit.',
            ];
        }

        $remaining = self::MAX_ATTEMPTS - $attempts;

        return [
            'valid' => false,
            'remaining' => $remaining,
            'locked_out' => false,
            'session_terminated' => false,
            'message' => "PIN salah. Sisa kesempatan: {$remaining} kali.",
        ];
    }

    /**
     * Tujuan redirect saat sesi web diputus paksa akibat 3x salah PIN.
     * Mode SSO menghindari /login agar tidak auto-login kembali via GATE -> /dashboard.
     */
    public function tujuanRedirectLockout(): string
    {
        return config('auth.mode') === 'sso'
            ? route('sso.gagal')
            : route('login');
    }

    public function redirectSetelahSesiDitutup(string $pesan): RedirectResponse
    {
        if (config('auth.mode') === 'sso') {
            return redirect()->route('sso.gagal')
                ->with('error', $pesan)
                ->with('title', 'Sesi Ditutup Demi Keamanan');
        }

        return redirect()->route('login')->withErrors([
            'pin' => $pesan,
        ]);
    }

    private function sisaMenitKunci(User $user): int
    {
        $raw = $user->getAttributes();
        $sampai = $raw['pin_locked_until'] ?? null;
        if (! $sampai) {
            return self::LOCKOUT_MINUTES;
        }

        $dt = $sampai instanceof \DateTimeInterface ? $sampai : now()->parse($sampai);

        return max(1, (int) ceil(max(1, now()->diffInSeconds($dt, false)) / 60));
    }

    /**
     * Cek + buka kunci kedaluwarsa. True bila masih dikunci.
     * ponytail: tahan model parsial (tanpa kolom) — anggap terkunci bila counter mentok.
     */
    public function terkunci(User $user): bool
    {
        $raw = $user->getAttributes();
        $sampai = $raw['pin_locked_until'] ?? null;
        if (! $sampai) {
            if (((int) ($raw['pin_failed_attempts'] ?? 0)) >= self::MAX_ATTEMPTS) {
                if (array_key_exists('pin_locked_until', $raw)) {
                    $user->update(['pin_locked_until' => now()->addMinutes(self::LOCKOUT_MINUTES)]);
                }

                return true;
            }

            return false;
        }
        $sampai = $sampai instanceof \DateTimeInterface ? $sampai : now()->parse($sampai);
        if (now()->gte($sampai)) {
            $user->update(['pin_failed_attempts' => 0, 'pin_locked_until' => null]);

            return false;
        }

        return true;
    }

    /**
     * Handle security lockout when attempts reach threshold.
     */
    public function handleFailedThreshold(User $user, Request $request): void
    {
        $user->update(['pin_locked_until' => now()->addMinutes(self::LOCKOUT_MINUTES)]);
        $raw = $user->getAttributes();
        $identitas = ! empty($raw['no_karyawan']) ? $raw['no_karyawan'] : (! empty($raw['email']) ? $raw['email'] : "ID:{$user->id}");

        AuditLog::catat(
            'security_alert_pin_lockout',
            "Percobaan PIN salah {$user->pin_failed_attempts}x untuk {$user->name} ({$identitas}). Sesi di-logout paksa.",
            null,
            ['ip' => $request->ip(), 'user_agent' => $request->userAgent()],
            $user->id
        );

        // Send WhatsApp alert if user has phone number
        $nomorHp = $user->anggota?->no_hp;
        if ($nomorHp) {
            try {
                $waktu = WaPesan::waktuWita();
                $ip = $request->ip() ?: 'Tidak teridentifikasi';
                $isi = "Sistem mendeteksi 3 (tiga) kali percobaan pemasukan PIN Keamanan yang tidak sesuai pada akun Bapak/Ibu.\n\n"
                    .WaPesan::rincian([
                        'Waktu Kejadian' => $waktu,
                        'Alamat IP' => $ip,
                        'Tindakan Sistem' => 'Akses PIN dikunci 15 menit dan seluruh sesi dihentikan otomatis.',
                    ])
                    ."\n\nApabila aktivitas ini bukan dilakukan oleh Bapak/Ibu, segera amankan perangkat dan hubungi Pengurus Koperasi.";

                $pesan = WaPesan::susun(
                    $user->anggota->nama ?: $user->name,
                    $user->anggota->no_karyawan,
                    $isi,
                    perihal: 'PEMBERITAHUAN KEAMANAN AKUN (PIN)',
                );
                WaService::keAnggota($user->anggota, 'security_alert_pin', $pesan);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        // Cabut semua token API + sesi web (bila tersedia): lockout wajib tendang semua perangkat.
        $user->tokens()->delete();
        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }
}
