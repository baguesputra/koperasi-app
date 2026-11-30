<?php

namespace App\Services\Security;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Wa\WaPesan;
use App\Services\Wa\WaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class PinSecurityService
{
    public const MAX_ATTEMPTS = 3;

    public const LOCKOUT_MINUTES = 15;

    /**
     * Set up or update a PIN for the user.
     */
    public function setupPin(User $user, string $pin): void
    {
        $user->pin = $pin;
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
     * @return array{valid: bool, remaining: int, locked_out: bool, message: string}
     */
    public function verify(User $user, string $pin, Request $request): array
    {
        if ($this->terkunci($user)) {
            return [
                'valid' => false,
                'remaining' => 0,
                'locked_out' => true,
                'message' => 'PIN dikunci 15 menit karena terlalu banyak salah. Hubungi Sekretaris bila lupa.',
            ];
        }

        if (! $user->hasPin()) {
            return [
                'valid' => false,
                'remaining' => 0,
                'locked_out' => false,
                'message' => 'PIN belum diatur. Silakan atur PIN terlebih dahulu.',
            ];
        }

        if (Hash::check($pin, $user->pin)) {
            $user->resetPinFailedAttempts();

            return [
                'valid' => true,
                'remaining' => self::MAX_ATTEMPTS,
                'locked_out' => false,
                'message' => 'PIN valid.',
            ];
        }

        $attempts = $user->incrementPinFailedAttempts();

        if ($attempts >= self::MAX_ATTEMPTS) {
            $this->handleFailedThreshold($user, $request);

            return [
                'valid' => false,
                'remaining' => 0,
                'locked_out' => true,
                'message' => 'PIN salah 3 kali. Sesi Anda telah ditutup demi keamanan.',
            ];
        }

        $remaining = self::MAX_ATTEMPTS - $attempts;

        return [
            'valid' => false,
            'remaining' => $remaining,
            'locked_out' => false,
            'message' => "PIN salah. Sisa kesempatan: {$remaining} kali.",
        ];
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
            return ((int) ($raw['pin_failed_attempts'] ?? 0)) >= self::MAX_ATTEMPTS;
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
