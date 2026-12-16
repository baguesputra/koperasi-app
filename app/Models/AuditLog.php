<?php

namespace App\Models;

use App\Support\AuditCatalog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AuditLog extends Model
{
    protected $table = 'audit_log';

    protected $fillable = [
        'user_id',
        'aksi',
        'keterangan',
        'data_lama',
        'data_baru',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'data_lama' => 'array',
        'data_baru' => 'array',
    ];

    /**
     * Mencegah modifikasi data audit log (Immutable & Anti-tampering).
     */
    protected static function booted(): void
    {
        static::updating(function () {
            throw new \RuntimeException('Audit log bersifat permanen dan tidak boleh diubah (immutable).');
        });

        static::deleting(function () {
            if (! app()->runningInConsole()) {
                throw new \RuntimeException('Audit log dilindungi dan tidak boleh dihapus melalui aplikasi.');
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Catat log audit sistem dengan perlindungan integritas berlapis:
     * 1. Otomatis merekam IP Address dan User Agent.
     * 2. Jika di dalam DB transaction dan terjadi kegagalan catat,
     *    transaksi bisnis WAJIB di-rollback agar tidak ada manipulasi tanpa jejak.
     * 3. Jika gagal, catat ke Emergency Logger (storage/logs).
     */
    public static function catat(
        string $aksi,
        string $keterangan,
        $dataLama = null,
        $dataBaru = null,
        ?int $userId = null,
        bool $tanpaAktor = false,
    ): ?self {
        $ip = null;
        $ua = null;

        if (! $tanpaAktor) {
            try {
                if (app()->bound('request')) {
                    $req = request();
                    $ip = $req?->ip();
                    $ua = $req?->userAgent() ? mb_substr($req->userAgent(), 0, 500) : null;
                }
            } catch (\Throwable) {
                // Diluar HTTP context (misal CLI/Queue)
            }
        }

        $userIdFinal = $tanpaAktor ? null : ($userId ?? Auth::id());
        $aksi = mb_substr($aksi, 0, 255);
        $keterangan = mb_substr($keterangan, 0, 65000);

        try {
            return self::create([
                'user_id' => $userIdFinal,
                'aksi' => $aksi,
                'keterangan' => $keterangan,
                'data_lama' => $dataLama,
                'data_baru' => $dataBaru,
                'ip_address' => $ip,
                'user_agent' => $ua,
            ]);
        } catch (\Throwable $e) {
            // Emergency fallback logging agar tidak pernah hilang jejak jika DB audit bermasalah
            Log::emergency('KEGAGALAN PENCATATAN AUDIT LOG: '.$e->getMessage(), [
                'aksi' => $aksi,
                'keterangan' => $keterangan,
                'user_id' => $userIdFinal,
                'ip_address' => $ip,
                'user_agent' => $ua,
                'data_lama' => self::sanitasiPayloadLog($dataLama),
                'data_baru' => self::sanitasiPayloadLog($dataBaru),
                'exception' => $e->getMessage(),
            ]);

            // Jika sedang berada dalam transaksi database, batalkan transaksi agar tidak terjadi perubahan tanpa audit!
            if (DB::transactionLevel() > 0) {
                throw new \RuntimeException(
                    "Gagal menyimpan catatan audit log (transaksi dibatalkan demi keamanan data): {$e->getMessage()}",
                    0,
                    $e
                );
            }

            return null;
        }
    }

    /**
     * Mask kunci sensitif sebelum menulis payload darurat ke log file.
     */
    private static function sanitasiPayloadLog(mixed $data): mixed
    {
        if (! is_array($data)) {
            return $data;
        }

        $sensitif = ['pin', 'old_pin', 'new_pin', 'password', 'password_confirmation', 'token', 'secret', 'api_key', 'access_token', 'refresh_token', 'client_secret'];
        $hasil = [];

        foreach ($data as $kunci => $nilai) {
            if (is_string($kunci) && in_array(strtolower($kunci), $sensitif, true)) {
                $hasil[$kunci] = '[REDACTED]';
            } elseif (is_array($nilai)) {
                $hasil[$kunci] = self::sanitasiPayloadLog($nilai);
            } else {
                $hasil[$kunci] = $nilai;
            }
        }

        return $hasil;
    }

    /**
     * Daftar grup kategori audit log.
     */
    public static function daftarKategori(bool $sertakanMigrasi = true): array
    {
        return AuditCatalog::daftarKategori($sertakanMigrasi);
    }

    /**
     * Tentukan kode kategori dari nama aksi.
     */
    public static function kategoriAksi(string $aksi): string
    {
        return AuditCatalog::kategoriAksi($aksi);
    }

    /**
     * Label manusiawi untuk kategori aksi.
     */
    public static function labelKategori(string $aksi): string
    {
        return AuditCatalog::labelKategori($aksi);
    }

    /**
     * Scope filter pencarian audit log dengan pemanfaatan indeks B-Tree optimal.
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        $sertakanMigrasi = filter_var($filters['sertakan_migrasi'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $kategoriDiminta = (string) ($filters['kategori'] ?? '');
        $aksiDiminta = (string) ($filters['aksi'] ?? '');

        // 0. Kecualikan log migrasi secara default (kecuali toggle aktif atau user memilih kategori/aksi migrasi)
        if (! $sertakanMigrasi
            && $kategoriDiminta !== 'migrasi'
            && ($aksiDiminta === '' || ! AuditCatalog::isMigrasi($aksiDiminta))
        ) {
            $aksiMigrasi = AuditCatalog::aksiMigrasi();
            if (! empty($aksiMigrasi)) {
                $query->whereNotIn('aksi', $aksiMigrasi);
            }
        }

        // 1. Pencarian bebas (aksi, label manusiawi, keterangan, ip_address, nama user, no_karyawan)
        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            if ($search !== '') {
                $aksiCocok = AuditCatalog::cariAksiByLabel($search);

                $query->where(function (Builder $q) use ($search, $aksiCocok) {
                    $q->where('aksi', 'like', "%{$search}%")
                        ->orWhere('keterangan', 'like', "%{$search}%")
                        ->orWhere('ip_address', 'like', "%{$search}%");

                    if (! empty($aksiCocok)) {
                        $q->orWhereIn('aksi', $aksiCocok);
                    }

                    $q->orWhereHas('user', function (Builder $qu) use ($search) {
                        $qu->where('name', 'like', "%{$search}%")
                            ->orWhere('no_karyawan', 'like', "%{$search}%");
                    });
                });
            }
        }

        // 2. Filter User / Aktor
        if (isset($filters['user_id']) && $filters['user_id'] !== '' && $filters['user_id'] !== null) {
            if ($filters['user_id'] === 'system') {
                $query->whereNull('user_id');
            } elseif (is_numeric($filters['user_id'])) {
                $query->where('user_id', (int) $filters['user_id']);
            }
        }

        // 3. Filter Kategori Modul (memakai daftar aksi eksak agar menggunakan indeks idx_audit_aksi_created)
        if ($kategoriDiminta !== '') {
            $daftarAksiKategori = AuditCatalog::aksiByKategori($kategoriDiminta);
            if (! empty($daftarAksiKategori)) {
                $query->whereIn('aksi', $daftarAksiKategori);
            }
        }

        // 4. Filter Tingkat Keparahan (Kritis / Peringatan / Normal)
        $tingkat = (string) ($filters['tingkat'] ?? '');
        if ($tingkat !== '') {
            if (in_array($tingkat, ['kritis', 'peringatan'], true)) {
                $daftarTingkat = AuditCatalog::aksiByTingkat($tingkat);
                if (! empty($daftarTingkat)) {
                    $query->whereIn('aksi', $daftarTingkat);
                }
            } elseif ($tingkat === 'normal') {
                $bukanNormal = array_merge(
                    AuditCatalog::aksiByTingkat('kritis'),
                    AuditCatalog::aksiByTingkat('peringatan')
                );
                if (! empty($bukanNormal)) {
                    $query->whereNotIn('aksi', $bukanNormal);
                }
            }
        }

        // 5. Filter Aksi Spesifik
        if ($aksiDiminta !== '') {
            $query->where('aksi', $aksiDiminta);
        }

        // 6. Filter Rentang Tanggal (range timestamp agar B-Tree idx_audit_created terpakai, bukan whereDate)
        $dari = self::parseTanggalFilter($filters['date_from'] ?? null);
        if ($dari !== null) {
            $query->where('created_at', '>=', $dari->copy()->startOfDay());
        }

        $sampai = self::parseTanggalFilter($filters['date_to'] ?? null);
        if ($sampai !== null) {
            $query->where('created_at', '<', $sampai->copy()->addDay()->startOfDay());
        }

        return $query;
    }

    private static function parseTanggalFilter(mixed $nilai): ?Carbon
    {
        if (! is_string($nilai)) {
            return null;
        }

        $trimmed = trim($nilai);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('!Y-m-d', $trimmed);
        } catch (\Throwable) {
            return null;
        }
    }
}
