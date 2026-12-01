<?php

use App\Http\Controllers\Admin\PinjamanController as AdminPinjamanController;
use App\Http\Controllers\Admin\TabunganController as AdminTabunganController;
use App\Http\Controllers\AnggotaBuktiResignController;
use App\Http\Controllers\AnggotaController;
use App\Http\Controllers\API\AnggotaController as ApiAnggotaController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\MobileSsoController;
use App\Http\Controllers\Auth\SsoController;
use App\Http\Controllers\Bendahara\AngsuranController;
use App\Http\Controllers\Bendahara\PencairanPinjamanController;
use App\Http\Controllers\Bendahara\PencairanResignController;
use App\Http\Controllers\Bendahara\PengajuanLimitController as BendaharaPengajuanLimitController;
use App\Http\Controllers\Bendahara\PercepatanController as BendaharaPercepatanController;
use App\Http\Controllers\Bendahara\PinjamanController as BendaharaPinjamanController;
use App\Http\Controllers\Bendahara\SimpananController as BendaharaSimpananController;
use App\Http\Controllers\Bendahara\TabunganController as BendaharaTabunganController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\JurnalKasController;
use App\Http\Controllers\KasKoperasiController;
use App\Http\Controllers\Ketua\AktivasiController as KetuaAktivasiController;
use App\Http\Controllers\Ketua\PengajuanLimitController as KetuaPengajuanLimitController;
use App\Http\Controllers\Ketua\PercepatanController as KetuaPercepatanController;
use App\Http\Controllers\Ketua\PinjamanController as KetuaPinjamanController;
use App\Http\Controllers\Ketua\TabunganController as KetuaTabunganController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\MigrasiController;
use App\Http\Controllers\Pengaturan\PenggunaController;
use App\Http\Controllers\PengaturanController;
use App\Http\Controllers\PengeluaranController;
use App\Http\Controllers\Pengurus\PenghapusanPinjamanController;
use App\Http\Controllers\PersetujuanController;
use App\Http\Controllers\PinjamanBuktiController;
use App\Http\Controllers\PinjamanController;
use App\Http\Controllers\Portal\AktivasiController as PortalAktivasiController;
use App\Http\Controllers\Portal\DashboardController as PortalDashboardController;
use App\Http\Controllers\Portal\PengajuanLimitController as PortalPengajuanLimitController;
use App\Http\Controllers\Portal\PercepatanController as PortalPercepatanController;
use App\Http\Controllers\Portal\PinjamanController as PortalPinjamanController;
use App\Http\Controllers\Portal\ProfilController;
use App\Http\Controllers\Portal\RiwayatController;
use App\Http\Controllers\Portal\ShuController as PortalShuController;
use App\Http\Controllers\Portal\TabunganController as PortalTabunganController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\Security\PinSecurityController;
use App\Http\Controllers\ShuController;
use App\Http\Controllers\SimpananController;
use App\Http\Controllers\TabunganBuktiController;
use App\Http\Controllers\TabunganController;
use App\Http\Controllers\VerifikasiController;
use App\Services\Persetujuan\PersetujuanHubService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// --------------------- Portal SSO -------------------------
Route::get('/auth/sso/redirect', [SsoController::class, 'redirect'])->name('sso.redirect');
Route::get('/auth/sso/mobile', [MobileSsoController::class, 'redirect'])->name('sso.mobile.redirect');
Route::match(['get', 'post'], '/auth/sso/callback', [SsoController::class, 'callback'])
    ->name('sso.callback')
    ->middleware('throttle:sso-callback');
Route::get('/auth/sso/logout', [SsoController::class, 'logout'])->name('sso.logout');
Route::match(['get', 'post'], '/auth/sso/slo', [SsoController::class, 'slo'])->name('sso.slo');
Route::get('/auth/sso/metadata', [SsoController::class, 'metadata'])->name('sso.metadata');

// Exchange web SSO session for a Sanctum token (mobile apps that
// completed the browser SSO flow; web session cookie required).
Route::post('/api/v1/sso/token', [ApiAnggotaController::class, 'ssoToken'])
    ->middleware(['auth', 'throttle:api'])
    ->name('api.sso.token');

// Dokumentasi API interaktif berbasis Inertia + React (53 endpoint aktif).
// Dilindungi middleware auth agar skema internal tidak terekspos ke publik internet.
Route::get('/api/documentation', fn () => Inertia::render('ApiDocs/Index', [
    'authMode' => config('auth.mode', 'local'),
]))
    ->middleware('auth')
    ->name('api.documentation');

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }

    return redirect()->route('sso.redirect');
});

// ==========================================
// PORTAL ANGGOTA
// ==========================================
Route::middleware(['auth', 'permission:portal.akses'])->prefix('portal')->name('portal.')->group(function () {
    // ------------ Aktivasi (anggota nonaktif, di luar guard aktif) ----------------
    Route::get('/aktivasi', [PortalAktivasiController::class, 'landing'])->name('aktivasi.landing');
    Route::get('/aktivasi/form', [PortalAktivasiController::class, 'create'])->name('aktivasi.create');
    Route::post('/aktivasi', [PortalAktivasiController::class, 'store'])->name('aktivasi.store')->middleware('idempotent');

    // Menu Utama
    Route::get('/dashboard', [PortalDashboardController::class, 'index'])->name('dashboard')->middleware('anggota.aktif');
    Route::get('/riwayat', [RiwayatController::class, 'index'])->name('riwayat')->middleware('anggota.aktif');

    Route::middleware('anggota.aktif')->group(function () {
        // ------------ Pinjaman -----------------
        Route::get('/pinjaman/ajukan', [PortalPinjamanController::class, 'create'])->name('pinjaman.create');
        Route::get('/pinjaman/{pinjaman}/edit', [PortalPinjamanController::class, 'edit'])->name('pinjaman.edit');
        Route::post('/pinjaman/cek-nominal', [PortalPinjamanController::class, 'cekNominal'])->name('pinjaman.cek-nominal');
        Route::post('/pinjaman/simulasi', [PortalPinjamanController::class, 'simulasi'])->name('pinjaman.simulasi');
        Route::post('/pinjaman', [PortalPinjamanController::class, 'store'])->name('pinjaman.store')->middleware('idempotent');
        Route::put('/pinjaman/{pinjaman}', [PortalPinjamanController::class, 'update'])->name('pinjaman.update')->middleware('idempotent');
        Route::post('/pinjaman/{pinjaman}/batal', [PortalPinjamanController::class, 'batal'])->name('pinjaman.batal')->middleware('idempotent');

        // ------------ Profile ----------------
        Route::get('/profil', [ProfilController::class, 'index'])->name('profil');
        Route::post('/profil/rekening', [ProfilController::class, 'storeRekening'])->name('profil.rekening.store');
        Route::put('/profil/rekening/{rekening}', [ProfilController::class, 'updateRekening'])->name('profil.rekening.update');
        Route::put('/profil/rekening/{rekening}/default', [ProfilController::class, 'setDefaultRekening'])->name('profil.rekening.default');
        Route::delete('/profil/rekening/{rekening}', [ProfilController::class, 'destroyRekening'])->name('profil.rekening.destroy');

        // ------------ Pengajuan Limit ----------------
        Route::get('/pengajuan-limit', [PortalPengajuanLimitController::class, 'create'])->name('pengajuan-limit.create');
        Route::post('/pengajuan-limit/cek-nominal', [PortalPengajuanLimitController::class, 'cekNominal'])->name('pengajuan-limit.cek-nominal');
        Route::post('/pengajuan-limit', [PortalPengajuanLimitController::class, 'store'])->name('pengajuan-limit.store')->middleware('idempotent');

        // ------------ Perubahan Tenor ----------------
        Route::get('/percepatan', [PortalPercepatanController::class, 'create'])->name('percepatan.create');
        Route::post('/percepatan', [PortalPercepatanController::class, 'store'])->name('percepatan.store')->middleware('idempotent');
        Route::post('/percepatan/preview', [PortalPercepatanController::class, 'preview'])->name('percepatan.preview');

        // ------------ Tabungan Anggota ----------------
        Route::get('/tabungan', [PortalTabunganController::class, 'index'])->name('tabungan.index');
        Route::post('/tabungan/buka', [PortalTabunganController::class, 'buka'])->name('tabungan.buka')->middleware('idempotent');
        Route::post('/tabungan/setor', [PortalTabunganController::class, 'setor'])->name('tabungan.setor')->middleware('idempotent');
        Route::post('/tabungan/tarik', [PortalTabunganController::class, 'tarik'])->name('tabungan.tarik')->middleware('idempotent');

        // ------------ Penyaluran SHU Anggota ----------------
        Route::post('/shu/{detail}/pilih', [PortalShuController::class, 'pilih'])->name('shu.pilih')->middleware('idempotent');
    });
});

// ==========================================
// DASHBOARD KOPERASI (Admin/Bendahara/Ketua)
// ==========================================
Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::get('/persetujuan', [PersetujuanController::class, 'index'])
    ->middleware(['auth', 'permission:'.implode('|', PersetujuanHubService::ALL_PERMISSIONS)])
    ->name('persetujuan.index');

// ==========================================
// LIHAT DATA (Admin/Bendahara/Ketua)
// ==========================================
Route::middleware(['auth', 'permission:anggota.lihat'])->group(function () {
    Route::get('/anggota', [AnggotaController::class, 'index'])->name('anggota.index');
});

Route::middleware(['auth', 'permission:pinjaman.lihat'])->group(function () {
    Route::get('/pinjaman', [PinjamanController::class, 'index'])->name('pinjaman.index');
    Route::get('/pinjaman/{pinjaman}', [PinjamanController::class, 'show'])->name('pinjaman.show');
    Route::get('/pinjaman/{pinjaman}/cetak-bukti', [PinjamanController::class, 'cetakBukti'])->name('pinjaman.cetak-bukti');
});

Route::middleware('auth')->group(function () {
    Route::get('/pinjaman/{pinjaman}/bukti-pencairan', [PinjamanBuktiController::class, 'show'])
        ->name('pinjaman.bukti-pencairan');
});

// ==========================================
// VERIFIKASI BUKTI PINJAMAN (Public via QR Code)
// ==========================================
Route::get('/verifikasi/bukti/{pinjaman}', [VerifikasiController::class, 'show'])
    ->name('verifikasi.bukti');
Route::get('/verifikasi/resign/{anggota}', [VerifikasiController::class, 'resign'])
    ->name('verifikasi.resign');

Route::middleware(['auth', 'permission:simpanan.lihat'])->group(function () {
    Route::get('/simpanan', [SimpananController::class, 'index'])->name('simpanan.index');
    Route::get('/simpanan/{anggota}', [SimpananController::class, 'show'])->name('simpanan.show');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/tabungan/bukti/pengajuan/{pengajuan}/{tipe?}', [TabunganBuktiController::class, 'pengajuan'])
        ->whereIn('tipe', ['setor', 'pencairan'])
        ->name('tabungan.bukti.pengajuan');
    Route::get('/tabungan/bukti/transaksi/{transaksi}', [TabunganBuktiController::class, 'transaksi'])
        ->name('tabungan.bukti.transaksi');
});

Route::middleware(['auth', 'permission:tabungan.lihat'])->group(function () {
    Route::get('/tabungan', [TabunganController::class, 'index'])->name('tabungan.index');
    Route::get('/tabungan/{rekening}', [TabunganController::class, 'show'])
        ->whereNumber('rekening')
        ->name('tabungan.show');
});

Route::middleware(['auth', 'permission:kas.lihat'])->group(function () {
    Route::get('/kas-koperasi', [KasKoperasiController::class, 'index'])->name('kas-koperasi.index');
});

Route::middleware(['auth', 'permission:jurnal.lihat'])->group(function () {
    Route::get('/jurnal-kas', [JurnalKasController::class, 'index'])->name('jurnal-kas.index');
});

// ==========================================
// LAPORAN
// ==========================================
Route::middleware(['auth', 'permission:laporan.lihat'])->prefix('laporan')->name('laporan.')->group(function () {
    Route::get('/', [LaporanController::class, 'index'])->name('index');
    Route::get('/{jenis}', [LaporanController::class, 'show'])->where('jenis', '[a-z0-9-]+')->name('show');
    Route::get('/{jenis}/pdf', [LaporanController::class, 'pdf'])->where('jenis', '[a-z0-9-]+')->name('pdf');
    Route::get('/{jenis}/export', [LaporanController::class, 'export'])->where('jenis', '[a-z0-9-]+')->name('export');
});

// ==========================================
// KAS KOPERASI - TOPUP (khusus Bendahara)
// ==========================================
Route::middleware(['auth', 'permission:kas.topup'])->group(function () {
    Route::post('/kas-koperasi/topup', [KasKoperasiController::class, 'topup'])->name('kas-koperasi.topup');
    Route::post('/kas-koperasi/sisih-kas-kecil', [KasKoperasiController::class, 'sisihKasKecil'])->name('kas-koperasi.sisih-kas-kecil')->middleware('idempotent');
    Route::post('/kas-koperasi/{jurnalKas}/batalkan', [KasKoperasiController::class, 'batalkan'])->name('kas-koperasi.batalkan')->middleware('idempotent');
});

// ==========================================
// KELOLA ANGGOTA (khusus Admin)
// ==========================================
Route::middleware(['auth', 'permission:anggota.kelola'])->group(function () {
    Route::post('/anggota', [AnggotaController::class, 'store'])->name('anggota.store');
    Route::put('/anggota/{anggota}', [AnggotaController::class, 'update'])->name('anggota.update');
    Route::get('/anggota/template', [AnggotaController::class, 'downloadTemplate'])->name('anggota.template');
    Route::get('/anggota/import', [AnggotaController::class, 'importIndex'])->name('anggota.import.index');
    Route::post('/anggota/import', [AnggotaController::class, 'import'])->name('anggota.import');
});

Route::middleware(['auth', 'permission:anggota.resign'])->group(function () {
    Route::get('/anggota/{anggota}/ringkasan-resign', [AnggotaController::class, 'ringkasanResign'])->name('anggota.ringkasan-resign');
    Route::post('/anggota/{anggota}/resign', [AnggotaController::class, 'resign'])->name('anggota.resign');
    Route::post('/anggota/{anggota}/aktifkan-kembali', [AnggotaController::class, 'aktifkanKembali'])->name('anggota.aktifkan-kembali');
});

Route::middleware(['auth', 'permission:anggota.resign|pinjaman.cairkan'])->group(function () {
    Route::get('/anggota/{anggota}/slip-resign', [AnggotaController::class, 'slipResign'])->name('anggota.slip-resign');
});

Route::middleware('auth')->group(function () {
    Route::get('/anggota/{anggota}/bukti-pencairan-resign', [AnggotaBuktiResignController::class, 'show'])->name('anggota.bukti-pencairan-resign');
});

// ==========================================
// PENGATURAN
// ==========================================
// Base GET /pengaturan requires at least one settings permission
Route::middleware([
    'auth',
    'permission:pengaturan.kelola|pengaturan.kebijakan.lihat|pengaturan.kebijakan.kelola|pengaturan.wa|pengaturan.organisasi|pengaturan.audit.lihat|user.kelola',
    'password.confirm',
])->group(function () {
    Route::get('/pengaturan', [PengaturanController::class, 'index'])->name('pengaturan.index');
});

// Kebijakan mutations (bunga, limit, tenor, simpanan, chip)
Route::middleware([
    'auth',
    'permission:pengaturan.kebijakan.kelola|pengaturan.kelola',
    'password.confirm',
])->group(function () {
    Route::post('/pengaturan/limit', [PengaturanController::class, 'storeLimit'])->name('pengaturan.limit.store');
    Route::put('/pengaturan/limit/{limit}', [PengaturanController::class, 'updateLimit'])->name('pengaturan.limit.update');
    Route::delete('/pengaturan/limit/{limit}', [PengaturanController::class, 'destroyLimit'])->name('pengaturan.limit.destroy');
    Route::post('/pengaturan/tenor', [PengaturanController::class, 'storeTenor'])->name('pengaturan.tenor.store');
    Route::put('/pengaturan/tenor/{tenor}', [PengaturanController::class, 'updateTenor'])->name('pengaturan.tenor.update');
    Route::delete('/pengaturan/tenor/{tenor}', [PengaturanController::class, 'destroyTenor'])->name('pengaturan.tenor.destroy');
    Route::post('/pengaturan/bunga', [PengaturanController::class, 'updateBunga'])->name('pengaturan.bunga.update');
    Route::post('/pengaturan/simpanan/{setting}', [PengaturanController::class, 'updateSimpanan'])->name('pengaturan.simpanan.update');
    Route::post('/pengaturan/chip', [PengaturanController::class, 'updateChip'])->name('pengaturan.chip.update');
    Route::post('/pengaturan/tabungan/bunga', [PengaturanController::class, 'updateBungaTabungan'])->name('pengaturan.tabungan.bunga.update');
    Route::post('/pengaturan/tabungan/ketentuan', [PengaturanController::class, 'updateKetentuanTabungan'])->name('pengaturan.tabungan.ketentuan.update');
});

// Organisasi GATE sync & settings
Route::middleware([
    'auth',
    'permission:pengaturan.organisasi|pengaturan.kelola',
    'password.confirm',
])->group(function () {
    Route::post('/pengaturan/sinkron-gate', [PengaturanController::class, 'sinkronGate'])->name('pengaturan.sinkron-gate');
    Route::post('/pengaturan/sinkron-master-gate', [PengaturanController::class, 'sinkronMasterGate'])->name('pengaturan.sinkron-master-gate');
    Route::post('/pengaturan/sinkron-semua-gate', [PengaturanController::class, 'sinkronSemuaGate'])->name('pengaturan.sinkron-semua-gate');
    Route::post('/pengaturan/jadwal-gate', [PengaturanController::class, 'simpanJadwalGate'])->name('pengaturan.jadwal-gate');
});

// WhatsApp (Baileys)
Route::middleware([
    'auth',
    'permission:pengaturan.wa|pengaturan.kelola',
    'password.confirm',
])->group(function () {
    Route::get('/pengaturan/wa', [PengaturanController::class, 'waData'])->name('pengaturan.wa.data');
    Route::post('/pengaturan/wa/logout', [PengaturanController::class, 'waLogout'])->name('pengaturan.wa.logout');
});

// Audit Log Export
Route::middleware([
    'auth',
    'permission:pengaturan.audit.lihat|pengaturan.kelola',
    'password.confirm',
])->group(function () {
    Route::get('/pengaturan/audit/export', [PengaturanController::class, 'exportAudit'])->name('pengaturan.audit.export');
});

// Kelola Role (khusus Super Admin)
Route::middleware([
    'auth',
    'permission:pengaturan.kelola',
    'password.confirm',
])->group(function () {
    Route::get('/role', [RoleController::class, 'index'])->name('role.index');
    Route::post('/role', [RoleController::class, 'store'])->name('role.store');
    Route::get('/role/{role}/edit', [RoleController::class, 'edit'])->name('role.edit');
    Route::put('/role/{role}', [RoleController::class, 'update'])->name('role.update');
    Route::delete('/role/{role}', [RoleController::class, 'destroy'])->name('role.destroy');
});

// ==========================================
// KELOLA PENGGUNA (khusus Admin, di dalam Pengaturan)
// ==========================================
Route::middleware(['auth', 'permission:user.kelola', 'password.confirm'])->prefix('pengaturan')->name('pengaturan.')->group(function () {
    Route::get('/pengguna', [PenggunaController::class, 'index'])->name('pengguna.index');
    Route::post('/pengguna', [PenggunaController::class, 'store'])->name('pengguna.store');
    Route::put('/pengguna/{user}', [PenggunaController::class, 'update'])->name('pengguna.update');
    Route::post('/pengguna/{user}/reset-password', [PenggunaController::class, 'resetPassword'])->name('pengguna.reset-password');
    Route::post('/pengguna/{user}/reset-pin', [PenggunaController::class, 'resetPin'])->name('pengguna.reset-pin');
    Route::post('/pengguna/{user}/toggle-status', [PenggunaController::class, 'toggleStatus'])->name('pengguna.toggle-status');
    Route::delete('/pengguna/{user}', [PenggunaController::class, 'destroy'])->name('pengguna.destroy');
});

// ==========================================
// KEAMANAN PIN & SCREEN LOCK
// ==========================================
// ponytail: throttle per user+IP (defense-in-depth lawan brute-force 6 digit).
Route::middleware(['auth', 'throttle:pin'])->prefix('security/pin')->name('security.pin.')->group(function () {
    Route::post('/setup', [PinSecurityController::class, 'setup'])->name('setup');
    Route::post('/verify-unlock', [PinSecurityController::class, 'verifyUnlock'])->name('verify-unlock');
});

// ==========================================
// PROSES ADMIN (verifikasi awal pinjaman)
// ==========================================
Route::middleware('auth')->prefix('admin')->name('admin.')->group(function () {
    Route::middleware('permission:pinjaman.tinjau-admin')->group(function () {
        Route::get('/pinjaman', [AdminPinjamanController::class, 'index'])->name('pinjaman.index');
        Route::post('/pinjaman/{pinjaman}/approve', [AdminPinjamanController::class, 'approve'])->name('pinjaman.approve')->middleware('idempotent');
        Route::post('/pinjaman/{pinjaman}/reject', [AdminPinjamanController::class, 'reject'])->name('pinjaman.reject')->middleware('idempotent');
    });

    Route::middleware('permission:tabungan.tinjau-admin')->group(function () {
        Route::get('/tabungan', [AdminTabunganController::class, 'index'])->name('tabungan.index');
        Route::post('/tabungan/buka/{rekening}/approve', [AdminTabunganController::class, 'approveBuka'])->name('tabungan.buka.approve')->middleware('idempotent');
        Route::post('/tabungan/buka/{rekening}/reject', [AdminTabunganController::class, 'rejectBuka'])->name('tabungan.buka.reject')->middleware('idempotent');
        Route::post('/tabungan/pengajuan/{pengajuan}/approve', [AdminTabunganController::class, 'approveTarik'])->name('tabungan.pengajuan.approve')->middleware('idempotent');
        Route::post('/tabungan/pengajuan/{pengajuan}/reject', [AdminTabunganController::class, 'rejectTarik'])->name('tabungan.pengajuan.reject')->middleware('idempotent');
    });
});

// ==========================================
// PROSES BENDAHARA
// ==========================================
Route::middleware('auth')->prefix('bendahara')->name('bendahara.')->group(function () {
    Route::middleware('permission:pinjaman.tinjau-bendahara')->group(function () {
        Route::get('/pinjaman', [BendaharaPinjamanController::class, 'index'])->name('pinjaman.index');
        Route::get('/pinjaman/{pinjaman}', [BendaharaPinjamanController::class, 'show'])->name('pinjaman.show');
        Route::post('/pinjaman/{pinjaman}/preview', [BendaharaPinjamanController::class, 'preview'])->name('pinjaman.preview');
        Route::post('/pinjaman/{pinjaman}/approve', [BendaharaPinjamanController::class, 'approve'])->name('pinjaman.approve')->middleware('idempotent');
        Route::post('/pinjaman/{pinjaman}/reject', [BendaharaPinjamanController::class, 'reject'])->name('pinjaman.reject')->middleware('idempotent');
        Route::post('/pinjaman/{pinjaman}/cair', [BendaharaPinjamanController::class, 'cair'])->name('pinjaman.cair')->middleware('idempotent');
        Route::get('/percepatan', [BendaharaPercepatanController::class, 'index'])->name('percepatan.index');
        Route::get('/percepatan/{percepatan}', [BendaharaPercepatanController::class, 'show'])->name('percepatan.show');
        Route::post('/percepatan/{percepatan}/approve', [BendaharaPercepatanController::class, 'approve'])->name('percepatan.approve')->middleware('idempotent');
        Route::post('/percepatan/{percepatan}/reject', [BendaharaPercepatanController::class, 'reject'])->name('percepatan.reject')->middleware('idempotent');
    });

    Route::middleware('permission:pinjaman.cairkan')->group(function () {
        Route::get('/pencairan-pinjaman', [PencairanPinjamanController::class, 'index'])->name('pencairan-pinjaman.index');
        Route::post('/pencairan-pinjaman/{pinjaman}/cair', [PencairanPinjamanController::class, 'cair'])->name('pencairan-pinjaman.cair')->middleware('idempotent');
        Route::post('/pencairan-pinjaman/{pinjaman}/batal', [PencairanPinjamanController::class, 'batal'])->name('pencairan-pinjaman.batal')->middleware('idempotent');
        Route::post('/pencairan-resign/{anggota}/cair', [PencairanResignController::class, 'cair'])->name('pencairan-resign.cair')->middleware('idempotent');
    });

    Route::middleware('permission:limit.tinjau-bendahara')->group(function () {
        Route::get('/pengajuan-limit', [BendaharaPengajuanLimitController::class, 'index'])->name('pengajuan-limit.index');
        Route::get('/pengajuan-limit/{pengajuanLimit}', [BendaharaPengajuanLimitController::class, 'show'])->name('pengajuan-limit.show');
        Route::post('/pengajuan-limit/{pengajuanLimit}/approve', [BendaharaPengajuanLimitController::class, 'approve'])->name('pengajuan-limit.approve')->middleware('idempotent');
        Route::post('/pengajuan-limit/{pengajuanLimit}/reject', [BendaharaPengajuanLimitController::class, 'reject'])->name('pengajuan-limit.reject')->middleware('idempotent');
    });

    Route::middleware('permission:angsuran.konfirmasi')->group(function () {
        Route::get('/angsuran', [AngsuranController::class, 'index'])->name('angsuran.index');
        Route::post('/angsuran/konfirmasi', [AngsuranController::class, 'konfirmasi'])->name('angsuran.konfirmasi')->middleware('idempotent');
        Route::post('/angsuran/konfirmasi-percepatan', [AngsuranController::class, 'konfirmasiPercepatan'])->name('angsuran.konfirmasi-percepatan')->middleware('idempotent');
        Route::post('/angsuran/{item}/batalkan', [AngsuranController::class, 'batalkan'])->name('angsuran.batalkan')->middleware('idempotent');
    });

    Route::middleware('permission:simpanan.konfirmasi')->group(function () {
        Route::get('/simpanan', [BendaharaSimpananController::class, 'index'])->name('simpanan.index');
        Route::post('/simpanan/konfirmasi', [BendaharaSimpananController::class, 'konfirmasi'])->name('simpanan.konfirmasi')->middleware('idempotent');
        Route::post('/simpanan/{anggota}/bayar-dimuka', [BendaharaSimpananController::class, 'bayarDiMuka'])->name('simpanan.bayar-dimuka')->middleware('idempotent');
        Route::post('/simpanan/{anggota}/batalkan', [BendaharaSimpananController::class, 'batalkan'])->name('simpanan.batalkan')->middleware('idempotent');
    });

    Route::middleware('permission:tabungan.kelola')->group(function () {
        Route::get('/tabungan', [BendaharaTabunganController::class, 'index'])->name('tabungan.index');
        Route::post('/tabungan/buka/{rekening}/setujui', [BendaharaTabunganController::class, 'setujuiBuka'])->name('tabungan.buka.setujui')->middleware('idempotent');
        Route::post('/tabungan/buka/{rekening}/tolak', [BendaharaTabunganController::class, 'tolakBuka'])->name('tabungan.buka.tolak')->middleware('idempotent');
        Route::post('/tabungan/pengajuan/{pengajuan}/setujui', [BendaharaTabunganController::class, 'setujuiPengajuan'])->name('tabungan.pengajuan.setujui')->middleware('idempotent');
        Route::post('/tabungan/pengajuan/{pengajuan}/cair', [BendaharaTabunganController::class, 'cairPengajuan'])->name('tabungan.pengajuan.cair')->middleware('idempotent');
        Route::post('/tabungan/pengajuan/{pengajuan}/tolak', [BendaharaTabunganController::class, 'tolakPengajuan'])->name('tabungan.pengajuan.tolak')->middleware('idempotent');
        Route::post('/tabungan/setor-tunai', [BendaharaTabunganController::class, 'setorTunai'])->name('tabungan.setor-tunai')->middleware('idempotent');
        Route::post('/tabungan/transaksi/{transaksi}/batalkan', [BendaharaTabunganController::class, 'batalkanTransaksi'])->name('tabungan.transaksi.batalkan')->middleware('idempotent');
        Route::post('/tabungan/posting-bunga', [BendaharaTabunganController::class, 'postingBunga'])->name('tabungan.posting-bunga')->middleware('idempotent');
    });
});

// ==========================================
// PROSES KETUA KOPERASI
// ==========================================
Route::middleware('auth')->prefix('ketua')->name('ketua.')->group(function () {
    Route::middleware('permission:pinjaman.approve-ketua')->group(function () {
        Route::get('/pinjaman', [KetuaPinjamanController::class, 'index'])->name('pinjaman.index');
        Route::get('/pinjaman/{pinjaman}', [KetuaPinjamanController::class, 'show'])->name('pinjaman.show');
        Route::post('/pinjaman/{pinjaman}/preview', [KetuaPinjamanController::class, 'preview'])->name('pinjaman.preview');
        Route::post('/pinjaman/{pinjaman}/approve', [KetuaPinjamanController::class, 'approve'])->name('pinjaman.approve')->middleware('idempotent');
        Route::post('/pinjaman/{pinjaman}/reject', [KetuaPinjamanController::class, 'reject'])->name('pinjaman.reject')->middleware('idempotent');
        Route::get('/percepatan', [KetuaPercepatanController::class, 'index'])->name('percepatan.index');
        Route::get('/percepatan/{percepatan}', [KetuaPercepatanController::class, 'show'])->name('percepatan.show');
        Route::post('/percepatan/{percepatan}/approve', [KetuaPercepatanController::class, 'approve'])->name('percepatan.approve')->middleware('idempotent');
        Route::post('/percepatan/{percepatan}/reject', [KetuaPercepatanController::class, 'reject'])->name('percepatan.reject')->middleware('idempotent');
    });

    Route::middleware('permission:limit.approve-ketua')->group(function () {
        Route::get('/pengajuan-limit', [KetuaPengajuanLimitController::class, 'index'])->name('pengajuan-limit.index');
        Route::get('/pengajuan-limit/{pengajuanLimit}', [KetuaPengajuanLimitController::class, 'show'])->name('pengajuan-limit.show');
        Route::post('/pengajuan-limit/{pengajuanLimit}/approve', [KetuaPengajuanLimitController::class, 'approve'])->name('pengajuan-limit.approve')->middleware('idempotent');
        Route::post('/pengajuan-limit/{pengajuanLimit}/reject', [KetuaPengajuanLimitController::class, 'reject'])->name('pengajuan-limit.reject')->middleware('idempotent');
    });

    Route::middleware('permission:aktivasi.approve-ketua')->group(function () {
        Route::get('/aktivasi', [KetuaAktivasiController::class, 'index'])->name('aktivasi.index');
        Route::post('/aktivasi/{aktivasi}/approve', [KetuaAktivasiController::class, 'approve'])->name('aktivasi.approve')->middleware('idempotent');
        Route::post('/aktivasi/{aktivasi}/reject', [KetuaAktivasiController::class, 'reject'])->name('aktivasi.reject')->middleware('idempotent');
    });

    Route::middleware('permission:tabungan.approve-ketua')->group(function () {
        Route::get('/tabungan', [KetuaTabunganController::class, 'index'])->name('tabungan.index');
        Route::post('/tabungan/buka/{rekening}/approve', [KetuaTabunganController::class, 'approveBuka'])->name('tabungan.buka.approve')->middleware('idempotent');
        Route::post('/tabungan/buka/{rekening}/reject', [KetuaTabunganController::class, 'rejectBuka'])->name('tabungan.buka.reject')->middleware('idempotent');
        Route::post('/tabungan/pengajuan/{pengajuan}/approve', [KetuaTabunganController::class, 'approveTarik'])->name('tabungan.pengajuan.approve')->middleware('idempotent');
        Route::post('/tabungan/pengajuan/{pengajuan}/reject', [KetuaTabunganController::class, 'rejectTarik'])->name('tabungan.pengajuan.reject')->middleware('idempotent');
    });
});

// ==========================================
// PENGURUS & PENGAWAS (Penghapusan Pinjaman Berjenjang)
// ==========================================
Route::middleware(['auth', 'permission:penghapusan-pinjaman.lihat'])->prefix('pengurus')->name('pengurus.')->group(function () {
    Route::get('/penghapusan-pinjaman', [PenghapusanPinjamanController::class, 'index'])->name('penghapusan-pinjaman.index');
    Route::post('/penghapusan-pinjaman', [PenghapusanPinjamanController::class, 'store'])
        ->name('penghapusan-pinjaman.store')
        ->middleware(['permission:penghapusan-pinjaman.ajukan', 'idempotent']);
    Route::post('/penghapusan-pinjaman/{pengajuan}/approve', [PenghapusanPinjamanController::class, 'approve'])
        ->name('penghapusan-pinjaman.approve')
        ->middleware(['permission:penghapusan-pinjaman.approve-pengawas', 'idempotent']);
    Route::post('/penghapusan-pinjaman/{pengajuan}/reject', [PenghapusanPinjamanController::class, 'reject'])
        ->name('penghapusan-pinjaman.reject')
        ->middleware(['permission:penghapusan-pinjaman.approve-pengawas', 'idempotent']);
});

// ==========================================
// PROFILE (semua user login)
// ==========================================
Route::middleware('auth')->group(function () {
    // Wajib ganti password dinonaktifkan: akses dikelola GATE.
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
});

Route::middleware(['auth', 'permission:kas.lihat'])->group(function () {
    Route::get('/pengeluaran', [PengeluaranController::class, 'index'])->name('pengeluaran.index');
    Route::post('/pengeluaran', [PengeluaranController::class, 'store'])->name('pengeluaran.store')->middleware(['permission:kas.topup', 'idempotent']);
});

Route::get('/logout', function (Request $request) {
    if (auth()->check()) {
        return app(AuthenticatedSessionController::class)->destroy($request);
    }

    if (config('auth.mode') === 'sso') {
        return redirect()->away(config('services.gate.base_url', 'https://gate.appdutamall.com').'/dashboard');
    }

    return redirect()->route('login');
})->name('logout.get');

// SSO gagal - accessible without auth, does NOT redirect to SSO
Route::get('/auth/sso/gagal', function () {
    return Inertia::render('Auth/SsoGagal', [
        'error' => session('error'),
        'ssoLogoutUrl' => config('services.gate.base_url', 'https://gate.appdutamall.com').'/dashboard',
    ]);
})->middleware('guest')->name('sso.gagal');

Route::middleware(['auth', 'permission:shu.lihat|shu.kelola'])->prefix('shu')->name('shu.')->group(function () {
    Route::get('/', [ShuController::class, 'index'])->name('index');
    Route::get('/batch/{batch}/bukti', [ShuController::class, 'buktiBatch'])->name('batch.bukti');
    Route::get('/{shu}', [ShuController::class, 'show'])->name('show');
    Route::get('/{shu}/export', [ShuController::class, 'export'])->name('export');
    Route::get('/{shu}/export-transfer', [ShuController::class, 'exportTransfer'])->name('export-transfer');

    Route::middleware('permission:shu.kelola')->group(function () {
        Route::post('/', [ShuController::class, 'store'])->name('store')->middleware('idempotent');
        Route::put('/{shu}/persen', [ShuController::class, 'updatePersen'])->name('persen.update');
        Route::post('/{shu}/hitung', [ShuController::class, 'hitung'])->name('hitung')->middleware('idempotent');
        Route::post('/{shu}/rincian-pengelola', [ShuController::class, 'rincianPengelola'])->name('rincian-pengelola');
        Route::post('/{shu}/finalisasi', [ShuController::class, 'finalisasi'])->name('finalisasi')->middleware('idempotent');
        Route::put('/{shu}/batas-pilihan', [ShuController::class, 'updateBatasPilihan'])->name('batas-pilihan');
        Route::post('/{shu}/terapkan-default', [ShuController::class, 'terapkanDefault'])->name('terapkan-default')->middleware('idempotent');
        Route::post('/{shu}/cairkan-batch', [ShuController::class, 'cairkanBatch'])->name('cairkan-batch')->middleware('idempotent');
        Route::post('/{shu}/ajukan', [ShuController::class, 'ajukan'])->name('ajukan')->middleware('idempotent');
        Route::post('/{shu}/kembalikan', [ShuController::class, 'kembalikan'])->name('kembalikan')->middleware('idempotent');
        Route::post('/{shu}/bayar-semua', [ShuController::class, 'bayarSemua'])->name('bayar-semua')->middleware('idempotent');
        Route::post('/{shu}/bayar-semua-komponen', [ShuController::class, 'bayarSemuaKomponen'])->name('bayar-semua-komponen')->middleware('idempotent');
        Route::post('/detail/{detail}/bayar', [ShuController::class, 'bayar'])->name('detail.bayar')->middleware('idempotent');
        Route::post('/komponen-bayar/{bayar}', [ShuController::class, 'bayarKomponen'])->name('komponen.bayar')->middleware('idempotent');
    });
});

Route::middleware(['auth', 'permission:migrasi.kelola'])->prefix('migrasi')->name('migrasi.')->group(function () {
    Route::get('/', [MigrasiController::class, 'index'])->name('index');
    Route::get('/template-pinjaman', [MigrasiController::class, 'templatePinjaman'])->name('template-pinjaman');
    Route::get('/template-simpanan', [MigrasiController::class, 'templateSimpanan'])->name('template-simpanan');
    Route::post('/import-pinjaman', [MigrasiController::class, 'importPinjaman'])->name('import-pinjaman');
    Route::post('/import-simpanan', [MigrasiController::class, 'importSimpanan'])->name('import-simpanan');
    Route::get('/progres-pinjaman', [MigrasiController::class, 'progresPinjaman'])->name('progres-pinjaman');
    Route::get('/progres-simpanan', [MigrasiController::class, 'progresSimpanan'])->name('progres-simpanan');
});

// --------------------- PWA Static Routes -------------------------
Route::get('/manifest.webmanifest', function () {
    $path = public_path('build/manifest.webmanifest');
    if (! file_exists($path)) {
        return response()->json([], 404);
    }

    return response()->file($path, [
        'Content-Type' => 'application/manifest+json',
        'Cache-Control' => 'public, max-age=3600',
    ]);
});

Route::get('/sw.js', function () {
    $path = public_path('build/sw.js');
    if (! file_exists($path)) {
        $path = public_path('sw.js');
    }
    if (! file_exists($path)) {
        return response('// SW not found', 404, ['Content-Type' => 'application/javascript']);
    }

    return response()->file($path, [
        'Content-Type' => 'application/javascript',
        'Service-Worker-Allowed' => '/',
        'Cache-Control' => 'no-cache, no-store, must-revalidate',
    ]);
});

require __DIR__.'/auth.php';
