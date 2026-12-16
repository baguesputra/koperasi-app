<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Security\PinSecurityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\MembuatDataUji;
use Tests\TestCase;

class SecurityPinTest extends TestCase
{
    use MembuatDataUji;
    use RefreshDatabase;

    public function test_user_can_setup_pin(): void
    {
        $user = User::factory()->create(['pin' => null]);
        $this->assertFalse($user->hasPin());

        $response = $this->actingAs($user)->postJson(route('security.pin.setup'), [
            'pin' => '123456',
            'pin_confirmation' => '123456',
        ]);

        $response->assertOk();
        $response->assertJson(['status' => 'success']);

        $user->refresh();
        $this->assertTrue($user->hasPin());
        $this->assertStringStartsWith(PinSecurityService::HASH_PREFIX, $user->pin);
        $this->assertTrue(app(PinSecurityService::class)->checkPin('123456', $user->pin));
    }

    public function test_user_can_unlock_screen_with_correct_pin(): void
    {
        $user = User::factory()->create([
            'pin' => Hash::make('654321'),
            'pin_failed_attempts' => 1,
        ]);

        $response = $this->actingAs($user)->postJson(route('security.pin.verify-unlock'), [
            'pin' => '654321',
        ]);

        $response->assertOk();
        $response->assertJson(['status' => 'success']);

        $user->refresh();
        $this->assertEquals(0, $user->pin_failed_attempts);
    }

    public function test_user_fails_unlock_with_incorrect_pin_and_decrements_attempts(): void
    {
        $user = User::factory()->create([
            'pin' => Hash::make('112233'),
            'pin_failed_attempts' => 0,
        ]);

        $response = $this->actingAs($user)->postJson(route('security.pin.verify-unlock'), [
            'pin' => '999999',
        ]);

        $response->assertStatus(422);
        $response->assertJson([
            'status' => 'failed',
            'remaining' => 2,
        ]);

        $user->refresh();
        $this->assertEquals(1, $user->pin_failed_attempts);
    }

    public function test_user_locked_out_after_three_failed_attempts(): void
    {
        $user = User::factory()->create([
            'pin' => Hash::make('112233'),
            'pin_failed_attempts' => 2,
        ]);

        $response = $this->actingAs($user)->postJson(route('security.pin.verify-unlock'), [
            'pin' => '999999',
        ]);

        $response->assertStatus(423);
        $response->assertJson([
            'status' => 'locked_out',
        ]);

        $this->assertGuest();
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'security_alert_pin_lockout',
        ]);
    }

    public function test_admin_can_reset_user_pin(): void
    {
        Permission::firstOrCreate(['name' => 'user.kelola']);

        $admin = User::factory()->create();
        $admin->givePermissionTo('user.kelola');

        $user = User::factory()->create([
            'pin' => Hash::make('123456'),
            'pin_failed_attempts' => 2,
        ]);

        $response = $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('pengaturan.pengguna.reset-pin', $user->id));

        $response->assertRedirect();
        $user->refresh();
        $this->assertFalse($user->hasPin());
        $this->assertNull($user->pin);
        $this->assertEquals(0, $user->pin_failed_attempts);

        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'reset_pin_pengguna',
        ]);
    }

    public function test_member_loan_submission_validates_pin(): void
    {
        $this->seed();
        $anggota = $this->buatAnggota('KRY-888001');
        $anggota->user->update(['pin' => Hash::make('888999')]);

        // Coba ajukan dengan PIN salah
        $response = $this->actingAs($anggota->user)->post(route('portal.pinjaman.store'), [
            'nominal' => 1_000_000,
            'tenor_bulan' => 3,
            'keperluan' => 'Kebutuhan mendesak',
            'rekening_mode' => 'baru',
            'nama_bank' => 'BCA',
            'no_rekening' => '1234567890',
            'atas_nama' => $anggota->nama,
            'persetujuan' => true,
            'pin' => '000000',
        ]);

        $response->assertSessionHasErrors('pin');
        $this->assertDatabaseMissing('pinjaman', ['anggota_id' => $anggota->id]);

        // Coba ajukan dengan PIN benar
        $responseSuccess = $this->actingAs($anggota->user)->post(route('portal.pinjaman.store'), [
            'nominal' => 1_000_000,
            'tenor_bulan' => 3,
            'keperluan' => 'Kebutuhan mendesak',
            'rekening_mode' => 'baru',
            'nama_bank' => 'BCA',
            'no_rekening' => '1234567890',
            'atas_nama' => $anggota->nama,
            'persetujuan' => true,
            'pin' => '888999',
        ]);

        $responseSuccess->assertRedirect(route('portal.dashboard'));
        $this->assertDatabaseHas('pinjaman', [
            'anggota_id' => $anggota->id,
            'nominal' => 1_000_000,
        ]);
        $this->assertDatabaseHas('audit_log', [
            'aksi' => 'pinjaman_diajukan',
            'user_id' => $anggota->user->id,
        ]);
    }

    public function test_legacy_bcrypt_pin_verified_and_auto_upgraded_to_hmac(): void
    {
        $legacyHash = Hash::make('654321');
        $user = User::factory()->create([
            'pin' => $legacyHash,
            'pin_failed_attempts' => 1,
        ]);

        $this->assertStringStartsWith('$2y$', $user->pin);

        $response = $this->actingAs($user)->postJson(route('security.pin.verify-unlock'), [
            'pin' => '654321',
        ]);

        $response->assertOk()->assertJson(['status' => 'success']);

        $user->refresh();
        $this->assertEquals(0, $user->pin_failed_attempts);
        $this->assertStringStartsWith(PinSecurityService::HASH_PREFIX, $user->pin);
        $this->assertTrue(app(PinSecurityService::class)->checkPin('654321', $user->pin));
    }

    public function test_user_can_change_hmac_pin_with_valid_old_pin(): void
    {
        $user = User::factory()->create([
            'pin' => PinSecurityService::hashPin('112233'),
        ]);

        $this->actingAs($user)->postJson(route('security.pin.setup'), [
            'old_pin' => '000000',
            'pin' => '445566',
            'pin_confirmation' => '445566',
        ])->assertStatus(422)->assertJsonValidationErrors('old_pin');

        $this->actingAs($user)->postJson(route('security.pin.setup'), [
            'old_pin' => '112233',
            'pin' => '445566',
            'pin_confirmation' => '445566',
        ])->assertOk()->assertJson(['status' => 'success']);

        $user->refresh();
        $this->assertStringStartsWith(PinSecurityService::HASH_PREFIX, $user->pin);
        $this->assertTrue(app(PinSecurityService::class)->checkPin('445566', $user->pin));
        $this->assertFalse(app(PinSecurityService::class)->checkPin('112233', $user->pin));
    }

    public function test_verify_unlock_skips_eager_inertia_queries_and_unnecessary_user_update(): void
    {
        $user = User::factory()->create([
            'pin' => PinSecurityService::hashPin('123456'),
            'pin_failed_attempts' => 0,
        ]);

        $this->actingAs($user);
        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->postJson(route('security.pin.verify-unlock'), [
            'pin' => '123456',
        ])->assertOk()->assertJson(['status' => 'success']);

        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        $this->assertFalse(
            $queries->contains(fn (string $sql) => str_contains($sql, 'model_has_permissions') || str_contains($sql, 'model_has_roles')),
            'HandleInertiaRequests permission/role queries ran on JSON verify-unlock endpoint.'
        );
        $this->assertFalse(
            $queries->contains(fn (string $sql) => preg_match('/^\s*update\s+[`"\[]?users[`"\]]?/i', $sql) === 1),
            'Unnecessary UPDATE users query ran when PIN hash was already HMAC and failed_attempts was 0.'
        );
    }

    public function test_hmac_pin_valid_saat_app_key_dirotasi_melalui_previous_keys_dan_otomatis_rehash(): void
    {
        $oldKey = 'base64:'.base64_encode(random_bytes(32));
        $newKey = 'base64:'.base64_encode(random_bytes(32));

        config(['app.pin_pepper' => null, 'app.key' => $oldKey, 'app.previous_keys' => []]);
        $user = User::factory()->create([
            'pin' => PinSecurityService::hashPin('246810'),
            'pin_failed_attempts' => 0,
        ]);

        config(['app.key' => $newKey, 'app.previous_keys' => [$oldKey]]);

        $this->actingAs($user)
            ->postJson(route('security.pin.verify-unlock'), ['pin' => '246810'])
            ->assertOk()
            ->assertJson(['status' => 'success']);

        $user->refresh();
        config(['app.previous_keys' => []]);

        $this->assertTrue(app(PinSecurityService::class)->checkPin('246810', $user->pin));
    }

    public function test_hmac_pin_yang_dibuat_dengan_app_key_tetap_valid_setelah_pin_pepper_diaktifkan(): void
    {
        $appKey = 'base64:'.base64_encode(random_bytes(32));
        $pepperBaru = 'pepper-produksi-tetap-2026';

        config(['app.pin_pepper' => null, 'app.key' => $appKey, 'app.previous_keys' => []]);
        $user = User::factory()->create([
            'pin' => PinSecurityService::hashPin('135790'),
            'pin_failed_attempts' => 0,
        ]);

        config(['app.pin_pepper' => $pepperBaru]);

        $this->actingAs($user)
            ->postJson(route('security.pin.verify-unlock'), ['pin' => '135790'])
            ->assertOk()
            ->assertJson(['status' => 'success']);

        $user->refresh();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);

        $this->assertTrue(app(PinSecurityService::class)->checkPin('135790', $user->pin));
    }

    public function test_anomali_failed_attempts_penuh_tanpa_locked_until_tidak_terkunci_permanen(): void
    {
        $service = app(PinSecurityService::class);
        $user = User::factory()->create([
            'pin' => PinSecurityService::hashPin('123456'),
            'pin_failed_attempts' => PinSecurityService::MAX_ATTEMPTS,
            'pin_locked_until' => null,
        ]);

        $this->assertTrue($service->terkunci($user));
        $this->assertNotNull($user->fresh()->pin_locked_until);

        $this->travel(PinSecurityService::LOCKOUT_MINUTES + 1)->minutes();

        $freshUser = $user->fresh();
        $this->assertFalse($service->terkunci($freshUser));
        $this->assertSame(0, $freshUser->fresh()->pin_failed_attempts);
    }

    public function test_confirm_password_saat_sudah_terkunci_tidak_redirect_ke_login_atau_dashboard(): void
    {
        $user = User::factory()->create([
            'pin' => PinSecurityService::hashPin('123456'),
            'pin_failed_attempts' => PinSecurityService::MAX_ATTEMPTS,
            'pin_locked_until' => now()->addMinutes(10),
        ]);

        $response = $this->actingAs($user)
            ->from('/confirm-password')
            ->post('/confirm-password', ['pin' => '123456']);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect('/confirm-password');
        $response->assertSessionHasErrors('pin');
    }

    public function test_confirm_password_salah_ketiga_di_mode_sso_redirect_ke_sso_gagal_bukan_login(): void
    {
        config(['auth.mode' => 'sso']);

        $user = User::factory()->create([
            'pin' => PinSecurityService::hashPin('123456'),
            'pin_failed_attempts' => PinSecurityService::MAX_ATTEMPTS - 1,
            'pin_locked_until' => null,
        ]);

        $response = $this->actingAs($user)
            ->from('/confirm-password')
            ->post('/confirm-password', ['pin' => '999999']);

        $this->assertGuest();
        $response->assertRedirect(route('sso.gagal'));
        $response->assertSessionHas('error');
        $response->assertSessionHas('title', 'Sesi Ditutup Demi Keamanan');
    }

    public function test_portal_pinjaman_saat_sudah_terkunci_tetap_tampilkan_error_bukan_redirect_dashboard(): void
    {
        $this->seed();
        $anggota = $this->buatAnggota('KRY-888002');
        $anggota->user->update([
            'pin' => PinSecurityService::hashPin('888999'),
            'pin_failed_attempts' => PinSecurityService::MAX_ATTEMPTS,
            'pin_locked_until' => now()->addMinutes(10),
        ]);

        $response = $this->actingAs($anggota->user)
            ->from('/portal/pinjaman/ajukan')
            ->post(route('portal.pinjaman.store'), [
                'nominal' => 1_000_000,
                'tenor_bulan' => 3,
                'keperluan' => 'Kebutuhan mendesak',
                'rekening_mode' => 'baru',
                'nama_bank' => 'BCA',
                'no_rekening' => '1234567890',
                'atas_nama' => $anggota->nama,
                'persetujuan' => true,
                'pin' => '888999',
            ]);

        $this->assertAuthenticatedAs($anggota->user);
        $response->assertRedirect('/portal/pinjaman/ajukan');
        $response->assertSessionHasErrors('pin');
        $this->assertDatabaseMissing('pinjaman', ['anggota_id' => $anggota->id]);
    }

    public function test_portal_pinjaman_salah_ketiga_di_mode_sso_redirect_ke_sso_gagal(): void
    {
        config(['auth.mode' => 'sso']);
        $this->seed();
        $anggota = $this->buatAnggota('KRY-888003');
        $anggota->user->update([
            'pin' => PinSecurityService::hashPin('888999'),
            'pin_failed_attempts' => PinSecurityService::MAX_ATTEMPTS - 1,
            'pin_locked_until' => null,
        ]);

        $response = $this->actingAs($anggota->user)
            ->from('/portal/pinjaman/ajukan')
            ->post(route('portal.pinjaman.store'), [
                'nominal' => 1_000_000,
                'tenor_bulan' => 3,
                'keperluan' => 'Kebutuhan mendesak',
                'rekening_mode' => 'baru',
                'nama_bank' => 'BCA',
                'no_rekening' => '1234567890',
                'atas_nama' => $anggota->nama,
                'persetujuan' => true,
                'pin' => '000000',
            ]);

        $this->assertGuest();
        $response->assertRedirect(route('sso.gagal'));
        $response->assertSessionHas('error');
        $this->assertDatabaseMissing('pinjaman', ['anggota_id' => $anggota->id]);
    }

    public function test_verify_unlock_saat_sudah_terkunci_kembalikan_423_tanpa_redirect(): void
    {
        $user = User::factory()->create([
            'pin' => PinSecurityService::hashPin('123456'),
            'pin_failed_attempts' => PinSecurityService::MAX_ATTEMPTS,
            'pin_locked_until' => now()->addMinutes(10),
        ]);

        $response = $this->actingAs($user)
            ->postJson(route('security.pin.verify-unlock'), ['pin' => '123456']);

        $response->assertStatus(423)
            ->assertJson([
                'status' => 'locked_out',
                'session_terminated' => false,
                'redirect' => null,
            ]);
        $this->assertAuthenticatedAs($user);
    }

    public function test_verify_unlock_salah_ketiga_di_mode_sso_kembalikan_redirect_sso_gagal(): void
    {
        config(['auth.mode' => 'sso']);

        $user = User::factory()->create([
            'pin' => PinSecurityService::hashPin('123456'),
            'pin_failed_attempts' => PinSecurityService::MAX_ATTEMPTS - 1,
            'pin_locked_until' => null,
        ]);

        $response = $this->actingAs($user)
            ->postJson(route('security.pin.verify-unlock'), ['pin' => '999999']);

        $response->assertStatus(423)
            ->assertJson([
                'status' => 'locked_out',
                'session_terminated' => true,
                'redirect' => route('sso.gagal'),
            ]);
        $this->assertGuest();
        $response->assertSessionHas('error');
    }
}
