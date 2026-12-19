<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\KasKoperasi;
use App\Models\User;
use App\Services\Security\PinSecurityService;
use App\Services\Security\SessionSecurityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SessionSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const UA_CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.6778.85 Safari/537.36';

    private const UA_CHROME_MINOR = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.6778.108 Safari/537.36';

    private const UA_FIREFOX = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0';

    private const UA_MOBILE_CHROME = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.6778.85 Mobile Safari/537.36';

    private function buatKasDanRole(): void
    {
        Queue::fake();
        KasKoperasi::firstOrCreate([], [
            'saldo_pinjaman' => 0,
            'saldo_dana_sosial' => 0,
            'saldo_pengembalian_simpanan' => 0,
            'saldo_bank' => 10_000_000,
            'saldo_kas_kecil' => 1_000_000,
        ]);
        $superAdmin = Role::firstOrCreate(['name' => 'super_admin']);
        $superAdmin->givePermissionTo(Permission::firstOrCreate(['name' => 'pinjaman.lihat']));
        Role::firstOrCreate(['name' => 'anggota']);
    }

    private function buatUser(string $role, string $noKaryawan, string $pin = '135790'): User
    {
        $user = User::factory()->create([
            'no_karyawan' => $noKaryawan,
            'password' => 'rahasia123',
            'status' => 'aktif',
            'pin' => PinSecurityService::hashPin($pin),
            'pin_failed_attempts' => 0,
            'pin_locked_until' => null,
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_cookie_replay_beda_browser_memutus_sesi_dan_catat_audit_log(): void
    {
        $this->buatKasDanRole();
        $admin = $this->buatUser('super_admin', 'SA-SEC-01');

        $this->withServerVariables(['REMOTE_ADDR' => '10.20.1.10'])
            ->withHeaders(['User-Agent' => self::UA_CHROME])
            ->post('/login', [
                'no_karyawan' => 'SA-SEC-01',
                'password' => 'rahasia123',
            ])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->withServerVariables(['REMOTE_ADDR' => '10.20.1.10'])
            ->withHeaders(['User-Agent' => self::UA_FIREFOX])
            ->get('/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionHas('pin_error');

        $this->assertGuest('web');

        $log = AuditLog::where('aksi', 'session_hijack_suspected')->first();
        $this->assertNotNull($log);
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('user_agent_berubah', $log->data_baru['alasan']);
    }

    public function test_cookie_replay_beda_browser_di_mode_sso_redirect_ke_sso_gagal(): void
    {
        $this->buatKasDanRole();
        $admin = $this->buatUser('super_admin', 'SA-SEC-02');
        config(['auth.mode' => 'sso']);

        $this->actingAs($admin)
            ->withServerVariables(['REMOTE_ADDR' => '10.20.1.10'])
            ->withHeaders(['User-Agent' => self::UA_CHROME])
            ->get('/dashboard')
            ->assertOk();

        $this->withServerVariables(['REMOTE_ADDR' => '10.20.1.10'])
            ->withHeaders(['User-Agent' => self::UA_FIREFOX])
            ->get('/dashboard')
            ->assertRedirect(route('sso.gagal'));

        $this->assertGuest('web');
    }

    public function test_cookie_replay_pengurus_beda_jaringan_ip_diblokir_dan_subnet_sama_diizinkan(): void
    {
        $this->buatKasDanRole();
        $admin = $this->buatUser('super_admin', 'SA-SEC-03');

        $this->actingAs($admin)
            ->withServerVariables(['REMOTE_ADDR' => '10.20.1.10'])
            ->withHeaders(['User-Agent' => self::UA_CHROME])
            ->get('/dashboard')
            ->assertOk();

        // Subnet /24 sama (10.20.1.x) tetap diizinkan
        $this->withServerVariables(['REMOTE_ADDR' => '10.20.1.99'])
            ->withHeaders(['User-Agent' => self::UA_CHROME])
            ->get('/dashboard')
            ->assertOk();

        // Jaringan IP berbeda diblokir & diputus
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.55'])
            ->withHeaders(['User-Agent' => self::UA_CHROME])
            ->get('/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionHas('pin_error');

        $this->assertGuest('web');
        $log = AuditLog::where('aksi', 'session_hijack_suspected')->first();
        $this->assertNotNull($log);
        $this->assertSame('jaringan_ip_berubah', $log->data_baru['alasan']);
    }

    public function test_anggota_pindah_ip_seluler_tetap_diizinkan_tapi_beda_browser_diblokir(): void
    {
        $this->buatKasDanRole();
        $anggota = $this->buatUser('anggota', 'ANG-SEC-01');

        $this->actingAs($anggota)
            ->withServerVariables(['REMOTE_ADDR' => '10.20.1.10'])
            ->withHeaders(['User-Agent' => self::UA_MOBILE_CHROME])
            ->get('/confirm-password')
            ->assertOk();

        // Ganti IP seluler dengan browser sama tetap diizinkan
        $this->withServerVariables(['REMOTE_ADDR' => '180.244.50.10'])
            ->withHeaders(['User-Agent' => self::UA_MOBILE_CHROME])
            ->get('/confirm-password')
            ->assertOk();

        // Ganti browser/device diblokir
        $this->withServerVariables(['REMOTE_ADDR' => '180.244.50.10'])
            ->withHeaders(['User-Agent' => self::UA_FIREFOX])
            ->get('/confirm-password')
            ->assertRedirect(route('login'));

        $this->assertGuest('web');
    }

    public function test_update_minor_versi_browser_tidak_memicu_false_positive(): void
    {
        $this->buatKasDanRole();
        $admin = $this->buatUser('super_admin', 'SA-SEC-04');

        $this->actingAs($admin)
            ->withServerVariables(['REMOTE_ADDR' => '10.20.1.10'])
            ->withHeaders(['User-Agent' => self::UA_CHROME])
            ->get('/dashboard')
            ->assertOk();

        $this->withServerVariables(['REMOTE_ADDR' => '10.20.1.10'])
            ->withHeaders(['User-Agent' => self::UA_CHROME_MINOR])
            ->get('/dashboard')
            ->assertOk();

        $this->assertAuthenticatedAs($admin, 'web');
    }

    public function test_server_side_screen_lock_memblokir_bypass_dashboard_dan_mutasi_hingga_pin_terverifikasi(): void
    {
        $this->buatKasDanRole();
        $admin = $this->buatUser('super_admin', 'SA-SEC-05', '135790');

        $this->actingAs($admin)
            ->withServerVariables(['REMOTE_ADDR' => '10.20.1.10'])
            ->withHeaders(['User-Agent' => self::UA_CHROME])
            ->get('/dashboard')
            ->assertOk();

        $this->withServerVariables(['REMOTE_ADDR' => '10.20.1.10'])
            ->withHeaders(['User-Agent' => self::UA_CHROME])
            ->postJson(route('security.pin.lock'))
            ->assertOk()
            ->assertJson(['status' => 'locked', 'locked' => true]);

        // GET /dashboard dialihkan ke /confirm-password
        $this->withServerVariables(['REMOTE_ADDR' => '10.20.1.10'])
            ->withHeaders(['User-Agent' => self::UA_CHROME])
            ->get('/dashboard')
            ->assertRedirect(route('password.confirm'));

        // Mutasi / JSON ditolak 423
        $this->withServerVariables(['REMOTE_ADDR' => '10.20.1.10'])
            ->withHeaders(['User-Agent' => self::UA_CHROME])
            ->postJson('/anggota', ['nama' => 'Bypass'])
            ->assertStatus(423)
            ->assertJson(['status' => 'screen_locked']);

        // Konfirmasi PIN membuka kunci & kembali ke intended (/dashboard)
        $this->withServerVariables(['REMOTE_ADDR' => '10.20.1.10'])
            ->withHeaders(['User-Agent' => self::UA_CHROME])
            ->post('/confirm-password', ['pin' => '135790'])
            ->assertRedirect(route('dashboard'));

        $this->withServerVariables(['REMOTE_ADDR' => '10.20.1.10'])
            ->withHeaders(['User-Agent' => self::UA_CHROME])
            ->get('/dashboard')
            ->assertOk();
    }

    public function test_verify_unlock_membuka_kunci_server_side_screen_lock(): void
    {
        $this->buatKasDanRole();
        $admin = $this->buatUser('super_admin', 'SA-SEC-06', '246810');

        $this->actingAs($admin)
            ->withServerVariables(['REMOTE_ADDR' => '10.20.1.10'])
            ->withHeaders(['User-Agent' => self::UA_CHROME])
            ->get('/dashboard')
            ->assertOk();

        $this->withServerVariables(['REMOTE_ADDR' => '10.20.1.10'])
            ->withHeaders(['User-Agent' => self::UA_CHROME])
            ->postJson(route('security.pin.lock'))
            ->assertOk();

        $this->withServerVariables(['REMOTE_ADDR' => '10.20.1.10'])
            ->withHeaders(['User-Agent' => self::UA_CHROME])
            ->postJson(route('security.pin.verify-unlock'), ['pin' => '246810'])
            ->assertOk()
            ->assertJson(['status' => 'success']);

        $this->withServerVariables(['REMOTE_ADDR' => '10.20.1.10'])
            ->withHeaders(['User-Agent' => self::UA_CHROME])
            ->get('/dashboard')
            ->assertOk();
    }

    public function test_idle_otomatis_mengunci_layar_setelah_15_menit_dan_logout_pengurus_setelah_60_menit(): void
    {
        $this->buatKasDanRole();
        $admin = $this->buatUser('super_admin', 'SA-SEC-07', '135790');

        $this->actingAs($admin)
            ->withServerVariables(['REMOTE_ADDR' => '10.20.1.10'])
            ->withHeaders(['User-Agent' => self::UA_CHROME])
            ->get('/dashboard')
            ->assertOk();

        // Idle 16 menit -> server mengunci layar ke /confirm-password
        $this->travel(16)->minutes();
        $this->withServerVariables(['REMOTE_ADDR' => '10.20.1.10'])
            ->withHeaders(['User-Agent' => self::UA_CHROME])
            ->get('/dashboard')
            ->assertRedirect(route('password.confirm'));

        $this->assertTrue((bool) session(SessionSecurityService::SESSION_LOCKED_KEY));

        // Total idle 61 menit sejak aktivitas terakhir -> logout otomatis
        $this->travel(45)->minutes();
        $this->withServerVariables(['REMOTE_ADDR' => '10.20.1.10'])
            ->withHeaders(['User-Agent' => self::UA_CHROME])
            ->get('/dashboard')
            ->assertRedirect(route('login'));

        $this->assertGuest('web');
    }
}
