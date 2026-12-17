<?php

declare(strict_types=1);

use App\Models\Anggota;
use App\Models\KasKoperasi;
use App\Models\Pinjaman;
use App\Models\RekeningAnggota;
use App\Models\Simpanan;
use App\Models\User;
use App\Services\Pinjaman\PerhitunganBungaService;
use App\Services\Security\PinSecurityService;
use Database\Seeders\KasKoperasiFinalizerSeeder;
use Database\Seeders\KasKoperasiSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingBungaSeeder;
use Database\Seeders\SettingChipNominalSeeder;
use Database\Seeders\SettingLimitPinjamanSeeder;
use Database\Seeders\SettingSimpananSeeder;
use Database\Seeders\SettingTabunganSeeder;
use Database\Seeders\TabelTenorSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

$root = dirname(__DIR__, 2);

require $root.'/vendor/autoload.php';

// Pastikan cache konfigurasi/route lama tidak mengoverride env SQLite E2E.
foreach (['config.php', 'routes-v7.php', 'events.php'] as $cacheFile) {
    $cachePath = $root.'/bootstrap/cache/'.$cacheFile;
    if (file_exists($cachePath)) {
        @unlink($cachePath);
    }
}

$dbPath = realpath($root).DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'e2e.sqlite';
foreach ([$dbPath, $dbPath.'-shm', $dbPath.'-wal'] as $file) {
    if (file_exists($file)) {
        @unlink($file);
    }
}
touch($dbPath);

putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE='.$dbPath);
putenv('BCRYPT_ROUNDS=4');
$_ENV['DB_CONNECTION'] = 'sqlite';
$_ENV['DB_DATABASE'] = $dbPath;
$_ENV['BCRYPT_ROUNDS'] = '4';
$_SERVER['DB_CONNECTION'] = 'sqlite';
$_SERVER['DB_DATABASE'] = $dbPath;
$_SERVER['BCRYPT_ROUNDS'] = '4';

$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Guardrail mutlak: jangan pernah sentuh MySQL / DB lain.
$activeDriver = (string) config('database.default');
$activeDb = str_replace('\\', '/', (string) config('database.connections.sqlite.database'));
if ($activeDriver !== 'sqlite' || ! str_ends_with($activeDb, 'database/e2e.sqlite')) {
    fwrite(STDERR, "ABORT: E2E setup menolak berjalan di luar database/e2e.sqlite (driver={$activeDriver}, db={$activeDb}).\n");
    exit(1);
}

$exit = Artisan::call('migrate:fresh', [
    '--force' => true,
]);

if ($exit !== 0) {
    fwrite(STDERR, Artisan::output());
    exit($exit);
}

foreach ([
    PermissionSeeder::class,
    RoleSeeder::class,
    UserSeeder::class,
    TabelTenorSeeder::class,
    SettingBungaSeeder::class,
    SettingLimitPinjamanSeeder::class,
    SettingSimpananSeeder::class,
    SettingTabunganSeeder::class,
    SettingChipNominalSeeder::class,
    KasKoperasiSeeder::class,
    KasKoperasiFinalizerSeeder::class,
] as $seederClass) {
    Artisan::call('db:seed', [
        '--class' => $seederClass,
        '--force' => true,
    ]);
}

KasKoperasi::firstOrCreate([], [
    'saldo_pinjaman' => 0,
    'saldo_dana_sosial' => 0,
    'saldo_pengembalian_simpanan' => 0,
    'saldo_simpanan' => 0,
    'saldo_bank' => 500_000_000,
    'saldo_kas_kecil' => 50_000_000,
]);
KasKoperasi::query()->update([
    'saldo_bank' => 500_000_000,
    'saldo_kas_kecil' => 50_000_000,
]);

$pinService = app(PinSecurityService::class);

$staffList = [
    'SPADM-000001' => null,
    'ADM-000001' => null,
    'BEN-000001' => null,
    'KET-000001' => null,
    'WAS-000001' => 1,
    'WAS-000002' => 2,
    'WAS-000003' => 3,
];

foreach ($staffList as $noKaryawan => $jabatanPengawas) {
    $staff = User::where('no_karyawan', $noKaryawan)->firstOrFail();
    $updates = [
        'status' => 'aktif',
        'harus_ganti_password' => false,
    ];
    if ($jabatanPengawas !== null) {
        $updates['jabatan_pengawas'] = $jabatanPengawas;
    }
    $staff->update($updates);
    $pinService->setupPin($staff->fresh(), '123456');
}

// Anggota E2E utama (bebas pinjaman/tabungan berjalan agar golden path pinjaman & tabungan deterministik)
$u1 = User::create([
    'name' => 'Anggota E2E Satu',
    'no_karyawan' => 'E2E-000001',
    'email' => 'e2e.satu@koperasi.test',
    'password' => Hash::make('E2E-000001'),
    'harus_ganti_password' => false,
    'status' => 'aktif',
]);
$u1->assignRole('anggota');
$pinService->setupPin($u1->fresh(), '123456');

$a1 = Anggota::create([
    'user_id' => $u1->id,
    'no_anggota' => 'ANG-E2E-0001',
    'no_karyawan' => 'E2E-000001',
    'nama' => 'Anggota E2E Satu',
    'cabang' => 'Banjarmasin',
    'unit_bisnis' => 'Operasional',
    'jabatan' => 'staff',
    'tanggal_mulai_kerja' => now()->subYears(3),
    'tanggal_jadi_anggota' => now()->subYears(2),
    'no_hp' => null,
    'status' => 'aktif',
]);

RekeningAnggota::create([
    'anggota_id' => $a1->id,
    'nama_bank' => 'BCA',
    'no_rekening' => '1234567890',
    'atas_nama' => 'Anggota E2E Satu',
    'is_default' => true,
]);

Simpanan::create([
    'anggota_id' => $a1->id,
    'jenis' => 'pokok',
    'jumlah' => 50_000,
    'bulan_periode' => now()->format('Y-m'),
    'tanggal_input' => now()->subYears(2),
    'input_by' => 1,
]);

// Anggota E2E kedua dengan pinjaman menunggak untuk uji Penghapusan 3/3 Pengawas Paralel
$u2 = User::create([
    'name' => 'Anggota Menunggak E2E',
    'no_karyawan' => 'E2E-000002',
    'email' => 'e2e.menunggak@koperasi.test',
    'password' => Hash::make('E2E-000002'),
    'harus_ganti_password' => false,
    'status' => 'aktif',
]);
$u2->assignRole('anggota');

$a2 = Anggota::create([
    'user_id' => $u2->id,
    'no_anggota' => 'ANG-E2E-0002',
    'no_karyawan' => 'E2E-000002',
    'nama' => 'Anggota Menunggak E2E',
    'cabang' => 'Banjarmasin',
    'unit_bisnis' => 'Operasional',
    'jabatan' => 'staff',
    'tanggal_mulai_kerja' => now()->subYears(3),
    'tanggal_jadi_anggota' => now()->subYears(2),
    'no_hp' => null,
    'status' => 'aktif',
]);

$pinjamanMenunggak = Pinjaman::create([
    'anggota_id' => $a2->id,
    'pengaju_user_id' => $u2->id,
    'nomor_dokumen' => 'PINJ-E2E-0001',
    'nominal' => 1_500_000,
    'nominal_diminta' => 1_500_000,
    'nominal_disetujui_bendahara' => 1_500_000,
    'nominal_disetujui' => 1_500_000,
    'tenor_bulan' => 3,
    'tenor_diminta' => 3,
    'tenor_disetujui_bendahara' => 3,
    'tenor_disetujui' => 3,
    'persentase_bunga' => 1.0,
    'keperluan' => 'Fixture penghapusan pinjaman E2E',
    'snapshot_bank' => 'BCA',
    'snapshot_no_rekening' => '9988776655',
    'snapshot_atas_nama' => 'Anggota Menunggak E2E',
    'status' => 'aktif',
    'tanggal_pengajuan' => now()->subMonths(4)->toDateString(),
    'disetujui_pada' => now()->subMonths(4),
    'disetujui_ketua_pada' => now()->subMonths(4),
    'tanggal_pencairan' => now()->subMonths(4)->toDateString(),
]);

$jadwal = app(PerhitunganBungaService::class)->buatJadwal(1_500_000, 3, 1.0);
foreach ($jadwal as $idx => $row) {
    $pinjamanMenunggak->angsuran()->create([
        'cicilan_ke' => $row['cicilan_ke'],
        'nominal_pokok' => $row['nominal_pokok'],
        'nominal_bunga' => $row['nominal_bunga'],
        'total_bayar' => $row['total_bayar'],
        'status' => 'belum_bayar',
        'tanggal_jatuh_tempo' => now()->subMonths(3 - $idx)->endOfMonth()->toDateString(),
    ]);
}

fwrite(STDOUT, "E2E SQLite siap di {$activeDb}\n");
