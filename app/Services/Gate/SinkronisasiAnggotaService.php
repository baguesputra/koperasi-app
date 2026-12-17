<?php

namespace App\Services\Gate;

use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\Departemen;
use App\Models\Divisi;
use App\Models\Jabatan;
use App\Models\Perusahaan;
use App\Models\SettingSimpanan;
use App\Models\Simpanan;
use App\Models\User;
use App\Services\Keuangan\JurnalKasService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class SinkronisasiAnggotaService
{
    /**
     * Petakan kode perusahaan Gate → cabang koperasi.
     * Kode Gate tidak berpola tunggal (TOP-*, DIV-*, DM-*, IT-*), jadi peta
     * eksplisit per kode; bukan tebak string.
     */
    public const CABANG_PER_KODE = [
        'DUTA' => 'Banjarmasin',
        'BM' => 'Samarinda',
        'DMP' => 'Palangka',
    ];

    public function __construct(
        private GateClient $gate,
        private JurnalKasService $jurnalKas,
        private SinkronisasiMasterService $master,
    ) {}

    public function sinkron(array $filter = [], bool $kering = false, ?int $aktorId = null, ?int $batas = null, int $grace = 2): array
    {
        try {
            return Cache::lock('gate-sync', 300)->block(
                10,
                fn () => $this->sinkronTerbatas($filter, $kering, $aktorId, $batas, $grace)
            );
        } catch (LockTimeoutException) {
            throw new RuntimeException('Sinkronisasi Gate sedang berjalan di proses lain. Coba lagi sebentar lagi.');
        }
    }

    private function sinkronTerbatas(array $filter, bool $kering, ?int $aktorId, ?int $batas, int $grace): array
    {
        if (! empty($filter['company_id']) && (strlen((string) $filter['company_id']) > 50 || ! preg_match('/^[A-Za-z0-9-]+$/', (string) $filter['company_id']))) {
            return ['baru' => [], 'diperbarui' => [], 'gagal' => ['company_id tidak valid.'], 'dilewati' => 0, 'nonaktif' => 0];
        }

        try {
            $this->master->sinkron($filter['company_id'] ?? null, $kering, $aktorId);
        } catch (\Throwable $e) {
            report($e);
        }

        $daftar = $this->gate->ambilKaryawan($filter);
        if ($batas) {
            $daftar = array_slice($daftar, 0, $batas);
        }

        $hasil = ['baru' => [], 'diperbarui' => [], 'gagal' => [], 'dilewati' => 0, 'nonaktif' => 0];

        foreach ($daftar as $baris) {
            $nik = trim((string) ($baris['nik'] ?? ''));
            $nama = trim((string) ($baris['name'] ?? ''));
            $gateId = $baris['id'] ?? null;

            if (! $nik || ! $nama || ! $gateId) {
                $hasil['dilewati']++;

                continue;
            }

            if ($kering) {
                $ada = Anggota::where('gate_id', $gateId)->orWhere('no_karyawan', $nik)->exists();
                $hasil[$ada ? 'diperbarui' : 'baru'][] = "{$nama} ({$nik})";

                continue;
            }

            try {
                $hasil[$this->sinkronSatu($baris, $aktorId)][] = "{$nama} ({$nik})";
            } catch (\Throwable $e) {
                report($e);
                $hasil['gagal'][] = "{$nama} ({$nik}): {$e->getMessage()}";
            }
        }

        // tandaiHilang hanya pada sinkron full-scope (tanpa filter/limit)
        $filterAktif = array_filter($filter, fn ($v) => $v !== null && $v !== '' && $v !== false);
        $skalaPenuh = $filterAktif === [] && ! $batas;

        if (! $kering && $skalaPenuh) {
            $hasil['nonaktif'] = $this->tandaiHilang($daftar, $grace);
        }

        if (! $kering && ($hasil['baru'] || $hasil['diperbarui'])) {
            AuditLog::catat(
                'sinkron_gate',
                'Sinkron karyawan GATE: '.count($hasil['baru']).' baru, '.count($hasil['diperbarui']).' diperbarui.',
                null,
                ['baru' => $hasil['baru'], 'diperbarui' => $hasil['diperbarui'], 'gagal' => $hasil['gagal']],
                $aktorId
            );
        }

        return $hasil;
    }

    private function tandaiHilang(array $daftar, int $grace): int
    {
        $adaGateId = collect($daftar)->map(fn ($b) => $b['id'] ?? null)->filter()->all();
        $adaNik = collect($daftar)->map(fn ($b) => trim((string) ($b['nik'] ?? '')))->filter()->all();

        $query = Anggota::whereNotNull('gate_id')->where('status', 'aktif');
        if ($adaGateId) {
            $query->whereNotIn('gate_id', $adaGateId);
        }
        if ($adaNik) {
            $query->whereNotIn('no_karyawan', $adaNik);
        }

        // Jaring pengaman: jika ada lebih dari 5 anggota Gate, batasi maksimal 20%
        // nonaktif per run agar kegagalan Gate parsial tidak langsung mematikan massal.
        $totalGate = Anggota::whereNotNull('gate_id')->count();
        $maxNonaktif = $totalGate > 5 ? max(1, (int) ceil($totalGate * 0.2)) : PHP_INT_MAX;

        $count = 0;
        $melebihiBatas = false;
        $query->chunkById(200, function ($rows) use ($grace, $maxNonaktif, &$count, &$melebihiBatas) {
            foreach ($rows as $anggota) {
                $miss = ((int) $anggota->getRawOriginal('gate_miss_count', 0)) + 1;
                $nonaktif = $miss >= $grace;

                if ($nonaktif && $count >= $maxNonaktif) {
                    $melebihiBatas = true;

                    continue;
                }

                $anggota->update([
                    'gate_miss_count' => $miss,
                    'gate_synced_at' => now(),
                    'status' => $nonaktif ? 'nonaktif' : $anggota->status,
                ]);

                if ($nonaktif) {
                    if ($anggota->user_id) {
                        User::whereKey($anggota->user_id)->update(['status' => 'nonaktif']);
                    }
                    AuditLog::catat(
                        'sinkron_gate_nonaktif',
                        "Anggota {$anggota->nama} ({$anggota->no_karyawan}) hilang dari GATE {$miss}x — dinonaktifkan otomatis.",
                        ['status' => 'aktif'],
                        ['status' => 'nonaktif', 'gate_miss_count' => $miss]
                    );
                    $count++;
                }
            }
        });

        if ($melebihiBatas) {
            Log::warning('GATE tandaiHilang melebihi batas aman per run, deaktivasi ditahan', [
                'dideaktifkan' => $count,
                'batas' => $maxNonaktif,
            ]);
        }

        return $count;
    }

    public static function cabangUntukKode(?string $kode): ?string
    {
        if (! $kode) {
            return null;
        }

        return self::CABANG_PER_KODE[strtoupper(trim($kode))] ?? null;
    }

    private function sinkronSatu(array $baris, ?int $aktorId): string
    {
        return DB::transaction(function () use ($baris, $aktorId) {
            $nik = trim((string) ($baris['nik'] ?? ''));
            $nama = trim((string) ($baris['name'] ?? ''));
            $email = trim((string) ($baris['email'] ?? ''));
            $gateId = $baris['id'] ?? null;

            if (! $nik || ! $nama || ! $gateId) {
                throw new RuntimeException('Data Gate tidak lengkap (nik/nama/id).');
            }

            $noHp = $this->normalisasiHp($baris['whatsapp_number'] ?? null);
            $fotoUrl = $this->normalisasiFoto($baris['photo_url'] ?? $baris['photo'] ?? null);
            $posisi = $baris['position'] ?? null;

            if (is_array($posisi)) {
                $department = $posisi['department']['name'] ?? $posisi['department']['code'] ?? null;
                $deptGateId = $posisi['department']['id'] ?? $posisi['department_id'] ?? null;
                $jabGateId = $posisi['id'] ?? null;
                $namaJabatan = trim((string) ($posisi['name'] ?? ''));
                $compGateId = $baris['company_id'] ?? $posisi['company_id'] ?? null;
                $divGateId = $posisi['division']['id'] ?? $posisi['division_id'] ?? null;
            } else {
                $jabGateId = ! empty($baris['position_id']) ? $baris['position_id'] : null;
                $deptGateId = ! empty($baris['department_id']) ? $baris['department_id'] : null;
                $divGateId = ! empty($baris['division_id']) ? $baris['division_id'] : null;
                $compGateId = $baris['company_id'] ?? null;
                $namaJabatan = '';
                $department = null;
            }

            $jabatanRow = $jabGateId ? Jabatan::where('gate_id', $jabGateId)->first() : null;
            $departemenRow = $deptGateId
                ? Departemen::where('gate_id', $deptGateId)->first()
                : ($jabatanRow?->departemen_id ? Departemen::find($jabatanRow->departemen_id) : null);
            $divisiRow = $divGateId
                ? Divisi::where('gate_id', $divGateId)->first()
                : ($jabatanRow?->division_id ? Divisi::find($jabatanRow->division_id) : null);

            $departemenId = $departemenRow?->id;
            $divisiId = $divisiRow?->id;
            $jabatanId = $jabatanRow?->id;

            if (! $namaJabatan && $jabatanRow) {
                $namaJabatan = $jabatanRow->nama;
            }
            if (! $department && $departemenRow) {
                $department = $departemenRow->nama;
            }

            // Rantai company via position->dept/div (baris /api/users tanpa company_id) — master wajib sync dulu
            if (! $compGateId) {
                $compGateId = $jabatanRow?->perusahaan?->gate_id
                    ?? $departemenRow?->perusahaan?->gate_id
                    ?? $divisiRow?->perusahaan?->gate_id;
            }

            $perusahaan = ! empty($compGateId)
                ? Perusahaan::where('gate_id', $compGateId)->first()
                : null;

            $user = User::where('gate_id', $gateId)->first()
                ?? User::where('no_karyawan', $nik)->first();

            if ($email && $user?->email !== $email) {
                $pemilikEmail = User::where('email', $email)
                    ->when($user, fn ($q) => $q->whereKeyNot($user->getKey()))
                    ->first();

                if ($pemilikEmail && ! $pemilikEmail->gate_id && ! $pemilikEmail->anggota?->gate_id) {
                    $pemilikEmail->update(['email' => null]);
                } elseif ($pemilikEmail && $pemilikEmail->no_karyawan !== $nik) {
                    throw new RuntimeException("Email {$email} sudah dipakai akun lain.");
                }
            }

            if (! $user) {
                $user = User::create([
                    'name' => $nama,
                    'email' => $email ?: null,
                    'no_karyawan' => $nik,
                    'gate_id' => $gateId,
                    // Login lokal dihapus (SSO-only): tanpa password yang bisa ditebak.
                    'password' => Hash::make(Str::random(32)),
                    'harus_ganti_password' => false,
                ]);
                $user->assignRole('anggota');
            } else {
                $user->update([
                    'name' => $nama,
                    'email' => $email ?: $user->email,
                    'gate_id' => $user->gate_id ?: $gateId,
                ]);
            }

            $anggota = Anggota::where('gate_id', $gateId)->lockForUpdate()->first()
                ?? Anggota::where('no_karyawan', $nik)->lockForUpdate()->first();

            if ($anggota && $anggota->gate_id && (string) $anggota->gate_id !== (string) $gateId) {
                throw new RuntimeException("NIK {$nik} terdaftar pada data GATE lain.");
            }

            $aktifGate = array_key_exists('is_active', $baris) ? (bool) $baris['is_active'] : null;

            $baru = ! $anggota;
            if ($baru) {
                $statusAwal = $aktifGate === false ? 'nonaktif' : 'aktif';
                $anggota = Anggota::create([
                    'user_id' => $user->id,
                    'gate_id' => $gateId,
                    'gate_synced_at' => now(),
                    'gate_miss_count' => 0,
                    'perusahaan_id' => $perusahaan?->id,
                    'departemen_id' => $departemenId,
                    'divisi_id' => $divisiId,
                    'jabatan_id' => $jabatanId,
                    'no_anggota' => Anggota::generateNoAnggota(),
                    'no_karyawan' => $nik,
                    'no_ktp' => preg_match('/^\d{16}$/', $nik) ? $nik : null,
                    'nama' => $nama,
                    'cabang' => self::cabangUntukKode($perusahaan?->kode) ?? 'Banjarmasin',
                    'unit_bisnis' => $perusahaan?->nama ?? $department ?? 'Operasional',
                    'department' => $department,
                    'jabatan' => $namaJabatan ?: 'staff',
                    'tanggal_mulai_kerja' => now(),
                    'tanggal_jadi_anggota' => now(),
                    'no_hp' => $noHp,
                    'foto_url' => $fotoUrl,
                    'status' => $statusAwal,
                ]);
                if ($statusAwal === 'nonaktif') {
                    $user->update(['status' => 'nonaktif']);
                    $user->tokens()->delete();
                }
                $this->catatSimpananPokok($anggota, $aktorId);
            } else {
                $pulih = $anggota->status === 'nonaktif' && $aktifGate !== false;
                $statusBaru = $aktifGate === false ? 'nonaktif' : ($pulih ? 'aktif' : $anggota->status);

                $anggota->update([
                    'user_id' => $anggota->user_id ?? $user->id,
                    'gate_id' => $anggota->gate_id ?? $gateId,
                    'gate_synced_at' => now(),
                    'gate_miss_count' => 0,
                    'perusahaan_id' => $perusahaan?->id ?? $anggota->perusahaan_id,
                    'departemen_id' => $departemenId ?? $anggota->departemen_id,
                    'divisi_id' => $divisiId ?? $anggota->divisi_id,
                    'jabatan_id' => $jabatanId ?? $anggota->jabatan_id,
                    'no_karyawan' => $nik,
                    'nama' => $nama,
                    'unit_bisnis' => $perusahaan?->nama ?? $department ?? $anggota->unit_bisnis,
                    'department' => $department ?? $anggota->department,
                    'jabatan' => $namaJabatan ?: $anggota->jabatan,
                    'no_hp' => $noHp ?? $anggota->no_hp,
                    'foto_url' => $fotoUrl ?? $anggota->foto_url,
                    'status' => $statusBaru,
                ]);

                if ($statusBaru === 'nonaktif' && $user->status !== 'nonaktif') {
                    $user->update(['status' => 'nonaktif']);
                    $user->tokens()->delete();
                } elseif ($pulih && $user->status === 'nonaktif') {
                    $user->update(['status' => 'aktif']);
                }
            }

            return $baru ? 'baru' : 'diperbarui';
        });
    }

    /**
     * Daftarkan karyawan Gate sebagai user+anggota (untuk auto-provision saat login SSO).
     * Memakai jalur sinkronSatu yang sama: role anggota + simpanan pokok ikut dibuat.
     */
    public function provisiDariGate(array $baris, ?int $aktorId = null): User
    {
        $nik = trim((string) ($baris['nik'] ?? ''));
        if (! $nik) {
            throw new RuntimeException('Data Gate tidak lengkap (nik).');
        }

        $this->sinkronSatu($baris, $aktorId);

        return User::where('no_karyawan', $nik)->firstOrFail();
    }

    /**
     * Perkaya user+anggota dari data Gate secara non-destruktif (untuk refresh
     * saat login SSO): hanya mengisi kolom yang masih kosong, tidak menimpa
     * edit manual admin. Berbeda dengan sinkron massal yang menimpa dari Gate.
     */
    public function enrichDariGate(User $user, array $baris): void
    {
        DB::transaction(function () use ($user, $baris) {
            $fotoUrl = $this->normalisasiFoto($baris['photo_url'] ?? $baris['photo'] ?? null);
            $noHp = $this->normalisasiHp($baris['whatsapp_number'] ?? null);
            $aktifGate = array_key_exists('is_active', $baris) ? (bool) $baris['is_active'] : null;

            $existingGateId = trim((string) ($user->gate_id ?? '')) ?: null;
            $incomingGateId = trim((string) ($baris['id'] ?? '')) ?: null;
            $gateId = $existingGateId;

            if ($gateId === null && $incomingGateId !== null) {
                $dipakaiUserLain = User::where('gate_id', $incomingGateId)
                    ->where('id', '!=', $user->id)
                    ->exists();
                if (! $dipakaiUserLain) {
                    $gateId = $incomingGateId;
                }
            }

            $user->update([
                'gate_id' => $gateId,
                'no_karyawan' => $user->no_karyawan ?: (trim((string) ($baris['nik'] ?? '')) ?: null),
                'name' => trim((string) ($baris['name'] ?? '')) ?: $user->name,
                'status' => $aktifGate === false ? 'nonaktif' : ($user->status ?? 'aktif'),
            ]);

            $anggota = $user->anggota;
            if (! $anggota) {
                return;
            }

            $posisi = $baris['position'] ?? null;
            $deptGateId = is_array($posisi)
                ? ($posisi['department']['id'] ?? $posisi['department_id'] ?? null)
                : ($baris['department_id'] ?? null);
            $jabGateId = is_array($posisi)
                ? ($posisi['id'] ?? null)
                : ($baris['position_id'] ?? null);
            $divGateId = is_array($posisi)
                ? ($posisi['division']['id'] ?? $posisi['division_id'] ?? null)
                : ($baris['division_id'] ?? null);

            $jabatan = $jabGateId ? Jabatan::where('gate_id', $jabGateId)->first() : null;
            $departemen = $deptGateId
                ? Departemen::where('gate_id', $deptGateId)->first()
                : ($jabatan?->departemen_id ? Departemen::find($jabatan->departemen_id) : null);
            $divisi = $divGateId
                ? Divisi::where('gate_id', $divGateId)->first()
                : ($jabatan?->division_id ? Divisi::find($jabatan->division_id) : null);

            $compGateId = $baris['company_id']
                ?? (is_array($posisi) ? ($posisi['company_id'] ?? null) : null)
                ?? $jabatan?->perusahaan?->gate_id
                ?? $departemen?->perusahaan?->gate_id
                ?? $divisi?->perusahaan?->gate_id;

            $perusahaan = ! empty($compGateId)
                ? Perusahaan::where('gate_id', $compGateId)->first()
                : null;

            $anggota->update([
                'gate_id' => $anggota->gate_id ?? ($baris['id'] ?? null),
                'gate_synced_at' => now(),
                'gate_miss_count' => 0,
                'perusahaan_id' => $anggota->perusahaan_id ?? $perusahaan?->id,
                'departemen_id' => $anggota->departemen_id ?? $departemen?->id,
                'jabatan_id' => $anggota->jabatan_id ?? $jabatan?->id,
                'divisi_id' => $anggota->divisi_id ?? $divisi?->id,
                'department' => $anggota->department ?? $departemen?->nama,
                'jabatan' => ($anggota->jabatan && $anggota->jabatan !== 'staff')
                    ? $anggota->jabatan
                    : ($jabatan?->nama ?? $anggota->jabatan),
                'no_hp' => $anggota->no_hp ?? $noHp,
                'foto_url' => $anggota->foto_url ?? $fotoUrl,
                'status' => $aktifGate === false ? 'nonaktif' : $anggota->status,
            ]);
        });
    }

    private function normalisasiFoto(mixed $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '' || strlen($url) > 500) {
            return null;
        }

        return preg_match('#^https?://#i', $url) ? $url : null;
    }

    private function normalisasiHp(mixed $nomor): ?string
    {
        $bersih = preg_replace('/[^0-9+]/', '', (string) $nomor);
        if (! $bersih) {
            return null;
        }
        if (str_starts_with($bersih, '+62')) {
            return $bersih;
        }
        if (str_starts_with($bersih, '62')) {
            return '+'.$bersih;
        }
        if (str_starts_with($bersih, '0')) {
            return $bersih;
        }

        return null;
    }

    private function catatSimpananPokok(Anggota $anggota, ?int $aktorId): void
    {
        $nominalPokok = SettingSimpanan::where('jenis', 'pokok')->value('nominal') ?? 50_000;

        $simpanan = Simpanan::firstOrCreate(
            ['anggota_id' => $anggota->id, 'jenis' => 'pokok'],
            [
                'jumlah' => $nominalPokok,
                'bulan_periode' => now()->format('Y-m'),
                'tanggal_input' => now(),
                'input_by' => $aktorId ?? $anggota->user_id,
            ]
        );

        if (! $simpanan->wasRecentlyCreated) {
            return;
        }

        $this->jurnalKas->catat(
            tipe: 'masuk',
            kategori: 'simpanan_pokok_masuk',
            kantong: 'simpanan',
            jumlah: $nominalPokok,
            keterangan: "Simpanan pokok {$anggota->nama}",
            referensiId: $anggota->id,
            tanggal: now()->format('Y-m-d'),
            userId: $aktorId ?? $anggota->user_id,
            subJudul: 'Simpanan pokok masuk',
        );
    }
}
