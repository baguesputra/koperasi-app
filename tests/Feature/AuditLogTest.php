<?php

namespace Tests\Feature;

use App\Exports\AuditLogExport;
use App\Exports\Sheets\AuditLogSheet;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\Concerns\MembuatDataUji;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use MembuatDataUji;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->masuk('ADM-000001');
        $this->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_pencatatan_audit_log_berhasil(): void
    {
        AuditLog::catat(
            aksi: 'pinjaman_diajukan',
            keterangan: 'Pengajuan pinjaman baru',
            dataLama: null,
            dataBaru: ['nominal' => 2000000],
            userId: 1
        );

        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'pinjaman_diajukan',
            'keterangan' => 'Pengajuan pinjaman baru',
            'user_id' => 1,
        ]);
    }

    public function test_tab_audit_memuat_props_baru(): void
    {
        $response = $this->get(route('pengaturan.index', ['tab' => 'audit']));

        $response->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Pengaturan/Index')
                ->where('tabAktif', 'audit')
                ->has('auditLogs')
                ->has('statAudit')
                ->has('daftarUserAudit')
                ->has('daftarKategoriAudit')
                ->has('daftarAksiAudit')
                ->has('filterAudit'));
    }

    public function test_export_audit_excel_dapat_diunduh(): void
    {
        $response = $this->get(route('pengaturan.audit.export'));

        $response->assertOk();
        $response->assertHeader('content-disposition');
    }

    public function test_emergency_log_menyaring_kunci_sensitif(): void
    {
        Log::shouldReceive('emergency')
            ->once()
            ->withArgs(function (string $message, array $context): bool {
                return str_contains($message, 'KEGAGALAN PENCATATAN AUDIT LOG')
                    && $context['data_lama']['pin'] === '[REDACTED]'
                    && $context['data_lama']['nested']['token'] === '[REDACTED]'
                    && $context['data_baru']['password'] === '[REDACTED]'
                    && $context['data_baru']['nominal'] === 500000;
            });

        Event::listen('eloquent.creating: '.AuditLog::class, function () {
            throw new RuntimeException('Simulasi gagal tulis DB');
        });

        try {
            $this->expectException(RuntimeException::class);

            AuditLog::catat(
                aksi: 'ubah_pengaturan',
                keterangan: 'Uji sanitasi payload darurat',
                dataLama: ['pin' => '123456', 'nested' => ['token' => 'rahasia']],
                dataBaru: ['password' => 'secret123', 'nominal' => 500000],
                userId: 1
            );
        } finally {
            Event::forget('eloquent.creating: '.AuditLog::class);
        }
    }

    public function test_default_tab_audit_menyembunyikan_log_migrasi_dan_bisa_ditoggle(): void
    {
        AuditLog::query()->toBase()->delete();

        AuditLog::catat('pinjaman_diajukan', 'Pengajuan operasional');
        AuditLog::catat('migrasi_simpanan', 'Migrasi awal simpanan');
        AuditLog::catat('migrasi_pinjaman', 'Migrasi awal pinjaman');

        // Default: hanya operasional tampil, log migrasi terhitung di statAudit.total_migrasi
        $resDefault = $this->get(route('pengaturan.index', ['tab' => 'audit']));
        $resDefault->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('statAudit.total_semua', 1)
                ->where('statAudit.total_migrasi', 2)
                ->has('auditLogs.data', 1)
                ->where('auditLogs.data.0.aksi', 'pinjaman_diajukan'));

        // Dengan toggle sertakan_migrasi=1: ketiga log tampil
        $resWithMig = $this->get(route('pengaturan.index', ['tab' => 'audit', 'sertakan_migrasi' => '1']));
        $resWithMig->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('statAudit.total_semua', 3)
                ->has('auditLogs.data', 3));
    }

    public function test_filter_kategori_tingkat_dan_pencarian_label_manusiawi_akurat(): void
    {
        AuditLog::query()->toBase()->delete();

        AuditLog::catat('shu_difinalisasi', 'Periode SHU 2025 difinalisasi');
        AuditLog::catat('penghapusan_pinjaman_diajukan', 'Pengajuan penghapusan pinjaman');
        AuditLog::catat('kas_dibatalkan', 'Pembatalan transaksi kas keliru');
        AuditLog::catat('security_alert_pin_lockout', 'Akun terkunci 3x salah PIN');
        AuditLog::catat('pinjaman_tolak_ketua', 'Ditolak karena melebihi ketentuan');

        // Filter kategori SHU
        $this->get(route('pengaturan.index', ['tab' => 'audit', 'kategori' => 'shu']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('auditLogs.data', 1)
                ->where('auditLogs.data.0.aksi', 'shu_difinalisasi'));

        // Filter kategori Pinjaman mencakup penghapusan_pinjaman_*
        $this->get(route('pengaturan.index', ['tab' => 'audit', 'kategori' => 'pinjaman']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('auditLogs.data', 2));

        // Filter kategori Keuangan mencakup kas_dibatalkan
        $this->get(route('pengaturan.index', ['tab' => 'audit', 'kategori' => 'keuangan']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('auditLogs.data', 1)
                ->where('auditLogs.data.0.aksi', 'kas_dibatalkan'));

        // Filter tingkat kritis: penghapusan_pinjaman_diajukan, kas_dibatalkan, security_alert_pin_lockout
        $this->get(route('pengaturan.index', ['tab' => 'audit', 'tingkat' => 'kritis']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('statAudit.aksi_kritis', 3)
                ->where('statAudit.aksi_peringatan', 1)
                ->has('auditLogs.data', 3));

        // Search kata label manusiawi ('Storno') cocok ke kas_dibatalkan
        $this->get(route('pengaturan.index', ['tab' => 'audit', 'search' => 'Storno']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('auditLogs.data', 1)
                ->where('auditLogs.data.0.aksi', 'kas_dibatalkan'));
    }

    public function test_filter_rentang_tanggal_dan_input_tanggal_malformed_aman(): void
    {
        AuditLog::query()->toBase()->delete();

        $logLama = AuditLog::catat('pinjaman_diajukan', 'Log lama');
        $logBaru = AuditLog::catat('shu_dibayar', 'Log baru');
        AuditLog::query()->whereKey($logLama->id)->toBase()->update(['created_at' => '2026-10-10 10:00:00']);
        AuditLog::query()->whereKey($logBaru->id)->toBase()->update(['created_at' => '2026-11-15 14:30:00']);

        $this->get(route('pengaturan.index', [
            'tab' => 'audit',
            'date_from' => '2026-11-01',
            'date_to' => '2026-11-30',
        ]))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('auditLogs.data', 1)
                ->where('auditLogs.data.0.aksi', 'shu_dibayar'));

        // Tanggal tidak valid tidak melempar 500
        $this->get(route('pengaturan.index', [
            'tab' => 'audit',
            'date_from' => 'bukan-tanggal',
            'date_to' => '2026-99-99',
        ]))->assertOk();
    }

    public function test_export_excel_multi_sheet_mencakup_shu_tabungan_dan_cegah_formula_injection(): void
    {
        $logFormula = AuditLog::catat(
            'shu_difinalisasi',
            '=HYPERLINK("http://evil.example","Klik")',
            ['catatan' => '+SUM(A1:A2)'],
            ['catatan' => '-cmd|calc']
        );
        $logTabungan = AuditLog::catat('tabungan_setor_disetujui', 'Setor tabungan terverifikasi');

        $sheet = new AuditLogSheet('Semua Aktivitas', collect([$logFormula]));
        $row = $sheet->map($logFormula);

        $this->assertSame('Normal', $row[2]);
        $this->assertSame('SHU Tahunan', $row[6]);
        $this->assertStringStartsWith("'=HYPERLINK", $row[8]);
        $this->assertSame("'+SUM(A1:A2)", AuditLogSheet::amankanTeksExcel('+SUM(A1:A2)'));
        $this->assertSame("'-cmd|calc", AuditLogSheet::amankanTeksExcel('-cmd|calc'));
        $this->assertSame('-', AuditLogSheet::amankanTeksExcel('-'));

        $export = new AuditLogExport(collect([$logFormula, $logTabungan]));
        $sheetTitles = array_map(fn ($s) => $s->title(), $export->sheets());

        $this->assertContains('Semua Aktivitas', $sheetTitles);
        $this->assertContains('Tabungan Anggota', $sheetTitles);
        $this->assertContains('SHU Tahunan', $sheetTitles);
    }
}
